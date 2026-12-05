# SplitBill — сервис для сплита счёта и совместных расходов

Веб-приложение для деления общих расходов: поездка, съём квартиры, ужин с друзьями. Создаёте группу, приглашаете людей, вносите траты — сервис считает, **кто кому и сколько должен**, и предлагает **минимум переводов**.

Учебный проект курса Advanced Backend & DevOps. Стек: **HTML / CSS / JavaScript** (без сборки) + **PHP 8** (PDO) + **MySQL / MariaDB**.

## Возможности

- Регистрация, вход, выход; роли `user` и `admin`; админ-панель
- Группы, вход по коду или ссылке-приглашению, участники без аккаунта («гости»)
- Расходы: деление **поровну** или **по суммам**, дата, плательщик
- Баланс каждого участника и **упрощение долгов** (минимум переводов), кнопка «Отметить оплаченным»
- Поиск, фильтр по плательщику, сортировка, пагинация
- Публичная главная с быстрым калькулятором счёта (работает без входа) и SEO-разметкой
- Адаптивный интерфейс (телефон и компьютер)

## Структура проекта

```
SplitBill/
├── public/                  ← корень сайта (его отдаёт веб-сервер)
│   ├── index.html           главная + калькулятор (индексируется Google)
│   ├── login.html, register.html, groups.html, group.html, admin.html
│   ├── css/style.css        дизайн (бежевая тема)
│   ├── js/                  логика страниц; common.js — запросы к API и защита от XSS
│   ├── api/                 backend на PHP: по одному файлу на ресурс
│   │   ├── bootstrap.php    подключение к БД, авторизация, обработка ошибок
│   │   ├── lib.php          чистая логика: деление денег, упрощение долгов
│   │   └── *.php            register, login, logout, me, groups, join, members, expenses, balances, admin, health
│   ├── robots.txt, sitemap.xml, favicon.svg, .htaccess
├── sql/schema.sql           схема базы данных (8 таблиц)
├── tests/                   unit-, интеграционные и нагрузочные тесты
├── Dockerfile, docker-compose.yml
├── monitoring/              метрики, Prometheus и панель Grafana
├── docs/defense/             материалы финальной защиты
└── .github/workflows/ci.yml проверки и условный CD на Render
```

## Запуск в XAMPP

1. Установите XAMPP (PHP 8.x), запустите в панели **Apache** и **MySQL**. Нужны расширения PHP `pdo_mysql` и `mbstring` — в XAMPP они включены.
2. Положите проект в `C:\xampp\htdocs\SplitBill` 
3. Откройте `http://localhost/phpmyadmin` → **Создать БД** `splitbill`, сравнение `utf8mb4_unicode_ci` → выберите её → **Импорт** → файл `sql/schema.sql`.
4. Если у MySQL есть пароль (в XAMPP по умолчанию его нет): скопируйте `public/api/config.local.example.php` в `config.local.php` и впишите данные.
5. Откройте **http://localhost/SplitBill/index.php/**

## Запуск проекта с мониторингом в Docker

1. Скопируйте `.env.example` в `.env` и задайте свои пароли.
2. Запустите `docker compose up --build -d`.
3. Приложение откройте по адресу `http://localhost:8080`.
4. Prometheus проверяйте на `http://localhost:9090/targets`, Grafana — на `http://localhost:3000`.
5. Войдите в Grafana значениями `GRAFANA_ADMIN_USER` и `GRAFANA_ADMIN_PASSWORD` из `.env`. Дашборд **SplitBill: состояние сервиса** создаётся автоматически.

Метрики доступны по адресу `http://localhost:8080/api/metrics.php`. Endpoint показывает доступность PHP и БД, число пользователей, групп и расходов, а также время сбора метрик. Он выдаёт только агрегированные значения. Порты Prometheus и Grafana опубликованы на `127.0.0.1` для локальной демонстрации.

Остановить контейнеры можно командой `docker compose down`. Данные MySQL, Prometheus и Grafana сохраняются в Docker volumes.

## CI/CD

GitHub Actions запускает PHP- и JavaScript-проверки, unit- и integration-тесты, а затем собирает Docker-образ при push и pull request. После успешных проверок push в `main` дополнительно запускает Render deploy hook, если в настройках репозитория заданы переменная `RENDER_DEPLOY_ENABLED=true` и секрет `RENDER_DEPLOY_HOOK`. Создайте hook в настройках Render-сервиса и храните его только в GitHub Actions secrets.

## Финальная защита

Сценарий демонстрации, схема архитектуры и материалы недели 15 находятся в [`docs/defense/`](docs/defense/). Презентация проекта: [SplitBill_week15.pptx](docs/defense/SplitBill_week15.pptx).

