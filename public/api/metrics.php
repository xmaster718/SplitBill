<?php
declare(strict_types=1);
require __DIR__ . '/bootstrap.php';

require_method('GET');
header('Content-Type: text/plain; version=0.0.4; charset=utf-8');
header('Cache-Control: no-store');

$startedAt = microtime(true);
$databaseUp = 0;
$totals = [];

try {
    $pdo = db();
    $pdo->query('SELECT 1');
    $databaseUp = 1;
    $totals = [
        'users' => (int)$pdo->query('SELECT COUNT(*) FROM users')->fetchColumn(),
        'groups' => (int)$pdo->query('SELECT COUNT(*) FROM split_groups')->fetchColumn(),
        'expenses' => (int)$pdo->query('SELECT COUNT(*) FROM expenses')->fetchColumn(),
    ];
} catch (Throwable $e) {
    // Сохраняем доступность endpoint, чтобы Prometheus мог увидеть отказ БД.
    log_event('warning', 'Не удалось собрать метрики БД', ['error' => $e->getMessage()]);
}

$duration = number_format(microtime(true) - $startedAt, 6, '.', '');
echo "# HELP splitbill_app_up PHP endpoint is responding.\n";
echo "# TYPE splitbill_app_up gauge\n";
echo "splitbill_app_up 1\n";
echo "# HELP splitbill_database_up Database connection is available.\n";
echo "# TYPE splitbill_database_up gauge\n";
echo "splitbill_database_up {$databaseUp}\n";
echo "# HELP splitbill_users_total Number of registered users.\n";
echo "# TYPE splitbill_users_total gauge\n";
echo 'splitbill_users_total ' . ($totals['users'] ?? 0) . "\n";
echo "# HELP splitbill_groups_total Number of groups.\n";
echo "# TYPE splitbill_groups_total gauge\n";
echo 'splitbill_groups_total ' . ($totals['groups'] ?? 0) . "\n";
echo "# HELP splitbill_expenses_total Number of expenses and settlements.\n";
echo "# TYPE splitbill_expenses_total gauge\n";
echo 'splitbill_expenses_total ' . ($totals['expenses'] ?? 0) . "\n";
echo "# HELP splitbill_metrics_response_seconds Time spent collecting this scrape.\n";
echo "# TYPE splitbill_metrics_response_seconds gauge\n";
echo "splitbill_metrics_response_seconds {$duration}\n";
