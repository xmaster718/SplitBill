<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$uid = (int)$u['id'];
$gid = (int)($_GET['id'] ?? 0);
$pdo = db();

try {
    $g = require_group_access($pdo, $gid, $uid);
} catch (AppException $ex) {
    http_response_code($ex->getCode());
    exit(e($ex->getMessage()));
}

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    try {
        switch ($_POST['action'] ?? '') {
            case 'add_member':
                svc_add_member($pdo, $gid, $uid, (string)($_POST['email'] ?? ''));
                flash('success', 'Новый участник в группе — добро пожаловать!');
                break;
            case 'add_friend':
                svc_add_friend_to_group($pdo, $gid, $uid, (int)($_POST['friend_id'] ?? 0));
                flash('success', 'Друг уже в группе!');
                break;
            case 'remove_member':
                svc_remove_member($pdo, $gid, $uid, (int)($_POST['user_id'] ?? 0));
                flash('success', 'Готово, участник больше не в группе.');
                break;
            case 'delete_expense':
                svc_delete_expense($pdo, $gid, (int)($_POST['expense_id'] ?? 0), $uid);
                flash('success', 'Расход убран, балансы пересчитаны.');
                break;
            case 'settle':
                svc_add_settlement($pdo, $gid, $uid, (int)$_POST['from'], (int)$_POST['to'], (int)$_POST['amount']);
                if (!simplify_debts(group_net($pdo, $gid))) {
                    flash('success', 'Все в расчёте! Больше никто никому не скидывается 🎉');
                    $_SESSION['confetti'] = 1;
                } else {
                    flash('success', 'Спасибо! Перевод отмечен, баланс обновлён.');
                }
                break;
            case 'delete_group':
                svc_delete_group($pdo, $gid, $uid);
                flash('success', 'Группа удалена.');
                redirect('dashboard.php');
        }
    } catch (AppException $ex) {
        flash('error', $ex->getMessage());
    }
    redirect('group.php?id=' . $gid);
}

$cur = $g['currency'];
$members = group_members($pdo, $gid);
$names = array_column($members, 'name', 'id');
$net = group_net($pdo, $gid);
$plan = simplify_debts($net);
$expenses = group_expenses($pdo, $gid);
$settlements = group_settlements($pdo, $gid);
$isOwner = $g['owner_id'] == $uid;
$total = array_sum(array_column($expenses, 'amount_cents'));
$memberIds = array_map('intval', array_column($members, 'id'));
$friendsToAdd = array_values(array_filter(list_friends($pdo, $uid), fn($f) => !in_array((int)$f['id'], $memberIds, true)));
$fq = trim((string)($_GET['q'] ?? ''));
$fcat = (string)($_GET['cat'] ?? '');
$allCount = count($expenses);
if ($fq !== '' || $fcat !== '') {
    $expenses = array_values(array_filter($expenses, fn($x) =>
        ($fq === '' || mb_stripos($x['title'] . ' ' . $x['payer_name'], $fq) !== false) && ($fcat === '' || $x['category'] === $fcat)));
}

render_header($g['name'], $u);
?>
<p><a href="<?= e(url('dashboard.php')) ?>">← Все группы</a></p>
<section class="banner">
  <div>
    <p class="eyebrow"><?= e($cur) ?> · группа</p>
    <h1><?= e($g['name']) ?></h1>
    <p class="muted"><?= e($g['description'] ?: 'Общие траты компании') ?></p>
    <p style="margin:12px 0 0"><?= avatar_stack($memberIds, 6) ?> <span class="pill plain" style="background:#fff">Всего потратили: <?= e(fmt_money((int)$total, $cur)) ?></span></p>
  </div>
  <div class="banner-actions">
    <a class="btn" href="<?= e(url('expense_add.php?group_id=' . $gid)) ?>">+ Добавить расход</a>
    <a class="btn soft" href="<?= e(url('stats.php?group=' . $gid)) ?>">Статистика группы <span class="arrow-mark" aria-hidden="true">↗</span></a>
  </div>
</section>

<h2>Кто кому скидывается</h2>
<div class="card peach">
<?php if (!$plan): ?>
  <div class="empty"><?= avatar($uid, 'lg') ?><h3>Все в расчёте</h3><p>Никто никому ничего не должен.</p></div>
<?php else: foreach ($plan as $p): ?>
  <div class="list-row">
    <span class="person"><?= avatar($p['from']) ?><?= e($names[$p['from']] ?? '?') ?>
      <span class="muted">→</span> <?= avatar($p['to']) ?><?= e($names[$p['to']] ?? '?') ?></span>
    <span class="pill peach"><?= $uid === $p['from'] ? 'Ваша часть: ' : 'Скидывается: ' ?><?= e(fmt_money($p['amount'], $cur)) ?></span>
    <?php if ($uid === $p['from'] || $uid === $p['to'] || $isOwner): ?>
    <form method="post" class="inline" onsubmit="return confirm('Отметить, что перевод сделан?')">
      <?= csrf_field() ?><input type="hidden" name="action" value="settle">
      <input type="hidden" name="from" value="<?= $p['from'] ?>"><input type="hidden" name="to" value="<?= $p['to'] ?>">
      <input type="hidden" name="amount" value="<?= $p['amount'] ?>">
      <button class="small">Перевод сделан</button>
    </form>
    <?php endif; ?>
  </div>
<?php endforeach; endif; ?>
</div>

<h2>Баланс компании</h2>
<div class="card mint">
  <?php foreach ($members as $m): $b = $net[(int)$m['id']] ?? 0; [$cls, $txt] = balance_phrase($b, $cur, (int)$m['id'] === $uid); ?>
  <div class="list-row">
    <span class="person"><?= avatar((int)$m['id']) ?><span><?= e($m['name']) ?><small><?= $m['role'] === 'owner' ? 'владелец группы' : 'участник' ?></small></span></span>
    <span class="<?= e($cls) ?>"><?= e($txt) ?></span>
  </div>
  <?php endforeach; ?>
