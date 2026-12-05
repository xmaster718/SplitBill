<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_admin();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $target = (int)($_POST['user_id'] ?? 0);
    if ($target === (int)$u['id']) {
        flash('error', 'Нельзя менять собственную учётную запись.');
    } else {
        if (($_POST['action'] ?? '') === 'toggle_active') {
            $pdo->prepare('UPDATE users SET is_active = 1 - is_active WHERE id=?')->execute([$target]);
        } elseif (($_POST['action'] ?? '') === 'toggle_role') {
            $pdo->prepare("UPDATE users SET role = IF(role='admin','user','admin') WHERE id=?")->execute([$target]);
        }
        app_log('info', "admin {$u['id']} action={$_POST['action']} target=$target");
        flash('success', 'Изменения сохранены.');
    }
    redirect('admin.php');
}

$stats = $pdo->query('SELECT (SELECT COUNT(*) FROM users) users, (SELECT COUNT(*) FROM expense_groups) grp,
    (SELECT COUNT(*) FROM expenses) exp, (SELECT COALESCE(SUM(amount_cents),0) FROM expenses) total')->fetch();
$users = $pdo->query('SELECT id,name,email,role,is_active,created_at FROM users ORDER BY id')->fetchAll();
$logFile = ROOT . '/logs/app.log';
$logLines = is_file($logFile) ? array_slice(file($logFile, FILE_IGNORE_NEW_LINES), -20) : [];

render_header('Админ-панель', $u);
?>
<h1>Админ-панель</h1>
<div class="grid">
  <div class="card mint"><div class="muted">Пользователей</div><h2><?= (int)$stats['users'] ?></h2></div>
  <div class="card lav"><div class="muted">Групп</div><h2><?= (int)$stats['grp'] ?></h2></div>
  <div class="card peach"><div class="muted">Расходов</div><h2><?= (int)$stats['exp'] ?></h2></div>
  <div class="card amber"><div class="muted">Оборот (все валюты)</div><h2><?= e(number_format($stats['total'] / 100, 0, ',', ' ')) ?></h2></div>
</div>

<h2>Пользователи</h2>
<table>
  <tr><th>Имя</th><th>Email</th><th>Роль</th><th>Статус</th><th></th></tr>
  <?php foreach ($users as $r): ?>
  <tr>
    <td><?= e($r['name']) ?></td><td><?= e($r['email']) ?></td><td><?= e($r['role']) ?></td>
    <td><?= $r['is_active'] ? 'активен' : '<span class="pill peach">заблокирован</span>' ?></td>
    <td class="num">
      <?php if ((int)$r['id'] !== (int)$u['id']): ?>
      <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="user_id" value="<?= $r['id'] ?>">
        <button class="small soft" name="action" value="toggle_role"><?= $r['role'] === 'admin' ? 'Снять админа' : 'Сделать админом' ?></button>
        <button class="small <?= $r['is_active'] ? 'warn' : '' ?>" name="action" value="toggle_active"><?= $r['is_active'] ? 'Заблокировать' : 'Разблокировать' ?></button>
      </form>
      <?php endif; ?>
    </td>
  </tr>
  <?php endforeach; ?>
</table>

<h2>Журнал приложения (последние 20 записей)</h2>
<div class="card"><pre style="white-space:pre-wrap;margin:0;font-size:.85rem"><?= e($logLines ? implode("\n", $logLines) : 'Журнал пуст.') ?></pre></div>
<?php render_footer();
