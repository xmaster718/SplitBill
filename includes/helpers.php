<?php
declare(strict_types=1);

class AppException extends Exception
{
    public function __construct(string $message, int $code = 400)
    {
        parent::__construct($message, $code);
    }
}

function e(mixed $s): string { return htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8'); }
function url(string $p = ''): string { return BASE . '/' . ltrim($p, '/'); }

function redirect(string $p): never
{
    header('Location: ' . url($p));
    exit;
}

function fmt_money(int $c, string $cur = 'KZT'): string
{
    return ($c < 0 ? '−' : '') . number_format(abs($c) / 100, 2, ',', ' ') . ' ' . $cur;
}

function app_log(string $level, string $msg): void
{
    $dir = ROOT . '/logs';
    if (!is_dir($dir)) @mkdir($dir, 0775, true);
    @file_put_contents($dir . '/app.log', date('Y-m-d H:i:s') . " [$level] $msg\n", FILE_APPEND | LOCK_EX);
}

// ---------- flash ----------
function flash(string $type, string $msg): void { $_SESSION['flash'][] = [$type, $msg]; }
function take_flash(): array { $f = $_SESSION['flash'] ?? []; unset($_SESSION['flash']); return $f; }

// ---------- CSRF ----------
function csrf_token(): string
{
    return $_SESSION['csrf'] ??= bin2hex(random_bytes(32));
}
function csrf_field(): string { return '<input type="hidden" name="csrf" value="' . e(csrf_token()) . '">'; }
function csrf_verify(): void
{
    if (!hash_equals($_SESSION['csrf'] ?? '', (string)($_POST['csrf'] ?? ''))) {
        http_response_code(419);
        exit('Недействительный CSRF-токен. Обновите страницу.');
    }
}

// ---------- auth ----------
function current_user(): ?array
{
    static $cache = false;
    if ($cache !== false) return $cache;
    $cache = null;
    if (!empty($_SESSION['uid'])) {
        $st = db()->prepare('SELECT id,name,email,role FROM users WHERE id=? AND is_active=1');
        $st->execute([$_SESSION['uid']]);
        $cache = $st->fetch() ?: null;
    }
    return $cache;
}

function require_login(): array
{
    $u = current_user();
    if (!$u) {
        flash('error', 'Войдите в аккаунт, чтобы продолжить.');
        redirect('login.php');
    }
    return $u;
}

function require_admin(): array
{
    $u = require_login();
    if ($u['role'] !== 'admin') {
        http_response_code(403);
        exit('Доступ только для администратора.');
    }
    return $u;
}

function validate_registration(string $name, string $email, string $pass): void
{
    if (mb_strlen($name) < 2 || mb_strlen($name) > 100) throw new AppException('Имя: от 2 до 100 символов.');
    if (!filter_var($email, FILTER_VALIDATE_EMAIL) || strlen($email) > 190) throw new AppException('Некорректный email.');
    if (strlen($pass) < 8) throw new AppException('Пароль: минимум 8 символов.');
}

function register_user(string $name, string $email, string $pass): int
{
    $name = trim($name);
    $email = strtolower(trim($email));
    validate_registration($name, $email, $pass);
    $pdo = db();
    $st = $pdo->prepare('SELECT id FROM users WHERE email=?');
    $st->execute([$email]);
    if ($st->fetch()) throw new AppException('Этот email уже зарегистрирован.', 409);
    $pdo->prepare('INSERT INTO users (name,email,password_hash) VALUES (?,?,?)')
        ->execute([$name, $email, password_hash($pass, PASSWORD_BCRYPT)]);
    $id = (int)$pdo->lastInsertId();
    app_log('info', "register user=$id");
    return $id;
}

/** Сколько неудачных входов по email за последние lock_minutes минут. */
function failed_login_count(PDO $pdo, string $email): int
{
    $min = max(1, (int)($GLOBALS['config']['login_lock_minutes'] ?? 15));
    $st = $pdo->prepare('SELECT COUNT(*) FROM login_attempts WHERE email=? AND created_at >= NOW() - INTERVAL ? MINUTE');
    $st->execute([$email, $min]);
    return (int)$st->fetchColumn();
}

/**
 * Проверка логина/пароля. Возвращает строку пользователя или null.
 * После login_max_attempts ошибок за login_lock_minutes бросает AppException(429).
 */
function check_credentials(string $email, string $pass): ?array
{
    $pdo = db();
    $email = strtolower(trim($email));
    $max = max(1, (int)($GLOBALS['config']['login_max_attempts'] ?? 5));
    $min = max(1, (int)($GLOBALS['config']['login_lock_minutes'] ?? 15));
    if (failed_login_count($pdo, $email) >= $max) {
        app_log('warning', 'login locked for ' . substr($email, 0, 60));
        throw new AppException("Слишком много неудачных попыток. Попробуйте снова через $min мин.", 429);
    }
    $st = $pdo->prepare('SELECT * FROM users WHERE email=?');
    $st->execute([$email]);
    $u = $st->fetch();
    if ($u && $u['is_active'] && password_verify($pass, $u['password_hash'])) {
        $pdo->prepare('DELETE FROM login_attempts WHERE email=?')->execute([$email]);
        return $u;
    }
    $pdo->prepare('INSERT INTO login_attempts (email, ip) VALUES (?, ?)')
        ->execute([substr($email, 0, 190), substr((string)($_SERVER['REMOTE_ADDR'] ?? ''), 0, 45)]);
    app_log('warning', 'failed login for ' . substr($email, 0, 60));
    return null;
}

// ---------- аватары и тон текстов ----------
const AVATAR_EMOJI = ['🦊', '🐼', '🐨', '🦁', '🐸', '🐙', '🦄', '🐯', '🐵', '🐰', '🐧', '🦉'];

function avatar_emoji(int $id): string { return AVATAR_EMOJI[$id % count(AVATAR_EMOJI)]; }
function avatar_tone(int $id): int { return $id % 6; }

function avatar(int $id, string $size = ''): string
{
    return '<span class="av tone' . avatar_tone($id) . ($size ? ' ' . e($size) : '') . '" aria-hidden="true">' . avatar_emoji($id) . '</span>';
}

/** Мягкая формулировка баланса: [css-класс, текст]. */
function balance_phrase(int $c, string $cur, bool $me): array
{
    if ($c > 0) return ['pill mint', ($me ? 'Вам вернут ' : 'Вернут: ') . fmt_money($c, $cur)];
    if ($c < 0) return ['pill peach', ($me ? 'Вы скидываетесь: ' : 'Скидывается: ') . fmt_money(-$c, $cur)];
    return ['pill plain', 'В расчёте'];
}

/** a***@mail.com — чтобы поиск не раскрывал чужие адреса целиком. */
function mask_email(string $email): string
{
    [$l, $d] = array_pad(explode('@', $email, 2), 2, '');
    return mb_substr($l, 0, 1) . '***@' . $d;
}
