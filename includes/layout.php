<?php
declare(strict_types=1);

function render_header(string $title, ?array $user = null): void
{
    $user ??= current_user();
    $confetti = !empty($_SESSION['confetti']);
    unset($_SESSION['confetti']);
    $reqCount = $user ? count_incoming_requests(db(), (int)$user['id']) : 0;
    ?><!doctype html>
<html lang="ru">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title><?= e($title) ?> — SplitBill</title>
<meta name="theme-color" content="#5b4bc4">
<link rel="icon" type="image/svg+xml" href="<?= e(url('assets/favicon.svg')) ?>">
<link rel="preconnect" href="https://fonts.googleapis.com">
<link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;600;700;800&display=swap" rel="stylesheet">
<link rel="stylesheet" href="<?= e(url('assets/style.css')) ?>">
</head>
<body<?= $confetti ? ' data-confetti="1"' : '' ?>>
<header class="top">
  <a class="brand" href="<?= e(url($user ? 'dashboard.php' : 'index.php')) ?>"><img class="logo" src="<?= e(url('assets/logo.svg')) ?>" alt="" width="30" height="30"><b class="word">Split<span>Bill</span></b></a>
  <nav>
  <?php if ($user): ?>
    <a href="<?= e(url('dashboard.php')) ?>">Мои группы</a>
    <a href="<?= e(url('stats.php')) ?>">Статистика</a>
    <a href="<?= e(url('friends.php')) ?>">Друзья<?= $reqCount ? ' <span class="badge">' . $reqCount . '</span>' : '' ?></a>
    <?php if ($user['role'] === 'admin'): ?><a href="<?= e(url('admin.php')) ?>">Админка</a><?php endif; ?>
    <span class="who"><?= avatar((int)$user['id'], 'sm') ?><?= e($user['name']) ?></span>
    <a href="<?= e(url('logout.php')) ?>">Выйти</a>
  <?php else: ?>
    <a href="<?= e(url('login.php')) ?>">Войти</a>
    <a class="btn small" href="<?= e(url('register.php')) ?>">Регистрация</a>
  <?php endif; ?>
  </nav>
</header>
<main>
<?php foreach (take_flash() as [$type, $msg]): ?>
  <div class="flash <?= e($type) ?>" role="status"><?= e($msg) ?></div>
<?php endforeach;
}

function render_footer(): void
{
    ?></main>
<footer>SplitBill — делим расходы без неловкости</footer>
<script src="<?= e(url('assets/app.js')) ?>"></script>
</body>
</html>
<?php
}