</div>

<h2>Расходы</h2>
<?php if ($allCount > 0): ?>
<form method="get" class="filters">
  <input type="hidden" name="id" value="<?= $gid ?>">
  <input type="search" name="q" value="<?= e($fq) ?>" placeholder="Найти расход или плательщика" aria-label="Поиск по расходам">
  <select name="cat" aria-label="Категория"><option value="">Все категории</option>
    <?php foreach (CATEGORIES as $c): ?><option value="<?= e($c) ?>" <?= $fcat === $c ? 'selected' : '' ?>><?= e(category_mark($c) . ' ' . $c) ?></option><?php endforeach; ?></select>
  <button class="soft">Найти</button>
  <?php if ($fq !== '' || $fcat !== ''): ?><a class="btn soft" href="<?= e(url('group.php?id=' . $gid)) ?>">Сбросить</a><?php endif; ?>
</form>
<?php endif; ?>
<?php if (!$expenses): ?>
  <div class="card empty"><h3><?= $allCount ? 'Ничего не нашлось' : 'Здесь пока тихо' ?></h3>
    <p class="muted"><?= $allCount ? 'Попробуйте другое слово или сбросьте фильтры.' : 'Добавьте первую покупку — например, продукты или такси.' ?></p></div>
<?php else: ?>
<div class="scroll"><table>
  <tr><th>Дата</th><th>Что</th><th>Заплатил(а)</th><th class="num">Сумма</th><th></th></tr>
  <?php foreach ($expenses as $x): ?>
  <tr>
    <td><?= e($x['expense_date']) ?></td>
    <td><span class="cat-ico sm" style="background:<?= e(category_color($x['category'])) ?>33"><?= e(category_mark($x['category'])) ?></span> <?= e($x['title']) ?> <span class="muted">· <?= e($x['category']) ?></span></td>
    <td><span class="person"><?= avatar((int)$x['payer_id'], 'sm') ?><?= e($x['payer_name']) ?></span></td>
    <td class="num"><?= e(fmt_money((int)$x['amount_cents'], $cur)) ?></td>
    <td class="num">
      <?php if ($isOwner || $uid == $x['created_by'] || $uid == $x['payer_id']): ?>
      <form method="post" class="inline" onsubmit="return confirm('Убрать этот расход?')">
        <?= csrf_field() ?><input type="hidden" name="action" value="delete_expense"><input type="hidden" name="expense_id" value="<?= $x['id'] ?>">
        <button class="small warn">Убрать</button>
      </form>
      <?php endif; ?>
    </td>
  </tr>
  <?php endforeach; ?>
</table></div>
<?php endif; ?>

<?php if ($settlements): ?>
<h2>Уже скинулись</h2>
<div class="scroll"><table>
  <tr><th>Когда</th><th>Кто кому</th><th class="num">Сумма</th></tr>
  <?php foreach ($settlements as $s): ?>
  <tr><td><?= e(substr($s['created_at'], 0, 16)) ?></td><td><?= e($s['from_name']) ?> → <?= e($s['to_name']) ?></td>
      <td class="num"><?= e(fmt_money((int)$s['amount_cents'], $cur)) ?></td></tr>
  <?php endforeach; ?>
</table></div>
<?php endif; ?>

<h2>Участники</h2>
<div class="card lav">
  <?php foreach ($members as $m): ?>
  <div class="list-row">
    <span class="person"><?= avatar((int)$m['id']) ?><span><?= e($m['name']) ?><small><?= e($m['email']) ?></small></span></span>
    <?php if ($m['role'] !== 'owner' && ($isOwner || $m['id'] == $uid)): ?>
    <form method="post" class="inline" onsubmit="return confirm('Убрать участника из группы?')">
      <?= csrf_field() ?><input type="hidden" name="action" value="remove_member"><input type="hidden" name="user_id" value="<?= $m['id'] ?>">
      <button class="small soft"><?= $m['id'] == $uid ? 'Выйти из группы' : 'Убрать' ?></button>
    </form>
    <?php endif; ?>
  </div>
  <?php endforeach; ?>
  <?php if ($friendsToAdd): ?>
  <p style="margin:18px 0 4px"><strong>Позвать друзей</strong></p>
  <?php foreach ($friendsToAdd as $f): ?>
  <div class="list-row">
    <span class="person"><?= avatar((int)$f['id']) ?><?= e($f['name']) ?></span>
    <form method="post" class="inline"><?= csrf_field() ?><input type="hidden" name="action" value="add_friend"><input type="hidden" name="friend_id" value="<?= (int)$f['id'] ?>">
      <button class="small">Добавить в группу</button></form>
  </div>
  <?php endforeach; else: ?>
  <p class="hint" style="margin-top:14px">Ищете, кого позвать? <a href="<?= e(url('friends.php')) ?>">Найдите друзей</a> — и добавляйте их в группу одним нажатием.</p>
  <?php endif; ?>
  <form method="post" class="row" style="margin-top:12px">
    <?= csrf_field() ?><input type="hidden" name="action" value="add_member">
    <div><label for="email">Или по email (человек должен быть в SplitBill)</label>
      <input id="email" type="email" name="email" required></div>
    <div class="fit"><button>Добавить</button></div>
  </form>
</div>

<?php if ($isOwner): ?>
<form method="post" onsubmit="return confirm('Удалить группу вместе со всеми расходами?')">
  <?= csrf_field() ?><input type="hidden" name="action" value="delete_group">
  <button class="small warn">Удалить группу</button>
</form>
<?php endif; ?>
<?php render_footer();
