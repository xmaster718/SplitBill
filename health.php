<?php
// Проверка живости для мониторинга / Docker healthcheck: GET /health.php
require __DIR__ . '/includes/bootstrap.php';
header('Content-Type: application/json; charset=utf-8');
$t = microtime(true);
try {
    db()->query('SELECT 1');
    echo json_encode(['status' => 'ok', 'db' => 'up', 'db_ms' => round((microtime(true) - $t) * 1000, 1), 'php' => PHP_VERSION, 'time' => date('c')]);
} catch (Throwable $e) {
    http_response_code(503);
    app_log('error', 'healthcheck failed: ' . $e->getMessage());
    echo json_encode(['status' => 'error', 'db' => 'down']);
}
