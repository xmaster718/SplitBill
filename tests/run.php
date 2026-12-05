<?php
// Запуск: php tests/run.php  (БД не нужна)
declare(strict_types=1);
require __DIR__ . '/../includes/split.php';

$fails = 0;
function check(string $name, bool $ok): void
{
    global $fails;
    echo ($ok ? "  ok   " : "  FAIL ") . $name . "\n";
    if (!$ok) $fails++;
}

// split_equal
$s = split_equal(10000, [1, 2, 3]);
check('равное деление 100.00 на 3: сумма сохраняется', array_sum($s) === 10000);
check('остаток в 1 тиын уходит первому', $s[1] === 3334 && $s[2] === 3333 && $s[3] === 3333);
check('пустой список участников', split_equal(100, []) === []);
check('1 тиын на двоих', array_sum(split_equal(1, [5, 6])) === 1);

// simplify_debts
$net = [1 => 6000, 2 => -2000, 3 => -4000];
$plan = simplify_debts($net);
check('2 должника -> 2 перевода', count($plan) === 2);
check('сумма переводов равна долгам', array_sum(array_column($plan, 'amount')) === 6000);

$chain = simplify_debts([1 => 0, 2 => 0, 3 => 0]);
check('нулевые балансы -> переводов нет', $chain === []);

// проверяем, что после применения переводов балансы обнуляются
$net = [1 => 5000, 2 => 1000, 3 => -2500, 4 => -3500];
foreach (simplify_debts($net) as $t) { $net[$t['from']] += $t['amount']; $net[$t['to']] -= $t['amount']; }
check('после переводов все балансы = 0', array_sum(array_map('abs', $net)) === 0);

// parse_money
check('parse "1250,50"', parse_money('1250,50') === 125050);
check('parse "1 250.5"', parse_money('1 250.5') === 125050);
check('parse "abc" -> null', parse_money('abc') === null);
check('parse "-5" -> null', parse_money('-5') === null);
check('parse "10.999" -> null', parse_money('10.999') === null);
check('cents_to_str', cents_to_str(5) === '0.05' && cents_to_str(125050) === '1250.50');

// shares_from_items
[$tot, $sh] = shares_from_items([
    ['price' => 30000, 'users' => [1, 2, 3]],
    ['price' => 10001, 'users' => [2]],
]);
check('чек: итого 400.01', $tot === 40001);
check('чек: доли суммируются в итого', array_sum($sh) === 40001);
check('чек: позиция только на одного', $sh[2] === 10000 + 10001);

echo $fails === 0 ? "\nВсе тесты пройдены\n" : "\nПровалено: $fails\n";
exit($fails === 0 ? 0 : 1);
