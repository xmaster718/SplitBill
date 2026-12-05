<?php
// Настройки по умолчанию рассчитаны на XAMPP (root без пароля).
// В Docker значения берутся из переменных окружения.
$env = static fn(string $k, string $d): string => getenv($k) !== false ? (string)getenv($k) : $d;

return [
    'db' => [
        'host' => $env('DB_HOST', '127.0.0.1'),
        'port' => $env('DB_PORT', '3306'),
        'name' => $env('DB_NAME', 'splitbill'),
        'user' => $env('DB_USER', 'root'),
        'pass' => $env('DB_PASS', ''),
    ],
    // Папка проекта в htdocs: http://localhost/splitbill
    'base_url' => rtrim($env('BASE_URL', '/splitbill'), '/'),
    'default_currency' => 'KZT',
    // Токен для /metrics.php (Prometheus шлёт его как Bearer). Пусто = только прямые запросы без прокси/Cloudflare.
    'metrics_token' => $env('METRICS_TOKEN', ''),
];
