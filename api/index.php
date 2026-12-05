<?php
declare(strict_types=1);
// REST API SplitBill. Аутентификация: Authorization: Bearer <token> (токен выдаёт POST /api/auth/login).
define('NO_SESSION', true);
require __DIR__ . '/../includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');

function out(int $code, mixed $data): never
{
    http_response_code($code);
    echo json_encode($data, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    exit;
}

function api_user(PDO $pdo): array
{
    $h = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '';
    if (!preg_match('/^Bearer\s+([a-f0-9]{48})$/i', $h, $m)) throw new AppException('Нужен заголовок Authorization: Bearer <token>.', 401);
    $st = $pdo->prepare('SELECT id,name,email,role FROM users WHERE api_token_hash=? AND is_active=1');
    $st->execute([hash('sha256', $m[1])]);
    $u = $st->fetch();
    if (!$u) throw new AppException('Недействительный токен.', 401);
    return $u;
}

function money_out(array $row, string ...$keys): array
{
    foreach ($keys as $k) $row[str_replace('_cents', '', $k)] = cents_to_str((int)$row[$k]);
    return $row;
}

$method = $_SERVER['REQUEST_METHOD'];
$route = trim((string)($_GET['route'] ?? ''), '/');
if ($route === '' && !empty($_SERVER['PATH_INFO'])) $route = trim($_SERVER['PATH_INFO'], '/');
$p = $route === '' ? [] : explode('/', $route);
$body = json_decode(file_get_contents('php://input') ?: '[]', true);
if (!is_array($body)) $body = [];

try {
    $pdo = db();

    // ---- публичные ----
    if ($p === [] && $method === 'GET') {
        out(200, ['name' => 'SplitBill API', 'version' => '1.0', 'docs' => 'см. README.md']);
    }
    if ($p === ['auth', 'register'] && $method === 'POST') {
        $id = register_user((string)($body['name'] ?? ''), (string)($body['email'] ?? ''), (string)($body['password'] ?? ''));
        out(201, ['id' => $id, 'token' => make_api_token($pdo, $id)]);
    }
    if ($p === ['auth', 'login'] && $method === 'POST') {
        $u = check_credentials((string)($body['email'] ?? ''), (string)($body['password'] ?? ''));
        if (!$u) throw new AppException('Неверный email или пароль.', 401);
        out(200, ['token' => make_api_token($pdo, (int)$u['id']), 'user' => ['id' => (int)$u['id'], 'name' => $u['name'], 'role' => $u['role']]]);
    }

    // ---- защищённые ----
    $me = api_user($pdo);
    $uid = (int)$me['id'];

    if ($p === ['me'] && $method === 'GET') out(200, $me);

    if ($p === ['admin', 'stats'] && $method === 'GET') {
        if ($me['role'] !== 'admin') throw new AppException('Только для администратора.', 403);
        out(200, $pdo->query('SELECT (SELECT COUNT(*) FROM users) users, (SELECT COUNT(*) FROM expense_groups) `groups`, (SELECT COUNT(*) FROM expenses) expenses')->fetch());
    }

    // ---- статистика (суммы в минимальных единицах: тиын/центы) ----
    if ($p === ['stats'] && $method === 'GET') {
        $sg = (int)($_GET['group'] ?? 0) ?: null;
        $cur = (string)($_GET['currency'] ?? (user_currencies($pdo, $uid)[0] ?? 'KZT'));
        if ($sg) { $cur = require_group_access($pdo, $sg, $uid)['currency']; }
        out(200, stats_data($pdo, $uid, strtoupper($cur), $sg, (string)($_GET['period'] ?? '90')));
    }

    // ---- друзья и поиск ----
    if ($p === ['users', 'search'] && $method === 'GET') out(200, search_users($pdo, $uid, (string)($_GET['q'] ?? '')));
    if ($p === ['friends'] && $method === 'GET') out(200, list_friends($pdo, $uid));
    if ($p === ['friends'] && $method === 'POST') {
        $r = svc_friend_request($pdo, $uid, (int)($body['user_id'] ?? 0));
        out(201, ['status' => $r]);
    }
    if ($p === ['friends', 'requests'] && $method === 'GET') {
        out(200, ['incoming' => list_requests($pdo, $uid, true), 'outgoing' => list_requests($pdo, $uid, false)]);
    }
    if (count($p) === 3 && $p[0] === 'friends' && $method === 'POST' && in_array($p[2], ['accept', 'decline'], true)) {
        svc_friend_respond($pdo, $uid, (int)$p[1], $p[2] === 'accept');
        out(200, ['ok' => true]);
    }
    if (count($p) === 2 && $p[0] === 'friends' && $method === 'DELETE') { svc_friend_remove($pdo, $uid, (int)$p[1]); out(204, null); }

    if ($p === ['groups']) {
        if ($method === 'GET') out(200, user_groups($pdo, $uid));
        if ($method === 'POST') {
            $id = svc_create_group($pdo, $uid, (string)($body['name'] ?? ''), (string)($body['description'] ?? ''), (string)($body['currency'] ?? 'KZT'));
            out(201, ['id' => $id]);
        }
    }

    if (count($p) >= 2 && $p[0] === 'groups') {
        $gid = (int)$p[1];
        $g = require_group_access($pdo, $gid, $uid);
        $sub = $p[2] ?? '';

        if (count($p) === 2) {
            if ($method === 'GET') out(200, $g + ['members' => group_members($pdo, $gid)]);
            if ($method === 'DELETE') { svc_delete_group($pdo, $gid, $uid); out(204, null); }
        }
        if ($sub === 'members' && count($p) === 3 && $method === 'POST') {
            if (isset($body['user_id'])) svc_add_friend_to_group($pdo, $gid, $uid, (int)$body['user_id']);
            else svc_add_member($pdo, $gid, $uid, (string)($body['email'] ?? ''));
            out(201, ['ok' => true]);
        }
        if ($sub === 'members' && count($p) === 4 && $method === 'DELETE') {
            svc_remove_member($pdo, $gid, $uid, (int)$p[3]);
            out(204, null);
        }
        if ($sub === 'expenses') {
            if (count($p) === 3 && $method === 'GET') {
                out(200, array_map(fn($r) => money_out($r, 'amount_cents'), group_expenses($pdo, $gid)));
            }
            if (count($p) === 3 && $method === 'POST') {
                $amount = parse_money((string)($body['amount'] ?? ''));
                if ($amount === null) throw new AppException('amount: число, например 1250.50');
                $shares = [];
                foreach (($body['shares'] ?? []) as $k => $v) {
                    $c = parse_money((string)$v);
                    if ($c === null) throw new AppException('shares: некорректная сумма.');
                    $shares[(int)$k] = $c;
                }
                $id = svc_add_expense($pdo, $gid, $uid, [
                    'title' => $body['title'] ?? '', 'amount_cents' => $amount, 'payer_id' => $body['payer_id'] ?? $uid,
                    'participants' => $body['participants'] ?? [], 'split_type' => $body['split_type'] ?? 'equal',
                    'shares' => $shares, 'expense_date' => $body['expense_date'] ?? date('Y-m-d'), 'category' => $body['category'] ?? 'Другое',
                ]);
                out(201, ['id' => $id]);
            }
            if (count($p) === 4 && $method === 'DELETE') { svc_delete_expense($pdo, $gid, (int)$p[3], $uid); out(204, null); }
        }
        if ($sub === 'balances' && $method === 'GET') {
            $net = group_net($pdo, $gid);
            $bal = [];
            foreach ($net as $id => $c) $bal[] = ['user_id' => $id, 'balance' => cents_to_str($c)];
            $plan = array_map(fn($t) => ['from' => $t['from'], 'to' => $t['to'], 'amount' => cents_to_str($t['amount'])], simplify_debts($net));
            out(200, ['currency' => $g['currency'], 'balances' => $bal, 'suggested_transfers' => $plan]);
        }
        if ($sub === 'settlements') {
            if (count($p) === 3 && $method === 'GET') out(200, array_map(fn($r) => money_out($r, 'amount_cents'), group_settlements($pdo, $gid)));
            if (count($p) === 3 && $method === 'POST') {
                $amount = parse_money((string)($body['amount'] ?? ''));
                if ($amount === null) throw new AppException('amount: число, например 500.00');
                svc_add_settlement($pdo, $gid, $uid, (int)($body['from'] ?? 0), (int)($body['to'] ?? 0), $amount);
                out(201, ['ok' => true]);
            }
        }
    }

    throw new AppException('Маршрут не найден.', 404);
} catch (AppException $e) {
    out($e->getCode() ?: 400, ['error' => $e->getMessage()]);
}
