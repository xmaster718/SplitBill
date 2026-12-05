<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$uid = (int)$u['id'];
$pdo = db();
$q = trim((string)($_GET['q'] ?? $_POST['q'] ?? ''));

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    $target = (int)($_POST['user_id'] ?? 0);
    try {
        switch ($_POST['action'] ?? '') {
            case 'request':
                $r = svc_friend_request($pdo, $uid, $target);
                flash('success', $r === 'accepted' ? 'Ура, теперь вы друзья!' : 'Заявка отправлена — ждём ответа.');
                break;
            case 'accept':
                svc_friend_respond($pdo, $uid, $target, true);
                flash('success', 'Теперь вы друзья — можно звать в группы.');
                break;
            case 'decline':
                svc_friend_respond($pdo, $uid, $target, false);
                flash('success', 'Заявка отклонена.');
                break;
            case 'remove':
                svc_friend_remove($pdo, $uid, $target);
                flash('success', 'Готово.');
                break;
        }
    } catch (AppException $ex) {
        flash('error', $ex->getMessage());
    }
    redirect('friends.php' . ($q !== '' ? '?q=' . urlencode($q) : ''));
}

$results = mb_strlen($q) >= 2 ? search_users($pdo, $uid, $q) : null;
$friends = list_friends($pdo, $uid);
$incoming = list_requests($pdo, $uid, true);
$outgoing = list_requests($pdo, $uid, false);

function friend_btn(string $action, int $id, string $label, string $cls, string $q): string
{
    return '<form method="post" class="inline">' . csrf_field() .
        '<input type="hidden" name="action" value="' . e($action) . '"><input type="hidden" name="user_id" value="' . $id . '">' .
        '<input type="hidden" name="q" value="' . e($q) . '"><button class="small ' . e($cls) . '">' . e($label) . '</button></form>';
}

render_header('Друзья', $u);
?>
<h1>Друзья</h1>

<form method="get" class="card lav">
  <label for="q" style="margin-top:0">Найти человека по имени или email</label>
  <div class="search">
    <input id="q" type="search" name="q" value="<?= e($q) ?>" placeholder="Например, Алия" minlength="2">
    <button>Искать</button>
  </div>
  <p class="hint">Email ищется по точному совпадению — чужие адреса мы не показываем целиком.</p>
</form>

<?php if ($results !== null): ?>
<div class="card">
  <h3>Результаты поиска</h3>
  <?php if (!$results): ?>
    <p class="muted">Никого не нашли. Проверьте написание или попросите друга зарегистрироваться в SplitBill.</p>
  <?php else: foreach ($results as $r): ?>
    <div class="list-row">
      <span class="person"><?= avatar($r['id']) ?><span><?= e($r['name']) ?><small><?= e($r['email']) ?></small></span></span>
      <?php if ($r['relation'] === 'none'): echo friend_btn('request', $r['id'], 'Добавить в друзья', '', $q);
      elseif ($r['relation'] === 'friends'): ?><span class="pill mint">Уже друзья</span>
      <?php elseif ($r['relation'] === 'sent'): ?><span class="pill plain">Заявка отправлена</span>
      <?php else: echo friend_btn('accept', $r['id'], 'Принять заявку', '', $q); endif; ?>
    </div>
  <?php endforeach; endif; ?>
</div>
<?php endif; ?>

<?php if ($incoming): ?>
<h2>Хотят дружить с вами</h2>
<div class="card amber">
  <?php foreach ($incoming as $r): ?>
  <div class="list-row">
    <span class="person"><?= avatar((int)$r['id']) ?><?= e($r['name']) ?></span>
    <span><?= friend_btn('accept', (int)$r['id'], 'Принять', '', $q) ?> <?= friend_btn('decline', (int)$r['id'], 'Не сейчас', 'soft', $q) ?></span>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<h2>Мои друзья</h2>
<?php if (!$friends): ?>
  <div class="card empty"><?= avatar($uid, 'lg') ?><h3>Пока пусто</h3>
    <p class="muted">Найдите друзей поиском выше — потом их можно звать в группы одним нажатием.</p></div>
<?php else: ?>
<div class="card mint">
  <?php foreach ($friends as $f): ?>
  <div class="list-row">
    <span class="person"><?= avatar((int)$f['id']) ?><?= e($f['name']) ?></span>
    <form method="post" class="inline" onsubmit="return confirm('Убрать из друзей?')">
      <?= csrf_field() ?><input type="hidden" name="action" value="remove"><input type="hidden" name="user_id" value="<?= (int)$f['id'] ?>">
      <button class="small soft">Убрать</button>
    </form>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>

<?php if ($outgoing): ?>
<h2>Ждём ответа</h2>
<div class="card">
  <?php foreach ($outgoing as $r): ?>
  <div class="list-row">
    <span class="person"><?= avatar((int)$r['id']) ?><?= e($r['name']) ?></span>
    <?= friend_btn('remove', (int)$r['id'], 'Отменить заявку', 'soft', $q) ?>
  </div>
  <?php endforeach; ?>
</div>
<?php endif; ?>
<?php render_footer();
