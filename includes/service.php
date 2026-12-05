<?php
declare(strict_types=1);
// Бизнес-логика. Используется и веб-страницами, и REST API.

const CATEGORIES = ['Еда', 'Транспорт', 'Жильё', 'Развлечения', 'Покупки', 'Другое'];

function member_role(PDO $pdo, int $gid, int $uid): ?string
{
    $st = $pdo->prepare('SELECT role FROM group_members WHERE group_id=? AND user_id=?');
    $st->execute([$gid, $uid]);
    $r = $st->fetchColumn();
    return $r === false ? null : (string)$r;
}

function get_group(PDO $pdo, int $gid): ?array
{
    $st = $pdo->prepare('SELECT * FROM expense_groups WHERE id=?');
    $st->execute([$gid]);
    return $st->fetch() ?: null;
}

/** Группа, в которой пользователь состоит; иначе 404/403. */
function require_group_access(PDO $pdo, int $gid, int $uid): array
{
    $g = get_group($pdo, $gid);
    if (!$g) throw new AppException('Группа не найдена.', 404);
    if (!member_role($pdo, $gid, $uid)) throw new AppException('Вы не участник этой группы.', 403);
    return $g;
}

function group_members(PDO $pdo, int $gid): array
{
    $st = $pdo->prepare('SELECT u.id,u.name,u.email,m.role FROM group_members m JOIN users u ON u.id=m.user_id WHERE m.group_id=? ORDER BY m.joined_at,u.id');
    $st->execute([$gid]);
    return $st->fetchAll();
}

