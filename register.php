<?php
require __DIR__ . '/includes/bootstrap.php';
if (current_user()) redirect('dashboard.php');
$name = $email = '';
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $name = (string)($_POST['name'] ?? '');
    $email = (string)($_POST['email'] ?? '');
    try {
        if (($_POST['password'] ?? '') !== ($_POST['password2'] ?? '')) throw new AppException('Пароли не совпадают.');
        $id = register_user($name, $email, (string)$_POST['password']);
        session_regenerate_id(true);
        $_SESSION['uid'] = $id;
        flash('success', 'Аккаунт создан — добро пожаловать!');
        redirect('dashboard.php');
    } catch (AppException $ex) {
        flash('error', $ex->getMessage());
    }
}
render_header('Регистрация');
?>
<div class="card narrow">
  <h1>Привет! Давайте знакомиться</h1>
  <form method="post">
    <?= csrf_field() ?>
    <label for="name">Имя</label><input id="name" name="name" value="<?= e($name) ?>" required maxlength="100">
    <label for="email">Email</label><input id="email" type="email" name="email" value="<?= e($email) ?>" required>
    <label for="password">Пароль (от 8 символов)</label><input id="password" type="password" name="password" required minlength="8">
    <label for="password2">Повторите пароль</label><input id="password2" type="password" name="password2" required minlength="8">
    <p><button>Создать аккаунт</button></p>
  </form>
  <p class="muted">Уже есть аккаунт? <a href="<?= e(url('login.php')) ?>">Войти</a></p>
</div>
<?php render_footer();
