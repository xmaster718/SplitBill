<?php
// Метрики в формате Prometheus: GET /metrics.php
// Доступ:
//  * если задан METRICS_TOKEN — нужен заголовок Authorization: Bearer <токен> (или ?token=);
//  * если токен не задан — отвечаем только на прямые запросы: всё, что пришло через
//    Cloudflare/прокси (есть CF-Connecting-IP / X-Forwarded-For), получает 403.
require __DIR__ . '/includes/bootstrap.php';

$token = (string)($GLOBALS['config']['metrics_token'] ?? '');
$hdr = $_SERVER['HTTP_AUTHORIZATION'] ?? $_SERVER['REDIRECT_HTTP_AUTHORIZATION']
    ?? (function_exists('getallheaders') ? (getallheaders()['Authorization'] ?? '') : '');
$given = preg_match('/^Bearer\s+(.+)$/i', (string)$hdr, $m) ? $m[1] : (string)($_GET['token'] ?? '');
$viaProxy = isset($_SERVER['HTTP_CF_CONNECTING_IP']) || isset($_SERVER['HTTP_X_FORWARDED_FOR']);
if (($token !== '' && !hash_equals($token, $given)) || ($token === '' && $viaProxy)) {
    http_response_code(403);
    exit('forbidden');
}

header('Content-Type: text/plain; version=0.0.4; charset=utf-8');

$out = [];
$metric = static function (string $name, string $type, string $help, array $samples) use (&$out): void {
    $out[] = "# HELP $name $help";
    $out[] = "# TYPE $name $type";
    foreach ($samples as [$labels, $value]) {
        $out[] = $name . $labels . ' ' . $value;
    }
};

$up = 1; $dbSeconds = 0.0; $r = ['u' => 0, 'g' => 0, 'e' => 0, 's' => 0, 'n24' => 0]; $money = [];
try {
    $t = microtime(true);
    $pdo = db();
    $pdo->query('SELECT 1');
    $dbSeconds = microtime(true) - $t;
    $r = $pdo->query('SELECT (SELECT COUNT(*) FROM users) u, (SELECT COUNT(*) FROM expense_groups) g,
        (SELECT COUNT(*) FROM expenses) e, (SELECT COUNT(*) FROM settlements) s,
        (SELECT COUNT(*) FROM users WHERE created_at >= NOW() - INTERVAL 1 DAY) n24')->fetch();
    $money = $pdo->query('SELECT g.currency c, COALESCE(SUM(e.amount_cents),0) s FROM expenses e
        JOIN expense_groups g ON g.id = e.group_id GROUP BY g.currency')->fetchAll();
} catch (Throwable $ex) {
    $up = 0;
    app_log('error', 'metrics: ' . $ex->getMessage());
}

// Записи журнала по уровням (читаем не больше последних 5 МБ)
$levels = ['info' => 0, 'warning' => 0, 'error' => 0]; $failedLogins = 0;
$logFile = ROOT . '/logs/app.log';
if (is_file($logFile) && ($fh = @fopen($logFile, 'rb'))) {
    $size = (int)filesize($logFile);
    if ($size > 5_000_000) fseek($fh, -5_000_000, SEEK_END);
    while (($line = fgets($fh)) !== false) {
        if (preg_match('/^\S+ \S+ \[(info|warning|error)\]/', $line, $mm)) $levels[$mm[1]]++;
        if (strpos($line, 'failed login') !== false) $failedLogins++;
    }
    fclose($fh);
}

$metric('splitbill_up', 'gauge', 'Приложение и БД доступны (1/0).', [['', $up]]);
$metric('splitbill_db_latency_seconds', 'gauge', 'Время запроса SELECT 1 к БД.', [['', round($dbSeconds, 5)]]);
$metric('splitbill_users', 'gauge', 'Пользователей всего.', [['', (int)$r['u']]]);
$metric('splitbill_users_registered_24h', 'gauge', 'Новых пользователей за 24 часа.', [['', (int)$r['n24']]]);
$metric('splitbill_groups', 'gauge', 'Групп всего.', [['', (int)$r['g']]]);
$metric('splitbill_expenses', 'gauge', 'Расходов всего.', [['', (int)$r['e']]]);
$metric('splitbill_settlements', 'gauge', 'Проведённых платежей.', [['', (int)$r['s']]]);
$metric('splitbill_expense_amount_cents', 'gauge', 'Сумма расходов в минимальных единицах, по валютам.',
    array_map(fn($x) => ['{currency="' . $x['c'] . '"}', (int)$x['s']], $money));
$metric('splitbill_log_entries_total', 'counter', 'Записей в журнале по уровням.',
    array_map(fn($k, $v) => ['{level="' . $k . '"}', $v], array_keys($levels), $levels));
$metric('splitbill_failed_logins_total', 'counter', 'Неудачных попыток входа (по журналу).', [['', $failedLogins]]);
$metric('splitbill_php_memory_peak_bytes', 'gauge', 'Пик памяти PHP на запрос метрик.', [['', memory_get_peak_usage(true)]]);

echo implode("\n", $out), "\n";
