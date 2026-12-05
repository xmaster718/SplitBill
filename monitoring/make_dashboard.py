#!/usr/bin/env python3
"""Генерирует monitoring/grafana/dashboards/splitbill.json (чтобы не править JSON руками).
Запуск: python3 monitoring/make_dashboard.py"""
import json, pathlib

DS = {"type": "prometheus", "uid": "prometheus"}
panels, pid = [], 0

def nid():
    global pid
    pid += 1
    return pid

def target(expr, legend="", ref="A"):
    return {"datasource": DS, "expr": expr, "legendFormat": legend, "refId": ref}

def row(title, y):
    panels.append({"id": nid(), "type": "row", "title": title, "collapsed": False,
                   "gridPos": {"x": 0, "y": y, "w": 24, "h": 1}, "panels": []})

def stat(title, expr, x, y, w=4, unit="short", color="#8f7df0", mappings=None, thresholds=None, desc=""):
    d = {"unit": unit, "color": {"mode": "fixed", "fixedColor": color}, "mappings": mappings or []}
    if thresholds:
        d["color"] = {"mode": "thresholds"}
        d["thresholds"] = {"mode": "absolute", "steps": thresholds}
    panels.append({"id": nid(), "type": "stat", "title": title, "description": desc, "datasource": DS,
                   "gridPos": {"x": x, "y": y, "w": w, "h": 4},
                   "targets": [target(expr)],
                   "fieldConfig": {"defaults": d, "overrides": []},
                   "options": {"colorMode": "background", "graphMode": "area", "textMode": "value",
                               "reduceOptions": {"calcs": ["lastNotNull"], "fields": "", "values": False}}})

def ts(title, targets, x, y, w=12, h=8, unit="short", desc="", fill=18, stack=False, minv=None):
    custom = {"lineWidth": 2, "fillOpacity": fill, "showPoints": "never", "lineInterpolation": "smooth",
              "stacking": {"mode": "normal" if stack else "none", "group": "A"}}
    d = {"unit": unit, "custom": custom}
    if minv is not None:
        d["min"] = minv
    panels.append({"id": nid(), "type": "timeseries", "title": title, "description": desc, "datasource": DS,
                   "gridPos": {"x": x, "y": y, "w": w, "h": h},
                   "targets": [target(e, l, chr(65 + i)) for i, (e, l) in enumerate(targets)],
                   "fieldConfig": {"defaults": d, "overrides": []},
                   "options": {"legend": {"displayMode": "list", "placement": "bottom"},
                               "tooltip": {"mode": "multi", "sort": "desc"}}})

GREEN, RED, AMBER = "#7fd1ae", "#e8826a", "#ffd36b"

# ---------- Состояние приложения ----------
row("Состояние приложения", 0)
stat("Статус", "splitbill_up", 0, 1, 4,
     mappings=[{"type": "value", "options": {"0": {"text": "Недоступен", "color": RED},
                                              "1": {"text": "Работает", "color": GREEN}}}],
     thresholds=[{"color": RED, "value": None}, {"color": GREEN, "value": 1}])
stat("Пользователи", "splitbill_users", 4, 1, 4, color="#8f7df0")
stat("Группы", "splitbill_groups", 8, 1, 4, color="#7fd1ae")
stat("Расходы", "splitbill_expenses", 12, 1, 4, color="#f2a58a")
stat("Платежи", "splitbill_settlements", 16, 1, 4, color="#8cc6f2")
stat("Ошибок за час", 'sum(increase(splitbill_log_entries_total{level="error"}[1h]))', 20, 1, 4,
     thresholds=[{"color": GREEN, "value": None}, {"color": AMBER, "value": 1}, {"color": RED, "value": 10}],
     desc="Записи уровня error в logs/app.log.")

ts("Время ответа базы данных", [("splitbill_db_latency_seconds * 1000", "SELECT 1, мс")], 0, 5, 12, unit="ms",
   desc="Как быстро MySQL отвечает на простой запрос.", minv=0)
ts("Рост данных", [("splitbill_users", "пользователи"), ("splitbill_groups", "группы"),
                   ("splitbill_expenses", "расходы"), ("splitbill_settlements", "платежи")], 12, 5, 12, fill=8, minv=0)
ts("Журнал: ошибки, предупреждения, неудачные входы",
   [('sum(increase(splitbill_log_entries_total{level="error"}[5m]))', "ошибки"),
    ('sum(increase(splitbill_log_entries_total{level="warning"}[5m]))', "предупреждения"),
    ("increase(splitbill_failed_logins_total[5m])", "неудачные входы")], 0, 13, 12,
   desc="События за скользящие 5 минут. Всплеск неудачных входов = возможный перебор пароля.", minv=0)
ts("Сумма расходов по валютам", [("sum by (currency) (splitbill_expense_amount_cents) / 100", "{{currency}}")],
   12, 13, 12, desc="Все расходы во всех группах.", minv=0)

# ---------- Нагрузочный тест k6 ----------
row("Нагрузочный тест (k6)", 21)
stat("Запросов в секунду", "sum(rate(k6_http_reqs_total[30s]))", 0, 22, 6, unit="reqps", color="#8f7df0")
stat("Виртуальных пользователей", "max(k6_vus)", 6, 22, 6, color="#7fd1ae")
stat("p95 задержка", "max(k6_http_req_duration_p95)", 12, 22, 6, unit="ms",
     thresholds=[{"color": GREEN, "value": None}, {"color": AMBER, "value": 500}, {"color": RED, "value": 800}],
     desc="Порог из теста: 800 мс.")
stat("Доля ошибок", "max(k6_http_req_failed_rate)", 18, 22, 6, unit="percentunit",
     thresholds=[{"color": GREEN, "value": None}, {"color": AMBER, "value": 0.005}, {"color": RED, "value": 0.01}],
     desc="Порог из теста: 1%.")

ts("Нагрузка: запросы/с и пользователи", [("sum(rate(k6_http_reqs_total[30s]))", "запросов/с"),
                                          ("max(k6_vus)", "виртуальных пользователей")], 0, 26, 12, minv=0)
ts("Время ответа (все запросы)", [("max(k6_http_req_duration_avg)", "среднее"),
                                  ("max(k6_http_req_duration_p95)", "p95"),
                                  ("max(k6_http_req_duration_p99)", "p99")], 12, 26, 12, unit="ms", minv=0)
ts("p95 по эндпоинтам", [("max by (name) (k6_http_req_duration_p95)", "{{name}}")], 0, 34, 12, unit="ms", fill=5, minv=0)
ts("Ошибки и проваленные проверки", [("max(k6_http_req_failed_rate)", "доля ошибок запросов"),
                                      ("1 - max(k6_checks_rate)", "доля проваленных проверок")],
   12, 34, 12, unit="percentunit", minv=0)

dash = {
    "uid": "splitbill-main", "title": "SplitBill — мониторинг и нагрузка", "tags": ["splitbill"],
    "timezone": "browser", "schemaVersion": 39, "version": 1, "refresh": "5s",
    "time": {"from": "now-30m", "to": "now"}, "editable": True, "panels": panels,
    "templating": {"list": []}, "annotations": {"list": []},
}
out = pathlib.Path(__file__).parent / "grafana" / "dashboards" / "splitbill.json"
out.write_text(json.dumps(dash, ensure_ascii=False, indent=2), encoding="utf-8")
print("written", out, len(panels), "panels")
