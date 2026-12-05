<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$uid = (int)$u['id'];
$pdo = db();

$gid = (int)($_GET['group'] ?? 0) ?: null;
$period = (string)($_GET['period'] ?? '90');
$group = null;
if ($gid) {
    try { $group = require_group_access($pdo, $gid, $uid); }
    catch (AppException $ex) { http_response_code($ex->getCode()); exit(e($ex->getMessage())); }
}
$currencies = user_currencies($pdo, $uid);
$cur = $group ? $group['currency'] : (in_array($_GET['cur'] ?? '', $currencies, true) ? $_GET['cur'] : ($currencies[0] ?? 'KZT'));
$d = stats_data($pdo, $uid, $cur, $gid, $period);
$period = $d['period'];
$t = $d['totals'];
$labels = array_map(fn($k) => bucket_label($k, $d['bucket']), $d['keys']);
$hasData = $t['share'] > 0 || $t['paid'] > 0 || $t['received'] > 0 || $t['sent'] > 0;
$myGroups = user_groups($pdo, $uid);

render_header('Статистика', $u);
?>
<section class="banner">
  <div>
    <p class="eyebrow">Мои финансы в компании</p>
    <h1>Статистика<?= $group ? ': ' . e($group['name']) : '' ?></h1>
    <p class="muted">Сколько, когда и на что вы тратили вместе с друзьями.</p>
  </div>
</section>

<form method="get" class="filters" id="filters">
  <select name="group" aria-label="Группа" onchange="this.form.submit()">
    <option value="">Все группы</option>
    <?php foreach ($myGroups as $g): ?>
      <option value="<?= $g['id'] ?>" <?= $gid === (int)$g['id'] ? 'selected' : '' ?>><?= e($g['name']) ?> (<?= e($g['currency']) ?>)</option>
    <?php endforeach; ?>
  </select>
  <select name="period" aria-label="Период" onchange="this.form.submit()">
    <?php foreach (stats_periods() as $k => $v): ?><option value="<?= $k ?>" <?= $period === (string)$k ? 'selected' : '' ?>><?= e($v) ?></option><?php endforeach; ?>
  </select>
  <?php if (!$group && count($currencies) > 1): ?>
  <select name="cur" aria-label="Валюта" onchange="this.form.submit()">
    <?php foreach ($currencies as $c): ?><option <?= $cur === $c ? 'selected' : '' ?>><?= e($c) ?></option><?php endforeach; ?>
  </select>
  <?php endif; ?>
  <noscript><button>Показать</button></noscript>
</form>

<?php if (!$hasData): ?>
  <div class="card empty"><?= avatar($uid, 'lg') ?><h3>За этот период пока тихо</h3>
    <p class="muted">Добавьте расходы в группе — и здесь появятся графики. Или выберите период подлиннее.</p></div>
<?php else: ?>

<div class="tiles">
  <div class="tile"><span class="ico mint">🧾</span><div><div class="tl">Моя доля расходов</div><div class="tv"><?= e(fmt_money($t['share'], $cur)) ?></div>
    <div class="ts">≈ <?= e(fmt_money($t['avg_day'], $cur)) ?> в день</div></div></div>
  <div class="tile"><span class="ico lav">💳</span><div><div class="tl">Заплатил(а) из своего кармана</div><div class="tv"><?= e(fmt_money($t['paid'], $cur)) ?></div>
    <div class="ts"><?= $t['paid'] >= $t['share'] ? 'за друзей: ' . e(fmt_money($t['paid'] - $t['share'], $cur)) : 'друзья платили за вас' ?></div></div></div>
  <div class="tile"><span class="ico amber">🪙</span><div><div class="tl">Мне вернули</div><div class="tv"><?= e(fmt_money($t['received'], $cur)) ?></div>
    <div class="ts">переводами от друзей</div></div></div>
  <div class="tile"><span class="ico peach">💸</span><div><div class="tl">Я перевёл(а) друзьям</div><div class="tv"><?= e(fmt_money($t['sent'], $cur)) ?></div>
    <div class="ts">в счёт моих частей</div></div></div>
</div>

<div class="card now">
  <strong>Сейчас по расчётам:</strong>
  <span class="pill mint">Вам вернут: <?= e(fmt_money($d['net_now']['owed_to_me'], $cur)) ?></span>
  <span class="pill peach">Вы скидываетесь: <?= e(fmt_money($d['net_now']['i_owe'], $cur)) ?></span>
</div>

