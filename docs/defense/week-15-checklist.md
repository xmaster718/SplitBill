# Критерии недели 15

| Требование из задания | Материал в репозитории |
| --- | --- |
| Презентация проекта | [`SplitBill_week15.pptx`](SplitBill_week15.pptx) |
| Показ основных функций | [`demo-script.md`](demo-script.md) и слайды о пользовательском сценарии |
| Демонстрация архитектуры | [`architecture.md`](architecture.md) и схема на слайде |
| Демонстрация CI/CD | `.github/workflows/ci.yml`; deploy запускается после CI при включённом Render hook |
| Демонстрация мониторинга | `public/api/metrics.php`, Prometheus, provisioned Grafana dashboard |

Перед защитой владелец репозитория должен настроить `RENDER_DEPLOY_ENABLED` и `RENDER_DEPLOY_HOOK` в GitHub Actions, если требуется показать фактический облачный деплой. Наличие workflow само по себе не подтверждает, что Render уже развернул приложение.
