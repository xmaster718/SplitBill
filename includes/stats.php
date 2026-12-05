<?php
declare(strict_types=1);
// Статистика пользователя: сколько, когда и на что потрачено/получено.

const CATEGORY_META = [
    'Еда'         => ['ЕД', '#f2a58a'],
    'Транспорт'   => ['ТР', '#8cc6f2'],
    'Жильё'       => ['ЖЛ', '#8f7df0'],
    'Развлечения' => ['РА', '#f5a3c7'],
    'Покупки'     => ['ПО', '#7fd1ae'],
    'Другое'      => ['ДР', '#ffd36b'],
];
const PALETTE = ['#8f7df0', '#f2a58a', '#7fd1ae', '#ffd36b', '#8cc6f2', '#f5a3c7'];

function category_mark(string $c): string { return CATEGORY_META[$c][0] ?? 'ДР'; }
function category_color(string $c): string { return CATEGORY_META[$c][1] ?? '#ffd36b'; }

function stats_periods(): array { return ['30' => '30 дней', '90' => '3 месяца', '365' => 'Год', 'all' => 'Всё время']; }

/** Валюты групп пользователя: самая частая — первая. */
function user_currencies(PDO $pdo, int $uid): array
{
    $st = $pdo->prepare('SELECT g.currency FROM expense_groups g JOIN group_members m ON m.group_id=g.id AND m.user_id=? GROUP BY g.currency ORDER BY COUNT(*) DESC, g.currency');
    $st->execute([$uid]);
    return $st->fetchAll(PDO::FETCH_COLUMN);
}