function user_groups(PDO $pdo, int $uid): array
{
    $st = $pdo->prepare('SELECT g.*, m.role AS my_role,
        (SELECT COUNT(*) FROM group_members WHERE group_id=g.id) AS members_count
        FROM expense_groups g JOIN group_members m ON m.group_id=g.id AND m.user_id=? ORDER BY g.created_at DESC');
    $st->execute([$uid]);
    return $st->fetchAll();
}

function svc_create_group(PDO $pdo, int $uid, string $name, string $desc = '', string $cur = 'KZT'): int
{
    $name = trim($name);
    $cur = strtoupper(trim($cur));
    if (mb_strlen($name) < 2 || mb_strlen($name) > 100) throw new AppException('Название группы: от 2 до 100 символов.');
    if (mb_strlen($desc) > 255) throw new AppException('Описание слишком длинное.');
    if (!preg_match('/^[A-Z]{3}$/', $cur)) throw new AppException('Валюта: 3 буквы, например KZT.');
    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO expense_groups (name,description,currency,owner_id) VALUES (?,?,?,?)')
        ->execute([$name, trim($desc), $cur, $uid]);
    $gid = (int)$pdo->lastInsertId();
    $pdo->prepare("INSERT INTO group_members (group_id,user_id,role) VALUES (?,?,'owner')")->execute([$gid, $uid]);
    $pdo->commit();
    app_log('info', "group created id=$gid by=$uid");
    return $gid;
}

function svc_delete_group(PDO $pdo, int $gid, int $uid): void
{
    if (member_role($pdo, $gid, $uid) !== 'owner') throw new AppException('Удалить группу может только владелец.', 403);
    $pdo->prepare('DELETE FROM expense_groups WHERE id=?')->execute([$gid]);
    app_log('info', "group deleted id=$gid by=$uid");
}

function svc_add_member(PDO $pdo, int $gid, int $actor, string $email): void
{
    if (!member_role($pdo, $gid, $actor)) throw new AppException('Вы не участник группы.', 403);
    $st = $pdo->prepare('SELECT id FROM users WHERE email=? AND is_active=1');
    $st->execute([strtolower(trim($email))]);
    $uid = $st->fetchColumn();
    if (!$uid) throw new AppException('Пользователь с таким email не зарегистрирован.', 404);
    if (member_role($pdo, $gid, (int)$uid)) throw new AppException('Он уже в группе.', 409);
    $pdo->prepare("INSERT INTO group_members (group_id,user_id,role) VALUES (?,?,'member')")->execute([$gid, $uid]);
}

function svc_remove_member(PDO $pdo, int $gid, int $actor, int $target): void
{
    $isOwner = member_role($pdo, $gid, $actor) === 'owner';
    if (!$isOwner && $actor !== $target) throw new AppException('Удалять других может только владелец.', 403);
    if (member_role($pdo, $gid, $target) === 'owner') throw new AppException('Владелец не может выйти — удалите группу.', 400);
    $st = $pdo->prepare('SELECT
        (SELECT COUNT(*) FROM expenses WHERE group_id=? AND payer_id=?) +
        (SELECT COUNT(*) FROM expense_shares s JOIN expenses e ON e.id=s.expense_id WHERE e.group_id=? AND s.user_id=?) +
        (SELECT COUNT(*) FROM settlements WHERE group_id=? AND (from_user=? OR to_user=?))');
    $st->execute([$gid, $target, $gid, $target, $gid, $target, $target]);
    if ((int)$st->fetchColumn() > 0) throw new AppException('У участника есть расходы или платежи в группе — удалить нельзя.', 409);
    $pdo->prepare('DELETE FROM group_members WHERE group_id=? AND user_id=?')->execute([$gid, $target]);
}

/**
 * $d: title, amount_cents, payer_id, participants[int], split_type ('equal'|'exact'),
 *     shares[uid=>cents] (для exact), expense_date (Y-m-d), category
 */
function svc_add_expense(PDO $pdo, int $gid, int $actor, array $d): int
{
    require_group_access($pdo, $gid, $actor);
    $title = trim((string)($d['title'] ?? ''));
    $amount = (int)($d['amount_cents'] ?? 0);
    $payer = (int)($d['payer_id'] ?? 0);
    $type = ($d['split_type'] ?? 'equal') === 'exact' ? 'exact' : 'equal';
    $date = (string)($d['expense_date'] ?? date('Y-m-d'));
    $cat = in_array($d['category'] ?? '', CATEGORIES, true) ? $d['category'] : 'Другое';
    $parts = array_values(array_unique(array_map('intval', $d['participants'] ?? [])));

    if (mb_strlen($title) < 1 || mb_strlen($title) > 150) throw new AppException('Название расхода: от 1 до 150 символов.');
    if ($amount <= 0) throw new AppException('Сумма должна быть больше нуля.');
    $dt = DateTime::createFromFormat('Y-m-d', $date);
    if (!$dt || $dt->format('Y-m-d') !== $date) throw new AppException('Некорректная дата.');
    if (!$parts) throw new AppException('Выберите хотя бы одного участника расхода.');

    $ids = array_map(fn($m) => (int)$m['id'], group_members($pdo, $gid));
    if (!in_array($payer, $ids, true)) throw new AppException('Плательщик не состоит в группе.');
    foreach ($parts as $p) if (!in_array($p, $ids, true)) throw new AppException('Участник расхода не состоит в группе.');

    if ($type === 'equal') {
        $shares = split_equal($amount, $parts);
    } else {
        $shares = [];
        foreach ($parts as $p) $shares[$p] = (int)($d['shares'][$p] ?? 0);
        if (array_sum($shares) !== $amount) {
            throw new AppException('Сумма долей (' . cents_to_str((int)array_sum($shares)) . ') не равна сумме расхода (' . cents_to_str($amount) . ').');
        }
    }

    $pdo->beginTransaction();
    $pdo->prepare('INSERT INTO expenses (group_id,payer_id,created_by,title,category,amount_cents,split_type,expense_date) VALUES (?,?,?,?,?,?,?,?)')
        ->execute([$gid, $payer, $actor, $title, $cat, $amount, $type, $date]);
    $eid = (int)$pdo->lastInsertId();
    $ins = $pdo->prepare('INSERT INTO expense_shares (expense_id,user_id,share_cents) VALUES (?,?,?)');
    foreach ($shares as $uid => $c) $ins->execute([$eid, $uid, $c]);
    $pdo->commit();
    app_log('info', "expense created id=$eid group=$gid by=$actor amount=$amount");
    return $eid;
}

function svc_delete_expense(PDO $pdo, int $gid, int $eid, int $actor): void
{
    $role = member_role($pdo, $gid, $actor);
    if (!$role) throw new AppException('Вы не участник группы.', 403);
    $st = $pdo->prepare('SELECT payer_id,created_by FROM expenses WHERE id=? AND group_id=?');
    $st->execute([$eid, $gid]);
    $e = $st->fetch();
    if (!$e) throw new AppException('Расход не найден.', 404);
    if ($role !== 'owner' && $actor !== (int)$e['created_by'] && $actor !== (int)$e['payer_id']) {
        throw new AppException('Удалить расход может автор, плательщик или владелец группы.', 403);
    }
    $pdo->prepare('DELETE FROM expenses WHERE id=?')->execute([$eid]);
    app_log('info', "expense deleted id=$eid by=$actor");
}

function svc_add_settlement(PDO $pdo, int $gid, int $actor, int $from, int $to, int $cents): void
{
    require_group_access($pdo, $gid, $actor);
    if ($cents <= 0) throw new AppException('Сумма должна быть больше нуля.');
    if ($from === $to) throw new AppException('Нельзя платить самому себе.');
    if (!member_role($pdo, $gid, $from) || !member_role($pdo, $gid, $to)) throw new AppException('Оба участника должны быть в группе.');
    if ($actor !== $from && $actor !== $to && member_role($pdo, $gid, $actor) !== 'owner') {
        throw new AppException('Отметить платёж может плательщик, получатель или владелец.', 403);
    }
    $pdo->prepare('INSERT INTO settlements (group_id,from_user,to_user,amount_cents) VALUES (?,?,?,?)')
        ->execute([$gid, $from, $to, $cents]);
    app_log('info', "settlement group=$gid $from->$to amount=$cents");
}

/** Чистый баланс участников: >0 — ему должны, <0 — он должен. */
function group_net(PDO $pdo, int $gid): array
{
    $net = [];
    $st = $pdo->prepare('SELECT user_id FROM group_members WHERE group_id=?');
    $st->execute([$gid]);
    foreach ($st->fetchAll(PDO::FETCH_COLUMN) as $u) $net[(int)$u] = 0;

    $st = $pdo->prepare('SELECT payer_id AS u, SUM(amount_cents) AS s FROM expenses WHERE group_id=? GROUP BY payer_id');
    $st->execute([$gid]);
    foreach ($st->fetchAll() as $r) $net[(int)$r['u']] = ($net[(int)$r['u']] ?? 0) + (int)$r['s'];

    $st = $pdo->prepare('SELECT s.user_id AS u, SUM(s.share_cents) AS s FROM expense_shares s JOIN expenses e ON e.id=s.expense_id WHERE e.group_id=? GROUP BY s.user_id');
    $st->execute([$gid]);
    foreach ($st->fetchAll() as $r) $net[(int)$r['u']] = ($net[(int)$r['u']] ?? 0) - (int)$r['s'];

    $st = $pdo->prepare('SELECT from_user,to_user,amount_cents FROM settlements WHERE group_id=?');
    $st->execute([$gid]);
    foreach ($st->fetchAll() as $r) {
        $net[(int)$r['from_user']] = ($net[(int)$r['from_user']] ?? 0) + (int)$r['amount_cents'];
        $net[(int)$r['to_user']] = ($net[(int)$r['to_user']] ?? 0) - (int)$r['amount_cents'];
    }
    return $net;
}

function group_expenses(PDO $pdo, int $gid): array
{
    $st = $pdo->prepare('SELECT e.*, u.name AS payer_name FROM expenses e JOIN users u ON u.id=e.payer_id WHERE e.group_id=? ORDER BY e.expense_date DESC, e.id DESC');
    $st->execute([$gid]);
    return $st->fetchAll();
}

function group_settlements(PDO $pdo, int $gid): array
{
    $st = $pdo->prepare('SELECT s.*, f.name AS from_name, t.name AS to_name FROM settlements s JOIN users f ON f.id=s.from_user JOIN users t ON t.id=s.to_user WHERE s.group_id=? ORDER BY s.id DESC');
    $st->execute([$gid]);
    return $st->fetchAll();
}

function make_api_token(PDO $pdo, int $uid): string
{
    $t = bin2hex(random_bytes(24));
    $pdo->prepare('UPDATE users SET api_token_hash=? WHERE id=?')->execute([hash('sha256', $t), $uid]);
    return $t;
}

// ======================= Друзья =======================

function friendship_row(PDO $pdo, int $a, int $b): ?array
{
    $st = $pdo->prepare('SELECT * FROM friendships WHERE (requester_id=? AND addressee_id=?) OR (requester_id=? AND addressee_id=?)');
    $st->execute([$a, $b, $b, $a]);
    return $st->fetch() ?: null;
}

function are_friends(PDO $pdo, int $a, int $b): bool
{
    $f = friendship_row($pdo, $a, $b);
    return $f !== null && $f['status'] === 'accepted';
}

function svc_friend_request(PDO $pdo, int $actor, int $target): string
{
    if ($actor === $target) throw new AppException('Себя в друзья добавлять не нужно 🙂');
    $st = $pdo->prepare('SELECT id FROM users WHERE id=? AND is_active=1');
    $st->execute([$target]);
    if (!$st->fetch()) throw new AppException('Пользователь не найден.', 404);
    $f = friendship_row($pdo, $actor, $target);
    if ($f) {
        if ($f['status'] === 'accepted') throw new AppException('Вы уже друзья.', 409);
        if ((int)$f['requester_id'] === $actor) throw new AppException('Заявка уже отправлена — ждём ответа.', 409);
        // встречная заявка: сразу дружим
        $pdo->prepare("UPDATE friendships SET status='accepted' WHERE id=?")->execute([$f['id']]);
        return 'accepted';
    }
    $pdo->prepare('INSERT INTO friendships (requester_id,addressee_id) VALUES (?,?)')->execute([$actor, $target]);
    app_log('info', "friend request $actor->$target");
    return 'sent';
}

function svc_friend_respond(PDO $pdo, int $actor, int $requester, bool $accept): void
{
    $st = $pdo->prepare("SELECT id FROM friendships WHERE requester_id=? AND addressee_id=? AND status='pending'");
    $st->execute([$requester, $actor]);
    $id = $st->fetchColumn();
    if (!$id) throw new AppException('Заявка не найдена.', 404);
    if ($accept) $pdo->prepare("UPDATE friendships SET status='accepted' WHERE id=?")->execute([$id]);
    else $pdo->prepare('DELETE FROM friendships WHERE id=?')->execute([$id]);
}

/** Удалить из друзей или отменить свою исходящую заявку. */
function svc_friend_remove(PDO $pdo, int $actor, int $other): void
{
    $f = friendship_row($pdo, $actor, $other);
    if (!$f) throw new AppException('Связь не найдена.', 404);
    $pdo->prepare('DELETE FROM friendships WHERE id=?')->execute([$f['id']]);
}

function list_friends(PDO $pdo, int $uid): array
{
    $st = $pdo->prepare("SELECT u.id,u.name FROM friendships f
        JOIN users u ON u.id = IF(f.requester_id=?, f.addressee_id, f.requester_id)
        WHERE f.status='accepted' AND (f.requester_id=? OR f.addressee_id=?) AND u.is_active=1 ORDER BY u.name");
    $st->execute([$uid, $uid, $uid]);
    return $st->fetchAll();
}

/** $incoming=true — заявки мне; false — мои отправленные. */
function list_requests(PDO $pdo, int $uid, bool $incoming): array
{
    $me = $incoming ? 'addressee_id' : 'requester_id';
    $other = $incoming ? 'requester_id' : 'addressee_id';
    $st = $pdo->prepare("SELECT u.id,u.name FROM friendships f JOIN users u ON u.id=f.$other WHERE f.$me=? AND f.status='pending' ORDER BY f.id DESC");
    $st->execute([$uid]);
    return $st->fetchAll();
}

function count_incoming_requests(PDO $pdo, int $uid): int
{
    $st = $pdo->prepare("SELECT COUNT(*) FROM friendships WHERE addressee_id=? AND status='pending'");
    $st->execute([$uid]);
    return (int)$st->fetchColumn();
}

/** Поиск по части имени или точному email. Возвращает id, name, email (маска), relation. */
function search_users(PDO $pdo, int $uid, string $q): array
{
    $q = trim($q);
    if (mb_strlen($q) < 2) return [];
    $like = '%' . str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $q) . '%';
    $st = $pdo->prepare('SELECT id,name,email FROM users WHERE is_active=1 AND id<>? AND (name LIKE ? OR email=?) ORDER BY name LIMIT 10');
    $st->execute([$uid, $like, strtolower($q)]);
    $out = [];
    foreach ($st->fetchAll() as $r) {
        $f = friendship_row($pdo, $uid, (int)$r['id']);
        $rel = !$f ? 'none' : ($f['status'] === 'accepted' ? 'friends' : ((int)$f['requester_id'] === $uid ? 'sent' : 'received'));
        $out[] = ['id' => (int)$r['id'], 'name' => $r['name'], 'email' => mask_email($r['email']), 'relation' => $rel];
    }
    return $out;
}

/** Добавить друга в группу одним кликом (нужна дружба с тем, кто добавляет). */
function svc_add_friend_to_group(PDO $pdo, int $gid, int $actor, int $friendId): void
{
    if (!member_role($pdo, $gid, $actor)) throw new AppException('Вы не участник группы.', 403);
    if (!are_friends($pdo, $actor, $friendId)) throw new AppException('Сначала добавьте человека в друзья.', 403);
    if (member_role($pdo, $gid, $friendId)) throw new AppException('Он уже в группе.', 409);
    $pdo->prepare("INSERT INTO group_members (group_id,user_id,role) VALUES (?,?,'member')")->execute([$gid, $friendId]);
}
