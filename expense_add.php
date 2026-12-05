<?php
require __DIR__ . '/includes/bootstrap.php';
$u = require_login();
$uid = (int)$u['id'];
$gid = (int)($_GET['group_id'] ?? $_POST['group_id'] ?? 0);
$pdo = db();
try {
    $g = require_group_access($pdo, $gid, $uid);
} catch (AppException $ex) {
    http_response_code($ex->getCode());
    exit(e($ex->getMessage()));
}
$members = group_members($pdo, $gid);
$mode = in_array($_POST['split_type'] ?? '', ['equal', 'exact', 'items'], true) ? $_POST['split_type'] : 'equal';

if ($_SERVER['REQUEST_METHOD'] === 'POST') {
    csrf_verify();
    try {
        $shares = [];
        $parts = $_POST['participants'] ?? [];
        $type = $mode;
        if ($mode === 'items') {
            $raw = json_decode((string)($_POST['items_json'] ?? '[]'), true);
            if (!is_array($raw) || !$raw) throw new AppException('Добавьте в чек хотя бы одну позицию.');
            $items = [];
            foreach ($raw as $it) {
                $name = trim((string)($it['name'] ?? '')) ?: 'Позиция';
                $price = parse_money((string)($it['price'] ?? ''));
                if ($price === null || $price <= 0) throw new AppException("Проверьте цену позиции «{$name}».");
                $users = array_map('intval', is_array($it['users'] ?? null) ? $it['users'] : []);
                if (!$users) throw new AppException("На «{$name}» пока никого нет — перетащите туда аватары.");
                $items[] = ['price' => $price, 'users' => $users];
            }
            [$amount, $shares] = shares_from_items($items);
            $parts = array_keys($shares);
            $type = 'exact';
        } else {
            $amount = parse_money((string)($_POST['amount'] ?? ''));
            if ($amount === null) throw new AppException('Сумма — число, например 1250 или 1250,50.');
            if ($mode === 'exact') {
                foreach ($_POST['share'] ?? [] as $k => $v) {
                    $c = parse_money((string)$v);
                    if ($v !== '' && $c === null) throw new AppException('Проверьте суммы долей.');
                    $shares[(int)$k] = $c ?? 0;
                }
            }
        }
        svc_add_expense($pdo, $gid, $uid, [
            'title' => $_POST['title'] ?? '', 'amount_cents' => $amount, 'payer_id' => $_POST['payer_id'] ?? 0,
            'participants' => $parts, 'split_type' => $type, 'shares' => $shares,
            'expense_date' => $_POST['expense_date'] ?? date('Y-m-d'), 'category' => $_POST['category'] ?? 'Другое',
        ]);
        flash('success', 'Расход добавлен — балансы пересчитаны.');
        redirect('group.php?id=' . $gid);
    } catch (AppException $ex) {
        flash('error', $ex->getMessage());
    }
}

$jsMembers = array_map(fn($m) => ['id' => (int)$m['id'], 'name' => $m['name'], 'emoji' => avatar_emoji((int)$m['id']), 'tone' => avatar_tone((int)$m['id'])], $members);
$payer = (int)($_POST['payer_id'] ?? $uid);
render_header('Новый расход', $u);
?>
<p><a href="<?= e(url('group.php?id=' . $gid)) ?>">← <?= e($g['name']) ?></a></p>
<h1>Что оплатили?</h1>
<form method="post" class="card" id="expense-form"
      data-members="<?= e(json_encode($jsMembers, JSON_UNESCAPED_UNICODE)) ?>"
      data-payer="<?= $payer ?>" data-items="<?= e($_POST['items_json'] ?? '[]') ?>" data-currency="<?= e($g['currency']) ?>">
  <?= csrf_field() ?><input type="hidden" name="group_id" value="<?= $gid ?>">
  <label for="title">Название</label>
  <input id="title" name="title" value="<?= e($_POST['title'] ?? '') ?>" required maxlength="150" placeholder="Ужин в «Нома»">
  <div class="row">
    <div><label for="date">Дата</label><input id="date" type="date" name="expense_date" value="<?= e($_POST['expense_date'] ?? date('Y-m-d')) ?>" required></div>
    <div><label for="category">Категория</label>
      <select id="category" name="category"><?php foreach (CATEGORIES as $c): ?><option value="<?= e($c) ?>" <?= ($_POST['category'] ?? '') === $c ? 'selected' : '' ?>><?= e(category_emoji($c) . ' ' . $c) ?></option><?php endforeach; ?></select></div>
  </div>

  <label>Как делим?</label>
  <fieldset class="modes">
    <label><input type="radio" name="split_type" value="equal" <?= $mode === 'equal' ? 'checked' : '' ?>><span>Поровну</span></label>
    <label><input type="radio" name="split_type" value="exact" <?= $mode === 'exact' ? 'checked' : '' ?>><span>Суммами</span></label>
    <label><input type="radio" name="split_type" value="items" <?= $mode === 'items' ? 'checked' : '' ?>><span>По чеку</span></label>
  </fieldset>

  <label>Кто заплатил</label>
  <div class="dropzone" id="payer-zone" aria-live="polite"></div>
  <input type="hidden" name="payer_id" id="payer_id" value="<?= $payer ?>">
  <div class="tray" id="tray" role="group" aria-label="Участники"></div>
  <p class="hint">Перетащите аватар в нужное место. На телефоне — коснитесь аватара, затем нужного места.</p>

  <div id="panel-amount">
    <label for="amount">Сумма, <?= e($g['currency']) ?></label>
    <input id="amount" name="amount" inputmode="decimal" value="<?= e($_POST['amount'] ?? '') ?>" placeholder="12 500">
  </div>

  <div id="panel-people">
    <label>За кого платили</label>
    <?php foreach ($members as $m):
      $checked = !isset($_POST['participants']) || in_array((string)$m['id'], array_map('strval', $_POST['participants']), true); ?>
    <div class="pick">
      <input type="checkbox" id="p<?= $m['id'] ?>" name="participants[]" value="<?= $m['id'] ?>" <?= $checked ? 'checked' : '' ?>>
      <label for="p<?= $m['id'] ?>" class="chip" style="margin:0"><?= avatar((int)$m['id'], 'sm') ?><?= e($m['name']) ?></label>
      <input type="text" class="share" name="share[<?= $m['id'] ?>]" inputmode="decimal" placeholder="Часть" value="<?= e($_POST['share'][$m['id']] ?? '') ?>" aria-label="Часть: <?= e($m['name']) ?>">
    </div>
    <?php endforeach; ?>
    <p class="hint" id="people-hint"></p>
  </div>

  <div id="panel-items">
    <label>Чек</label>
    <div id="lines"></div>
    <p><button type="button" class="soft small" id="add-line">+ Добавить позицию</button></p>
    <p class="total">Итого: <span id="items-total">0,00</span> <?= e($g['currency']) ?></p>
    <input type="hidden" name="items_json" id="items_json">
  </div>

  <p><button>Сохранить расход</button></p>
</form>
<script src="<?= e(url('assets/expense.js')) ?>"></script>
<?php render_footer();
