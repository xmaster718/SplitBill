<?php
declare(strict_types=1);

/** Делит сумму (в тиынах) поровну; остаток раздаётся по 1 тиыну первым участникам. */
function split_equal(int $total, array $userIds): array
{
    $n = count($userIds);
    if ($n === 0) return [];
    $base = intdiv($total, $n);
    $rem = $total - $base * $n;
    $res = [];
    foreach (array_values($userIds) as $i => $uid) {
        $res[(int)$uid] = $base + ($i < $rem ? 1 : 0);
    }
    return $res;
}

/**
 * Упрощение долгов: из чистых балансов (user_id => cents; + получает, - должен)
 * строит минимальный набор переводов [from, to, amount].
 */
function simplify_debts(array $net): array
{
    $cred = [];
    $debt = [];
    foreach ($net as $u => $v) {
        if ($v > 0) $cred[$u] = $v;
        elseif ($v < 0) $debt[$u] = -$v;
    }
    arsort($cred);
    arsort($debt);
    $out = [];
    while ($cred && $debt) {
        $cu = array_key_first($cred);
        $du = array_key_first($debt);
        $amt = min($cred[$cu], $debt[$du]);
        $out[] = ['from' => (int)$du, 'to' => (int)$cu, 'amount' => $amt];
        $cred[$cu] -= $amt;
        $debt[$du] -= $amt;
        if ($cred[$cu] === 0) unset($cred[$cu]);
        if ($debt[$du] === 0) unset($debt[$du]);
        arsort($cred);
        arsort($debt);
    }
    return $out;
}

/** "1 250,50" / "1250.5" -> 125050 (тиыны) или null, если формат неверный. */
function parse_money(string $s): ?int
{
    $s = str_replace([' ', "\u{00A0}"], '', trim($s));
    if (!preg_match('/^(\d{1,10})(?:[.,](\d{1,2}))?$/', $s, $m)) return null;
    return (int)$m[1] * 100 + (int)str_pad($m[2] ?? '0', 2, '0');
}

function cents_to_str(int $c): string
{
    return ($c < 0 ? '-' : '') . intdiv(abs($c), 100) . '.' . str_pad((string)(abs($c) % 100), 2, '0', STR_PAD_LEFT);
}

/**
 * Деление чека по позициям: items = [['price'=>cents, 'users'=>[ids]], ...]
 * Каждая позиция делится поровну между теми, кто на неё "посажен".
 * Возвращает [итого, [user_id => доля]].
 */
function shares_from_items(array $items): array
{
    $total = 0;
    $shares = [];
    foreach ($items as $it) {
        $total += (int)$it['price'];
        foreach (split_equal((int)$it['price'], array_values(array_unique(array_map('intval', $it['users'])))) as $u => $c) {
            $shares[$u] = ($shares[$u] ?? 0) + $c;
        }
    }
    return [$total, $shares];
}