/** Моя доля расходов с начала текущего месяца. */
function month_share(PDO $pdo, int $uid, string $cur): int
{
    $st = $pdo->prepare('SELECT COALESCE(SUM(s.share_cents),0) FROM expense_shares s JOIN expenses e ON e.id=s.expense_id
        JOIN expense_groups g ON g.id=e.group_id JOIN group_members m ON m.group_id=g.id AND m.user_id=?
        WHERE s.user_id=? AND g.currency=? AND e.expense_date >= ?');
    $st->execute([$uid, $uid, $cur, date('Y-m-01')]);
    return (int)$st->fetchColumn();
}

function bucket_label(string $key, string $bucket): string
{
    static $m = ['янв', 'фев', 'мар', 'апр', 'май', 'июн', 'июл', 'авг', 'сен', 'окт', 'ноя', 'дек'];
    if ($bucket === 'day') return substr($key, 8, 2) . '.' . substr($key, 5, 2);
    return $m[(int)substr($key, 5, 2) - 1] . ' ' . substr($key, 2, 2);
}

function stats_data(PDO $pdo, int $uid, string $cur, ?int $gid, string $period): array
{
    if (!isset(stats_periods()[$period])) $period = '90';

    $sql = 'SELECT g.id,g.name FROM expense_groups g JOIN group_members m ON m.group_id=g.id AND m.user_id=? WHERE g.currency=?';
    $args = [$uid, $cur];
    if ($gid) { $sql .= ' AND g.id=?'; $args[] = $gid; }
    $st = $pdo->prepare($sql);
    $st->execute($args);
    $groups = $st->fetchAll();
    $ids = array_map(fn($g) => (int)$g['id'], $groups);

    $today = new DateTimeImmutable('today');
    $bucket = $period === '30' ? 'day' : 'month';
    $out = [
        'currency' => $cur, 'period' => $period, 'group_id' => $gid, 'bucket' => $bucket,
        'keys' => [], 'series' => ['share' => [], 'paid' => [], 'received' => []],
        'totals' => ['share' => 0, 'paid' => 0, 'received' => 0, 'sent' => 0, 'avg_day' => 0, 'days' => 1],
        'by_category' => [], 'by_group' => [], 'top' => [], 'payers' => [],
        'net_now' => ['owed_to_me' => 0, 'i_owe' => 0],
    ];
    if (!$ids) return $out;
    $in = implode(',', array_fill(0, count($ids), '?'));

    // начало периода
    if ($period === 'all') {
        $st = $pdo->prepare("SELECT MIN(expense_date) FROM expenses WHERE group_id IN ($in)");
        $st->execute($ids);
        $min = $st->fetchColumn();
        $start = $min ? new DateTimeImmutable((string)$min) : $today;
        $cap = $today->modify('first day of this month')->modify('-23 months');
        if ($start < $cap) $start = $cap;
    } else {
        $start = $today->modify("-{$period} days");
    }
    $startStr = $start->format('Y-m-d');

    // ключи корзин (заполняем нулями, чтобы график не имел «дыр»)
    $keys = [];
    if ($bucket === 'day') {
        for ($d = $start; $d <= $today; $d = $d->modify('+1 day')) $keys[] = $d->format('Y-m-d');
    } else {
        for ($d = $start->modify('first day of this month'); $d <= $today; $d = $d->modify('+1 month')) $keys[] = $d->format('Y-m');
    }
    $zero = array_fill_keys($keys, 0);
    $out['keys'] = $keys;
    $fmt = $bucket === 'day' ? '%Y-%m-%d' : '%Y-%m';
    $share = $paid = $recv = $sent = $zero;
    $cats = [];

    // моя доля: по корзинам и категориям
    $st = $pdo->prepare("SELECT e.category, DATE_FORMAT(e.expense_date,'$fmt') b, SUM(s.share_cents) c
        FROM expense_shares s JOIN expenses e ON e.id=s.expense_id
        WHERE s.user_id=? AND e.group_id IN ($in) AND e.expense_date>=? GROUP BY e.category, b");
    $st->execute([$uid, ...$ids, $startStr]);
    foreach ($st->fetchAll() as $r) {
        if (isset($share[$r['b']])) $share[$r['b']] += (int)$r['c'];
        $cats[$r['category']] = ($cats[$r['category']] ?? 0) + (int)$r['c'];
    }
    // заплатил из своих
    $st = $pdo->prepare("SELECT DATE_FORMAT(expense_date,'$fmt') b, SUM(amount_cents) c FROM expenses
        WHERE payer_id=? AND group_id IN ($in) AND expense_date>=? GROUP BY b");
    $st->execute([$uid, ...$ids, $startStr]);
    foreach ($st->fetchAll() as $r) if (isset($paid[$r['b']])) $paid[$r['b']] = (int)$r['c'];
    // переводы: получил (to_user) / отправил (from_user)
    $moves = ['to_user' => $zero, 'from_user' => $zero];
    foreach (array_keys($moves) as $col) {
        $st = $pdo->prepare("SELECT DATE_FORMAT(created_at,'$fmt') b, SUM(amount_cents) c FROM settlements
            WHERE $col=? AND group_id IN ($in) AND DATE(created_at)>=? GROUP BY b");
        $st->execute([$uid, ...$ids, $startStr]);
        foreach ($st->fetchAll() as $r) if (isset($moves[$col][$r['b']])) $moves[$col][$r['b']] = (int)$r['c'];
    }
    $recv = $moves['to_user'];
    $sent = $moves['from_user'];

    arsort($cats);
    $out['series'] = ['share' => array_values($share), 'paid' => array_values($paid), 'received' => array_values($recv)];
    $days = max(1, (int)$start->diff($today)->days + 1);
    $out['totals'] = [
        'share' => array_sum($share), 'paid' => array_sum($paid), 'received' => array_sum($recv),
        'sent' => array_sum($sent), 'days' => $days, 'avg_day' => intdiv(array_sum($share), $days),
    ];
    foreach ($cats as $c => $v) $out['by_category'][] = ['category' => $c, 'cents' => $v];

    $st = $pdo->prepare("SELECT g.id,g.name,SUM(s.share_cents) c FROM expense_shares s JOIN expenses e ON e.id=s.expense_id
        JOIN expense_groups g ON g.id=e.group_id WHERE s.user_id=? AND e.group_id IN ($in) AND e.expense_date>=?
        GROUP BY g.id,g.name ORDER BY c DESC");
    $st->execute([$uid, ...$ids, $startStr]);
    foreach ($st->fetchAll() as $r) $out['by_group'][] = ['id' => (int)$r['id'], 'name' => $r['name'], 'cents' => (int)$r['c']];

    $st = $pdo->prepare("SELECT e.title,e.expense_date,e.category,g.name gname,s.share_cents FROM expense_shares s
        JOIN expenses e ON e.id=s.expense_id JOIN expense_groups g ON g.id=e.group_id
        WHERE s.user_id=? AND e.group_id IN ($in) AND e.expense_date>=? ORDER BY s.share_cents DESC, e.id DESC LIMIT 5");
    $st->execute([$uid, ...$ids, $startStr]);
    $out['top'] = $st->fetchAll();

    if ($gid) {
        $st = $pdo->prepare('SELECT u.id,u.name,SUM(e.amount_cents) c FROM expenses e JOIN users u ON u.id=e.payer_id
            WHERE e.group_id=? AND e.expense_date>=? GROUP BY u.id,u.name ORDER BY c DESC');
        $st->execute([$gid, $startStr]);
        foreach ($st->fetchAll() as $r) $out['payers'][] = ['id' => (int)$r['id'], 'name' => $r['name'], 'cents' => (int)$r['c']];
    }

    foreach ($ids as $id) {
        $me = group_net($pdo, $id)[$uid] ?? 0;
        if ($me > 0) $out['net_now']['owed_to_me'] += $me; else $out['net_now']['i_owe'] += -$me;
    }
    return $out;
}
