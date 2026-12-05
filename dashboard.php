<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$pdo = db();

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    try {
        $gid = svc_create_group($pdo, (int)$u['id'], (string)($_POST['name'] ?? ''), (string)($_POST['description'] ?? ''), (string)($_POST['currency'] ?? 'KZT'));
        flash('success', 'Группа готова! Теперь позовите друзей — добавьте их по email.');
        redirect('group.php?id=' . $gid);
    } catch (AppException $ex) {
        flash('error', $ex->getMessage());
    }
}

$groups = user_groups($pdo, (int)$u['id']);
$tints = ['mint', 'lav', 'peach', 'amber'];
$cur = user_currencies($pdo, (int)$u['id'])[0] ?? $GLOBALS['config']['default_currency'];

// чистые балансы + участники для превью
$nets = []; $owed = 0; $owe = 0; $preview = [];
foreach ($groups as $g) {
    $nets[$g['id']] = group_net($pdo, (int)$g['id'])[(int)$u['id']] ?? 0;
    if ($g['currency'] === $cur) { if ($nets[$g['id']] > 0) $owed += $nets[$g['id']]; else $owe += -$nets[$g['id']]; }
    $preview[$g['id']] = array_map(fn($m) => (int)$m['id'], group_members($pdo, (int)$g['id']));
}
$month = month_share($pdo, (int)$u['id'], $cur);

render_header('Мои группы', $u);
?>
<section class="banner">
  <div>
    <p class="eyebrow">Добро пожаловать</p>
    <h1>Привет, <?= e($u['name']) ?>!</h1>
    <p class="muted">Вот как обстоят дела в ваших компаниях.</p>
  </div>
  <div class="banner-actions"><a class="btn" href="#new">+ Новая группа</a><a class="btn soft" href="<?= e(url('stats.php')) ?>">Статистика <span class="arrow-mark" aria-hidden="true">↗</span></a></div>
</section>

<?php if ($groups): ?>
<div class="layout-toolbar" role="group" aria-label="Вариант расположения групп">
  <span>Расположение</span>
  <button type="button" class="layout-choice is-active" data-layout-choice="1" aria-pressed="true">Сетка</button>
  <button type="button" class="layout-choice" data-layout-choice="2" aria-pressed="false">Список</button>
  <button type="button" class="layout-choice" data-layout-choice="3" aria-pressed="false">Акцент</button>
  <button type="button" class="layout-choice" data-layout-choice="4" aria-pressed="false">Коллаж</button>
</div>
<div class="tiles">
  <div class="tile"><span class="ico mint">+</span><div><div class="tl">Вам вернут</div><div class="tv"><?= e(fmt_money($owed, $cur)) ?></div></div></div>
  <div class="tile"><span class="ico peach">−</span><div><div class="tl">Вы скидываетесь</div><div class="tv"><?= e(fmt_money($owe, $cur)) ?></div></div></div>
  <div class="tile"><span class="ico lav">30</span><div><div class="tl">Моя доля за этот месяц</div><div class="tv"><?= e(fmt_money($month, $cur)) ?></div></div></div>
</div>
<div class="grid group-layout" data-layout="1">
<?php foreach ($groups as $g):
    [$cls, $txt] = balance_phrase($nets[$g['id']], $g['currency'], true); ?>
  <a class="card card-link <?= $tints[$g['id'] % 4] ?>" href="<?= e(url('group.php?id=' . $g['id'])) ?>">
    <h3><?= e($g['name']) ?></h3>
    <p class="muted" style="margin:.2em 0"><?= e($g['description'] ?: 'Без описания') ?></p>
    <div class="meta"><?= avatar_stack($preview[$g['id']]) ?><span class="muted"><?= (int)$g['members_count'] ?> уч.</span></div>
    <span class="<?= e($cls) ?>"><?= e($txt) ?></span>
  </a>
<?php endforeach; ?>
</div>
<?php else: ?>
  <div class="card empty"><?= avatar((int)$u['id'], 'lg') ?><h3>Пока нет ни одной группы</h3>
    <p class="muted">Создайте первую — например, «Поездка» или «Квартира» — и добавьте друзей.</p></div>
<?php endif; ?>

<h2 id="new">Новая группа</h2>
<form method="post" class="card">
  <?= csrf_field() ?>
  <div class="row">
    <div><label for="name">Как назовём?</label><input id="name" name="name" required maxlength="100" placeholder="Поездка на Кольсай"></div>
    <div><label for="description">Пара слов о группе</label><input id="description" name="description" maxlength="255"></div>
    <div style="flex:0 1 110px"><label for="currency">Валюта</label><input id="currency" name="currency" value="KZT" maxlength="3" pattern="[A-Za-z]{3}"></div>
    <div class="fit"><button>Создать группу</button></div>
  </div>
</form>
<?php render_footer();
