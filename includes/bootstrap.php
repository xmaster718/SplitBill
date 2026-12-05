<?php
declare(strict_types=1);

ini_set('display_errors', '0');
error_reporting(E_ALL);
date_default_timezone_set('Asia/Almaty');

define('ROOT', dirname(__DIR__));
$GLOBALS['config'] = require ROOT . '/config/config.php';
define('BASE', $GLOBALS['config']['base_url']);

require_once ROOT . '/includes/split.php';
require_once ROOT . '/includes/db.php';
require_once ROOT . '/includes/helpers.php';
require_once ROOT . '/includes/service.php';
require_once ROOT . '/includes/layout.php';
require_once ROOT . '/includes/stats.php';
require_once ROOT . '/includes/charts.php';

if (PHP_SAPI !== 'cli' && !defined('NO_SESSION')) {
    session_set_cookie_params(['httponly' => true, 'samesite' => 'Lax']);
    session_start();
}

set_exception_handler(function (Throwable $e) {
    app_log('error', get_class($e) . ': ' . $e->getMessage() . ' @ ' . basename($e->getFile()) . ':' . $e->getLine());
    http_response_code(500);
    if (defined('NO_SESSION')) {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'Внутренняя ошибка сервера'], JSON_UNESCAPED_UNICODE);
    } else {
        echo '<h1>500</h1><p>Внутренняя ошибка сервера. Подробности в logs/app.log</p>';
    }
});