<h2>Когда и сколько</h2>
<div class="card">
  <div class="legend">
    <span><i style="background:#8f7df0"></i>Моя доля</span>
    <span><i style="background:#7fd1ae"></i>Заплатил(а)</span>
    <span><i style="background:#ffd36b"></i>Получил(а) переводами</span>
  </div>
  <div class="scroll"><div class="chart-wrap"><?= chart_bars($labels, [
      ['name' => 'Моя доля', 'color' => '#8f7df0', 'values' => $d['series']['share']],
      ['name' => 'Заплатил(а)', 'color' => '#7fd1ae', 'values' => $d['series']['paid']],
      ['name' => 'Получил(а)', 'color' => '#ffd36b', 'values' => $d['series']['received']],
  ], $cur) ?></div></div>
  <p class="hint">По <?= $d['bucket'] === 'day' ? 'дням' : 'месяцам' ?>. Наведите на столбец — увидите точную сумму.</p>
</div>

<div class="two">
  <div>
    <h2>На что трачу</h2>
    <div class="card">
    <?php if (!$d['by_category']): ?><p class="muted">Нет трат за период.</p><?php else:
        $slices = array_map(fn($r) => ['label' => $r['category'], 'value' => $r['cents'], 'color' => category_color($r['category'])], $d['by_category']);
        $sum = array_sum(array_column($d['by_category'], 'cents')); ?>
      <div class="donut-box">
        <?= chart_donut($slices, chart_abbr($sum / 100), $cur) ?>
        <div class="cat-list">
          <?php foreach ($d['by_category'] as $r): $pc = $sum ? round($r['cents'] / $sum * 100) : 0; ?>
          <div class="cat-row">
            <span class="cat-ico" style="background:<?= e(category_color($r['category'])) ?>33"><?= e(category_emoji($r['category'])) ?></span>
            <span class="cat-name"><?= e($r['category']) ?><small><?= e(fmt_money($r['cents'], $cur)) ?></small></span>
            <span class="pill plain"><?= $pc ?>%</span>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
    <?php endif; ?>
    </div>
  </div>

  <div>
    <?php if ($group): ?>
    <h2>Кто сколько заплатил</h2>
    <div class="card">
      <?php if (!$d['payers']): ?><p class="muted">Пока нет трат.</p><?php else:
        $ps = []; foreach ($d['payers'] as $i => $r) $ps[] = ['label' => $r['name'], 'value' => $r['cents'], 'color' => PALETTE[$i % 6]];
        $psum = array_sum(array_column($d['payers'], 'cents')); ?>
      <div class="donut-box">
        <?= chart_donut($ps, chart_abbr($psum / 100), 'всего, ' . $cur) ?>
        <div class="cat-list">
          <?php foreach ($d['payers'] as $i => $r): ?>
          <div class="cat-row">
            <?= avatar($r['id']) ?>
            <span class="cat-name"><?= e($r['name']) ?><small><?= e(fmt_money($r['cents'], $cur)) ?></small></span>
            <span class="pill plain" style="background:<?= PALETTE[$i % 6] ?>44"><?= round($r['cents'] / $psum * 100) ?>%</span>
          </div>
          <?php endforeach; ?>
        </div>
      </div>
      <?php endif; ?>
    </div>
    <?php else: ?>
    <h2>По группам</h2>
    <div class="card">
      <?php if (!$d['by_group']): ?><p class="muted">Нет трат за период.</p><?php else:
        $gmax = max(array_column($d['by_group'], 'cents')); foreach ($d['by_group'] as $r): ?>
        <div class="hbar">
          <div class="hbar-top"><a href="<?= e(url('stats.php?group=' . $r['id'] . '&period=' . $period)) ?>"><?= e($r['name']) ?></a>
            <span><?= e(fmt_money($r['cents'], $cur)) ?></span></div>
          <div class="hbar-track"><div class="hbar-fill" style="width:<?= max(3, round($r['cents'] / $gmax * 100)) ?>%"></div></div>
        </div>
      <?php endforeach; endif; ?>
    </div>
    <?php endif; ?>
  </div>
</div>

<h2>Самые крупные траты</h2>
<?php if (!$d['top']): ?><div class="card"><p class="muted">Нет трат за период.</p></div><?php else: ?>
<div class="scroll"><table>
  <tr><th>Что</th><th>Группа</th><th>Дата</th><th class="num">Моя доля</th></tr>
  <?php foreach ($d['top'] as $r): ?>
  <tr>
    <td><span class="cat-ico sm" style="background:<?= e(category_color($r['category'])) ?>33"><?= e(category_emoji($r['category'])) ?></span> <?= e($r['title']) ?></td>
    <td><?= e($r['gname']) ?></td><td><?= e($r['expense_date']) ?></td>
    <td class="num"><?= e(fmt_money((int)$r['share_cents'], $cur)) ?></td>
  </tr>
  <?php endforeach; ?>
</table></div>
<?php endif; ?>
<?php endif; ?>
<?php render_footer();
