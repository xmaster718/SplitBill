# Архитектура SplitBill

```mermaid
flowchart LR
    Person[Пользователь или администратор] --> Browser[Адаптивный веб-интерфейс]
    Browser -->|REST, JSON| Apache[Apache и PHP 8]
    Apache -->|PDO, prepared statements| MySQL[(MySQL 8)]
    Apache -->|/api/metrics.php| Prometheus[Prometheus]
    Prometheus --> Grafana[Grafana: дашборд и графики]
    GitHub[GitHub push или pull request] --> Actions[GitHub Actions: CI]
    Actions --> Checks[PHP, JS, unit, integration]
    Checks --> Build[Сборка Docker image]
    Build -->|push в main и настроенный secret| Render[Render deploy hook]
```

## Компоненты

- Frontend отдаётся из Apache и обращается к PHP REST API с токеном аутентификации.
- PHP выполняет валидацию запросов, проверяет права пользователя и работает с MySQL через PDO.
- `public/api/health.php` проверяет соединение с БД. `public/api/metrics.php` отдаёт метрики в формате Prometheus.
- Prometheus забирает метрики каждые 15 секунд. Grafana получает Prometheus как datasource и загружает дашборд из репозитория.
- GitHub Actions проверяет код, тестирует API, собирает контейнер; настроенный Render hook запускает деплой после успешных проверок.

## Поток расхода

Участник создаёт группу и добавляет участников. При внесении расхода API сохраняет плательщика, сумму и доли участников. Endpoint балансов рассчитывает взаимные обязательства группы и предлагает переводы для погашения долга.
