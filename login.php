<?php
require __DIR__ . '/includes/bootstrap.php';
if (current_user()) redirect('dashboard.php');
if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    try {
        $u = check_credentials((string)($_POST['email'] ?? ''), (string)($_POST['password'] ?? ''));
        if ($u) {
            session_regenerate_id(true);
            $_SESSION['uid'] = (int)$u['id'];
            app_log('info', 'login user=' . $u['id']);
            redirect('dashboard.php');
        }
        flash('error', 'Неверный email или пароль.');
    } catch (AppException $ex) {
        flash('error', $ex->getMessage());
    }
}
render_header('Вход');
?>
<div class="card narrow">
  <h1>С возвращением!</h1>
  <form method="post">
    <?= csrf_field() ?>
    <label for="email">Email</label><input id="email" type="email" name="email" required autofocus>
    <label for="password">Пароль</label><input id="password" type="password" name="password" required>
    <p><button>Войти</button></p>
  </form>
  <p class="muted">Нет аккаунта? <a href="<?= e(url('register.php')) ?>">Зарегистрироваться</a></p>
</div>
<?php render_footer();
