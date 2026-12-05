// Нагрузочный тест SplitBill (k6).
//
//   Локально (без Docker, если установлен k6):
//     k6 run -e BASE_URL=http://localhost/splitbill tests/load/k6.js
//   В Docker, с графиками в Grafana (http://localhost:3000):
//     docker compose --profile load run --rm k6
//
// Профили: PROFILE=smoke (1 пользователь, 10 с) | load (по умолчанию, до 50) | stress (до 200)
// Тестовый пользователь: TEST_EMAIL / TEST_PASSWORD (по умолчанию демо-аккаунт из database.sql)
import http from 'k6/http';
import { check, group, sleep } from 'k6';

const BASE = (__ENV.BASE_URL || 'http://localhost/splitbill').replace(/\/$/, '');
const API = BASE + '/api';
const EMAIL = __ENV.TEST_EMAIL || 'aidar@splitbill.local';
const PASSWORD = __ENV.TEST_PASSWORD || 'Demo1234';
const GROUP_ID = __ENV.GROUP_ID || '1';
const PROFILE = __ENV.PROFILE || 'load';

const profiles = {
  smoke: [{ duration: '10s', target: 1 }],
  load: [
    { duration: '30s', target: 20 },
    { duration: '1m', target: 20 },
    { duration: '30s', target: 50 },
    { duration: '1m', target: 50 },
    { duration: '20s', target: 0 },
  ],
  stress: [
    { duration: '30s', target: 50 },
    { duration: '1m', target: 100 },
    { duration: '1m', target: 200 },
    { duration: '30s', target: 0 },
  ],
};

export const options = {
  stages: profiles[PROFILE] || profiles.load,
  thresholds: {
    http_req_failed: ['rate<0.01'],      // меньше 1% ошибок
    http_req_duration: ['p(95)<800'],    // 95% запросов быстрее 800 мс
    checks: ['rate>0.99'],
    'http_req_duration{name:GET /api/groups}': ['p(95)<800'],
    'http_req_duration{name:GET /api/stats}': ['p(95)<1500'],
  },
};

// Логинимся один раз: каждый вход выдаёт новый токен и аннулирует предыдущий.
export function setup() {
  const res = http.post(`${API}/auth/login`, JSON.stringify({ email: EMAIL, password: PASSWORD }),
    { headers: { 'Content-Type': 'application/json' }, tags: { name: 'POST /api/auth/login' } });
  const ok = check(res, { 'вход выполнен': (r) => r.status === 200 });
  if (!ok) throw new Error(`Не удалось войти как ${EMAIL} (статус ${res.status}). Задайте TEST_EMAIL и TEST_PASSWORD.`);
  return { token: res.json('token') };
}

export default function (data) {
  const auth = { headers: { Authorization: `Bearer ${data.token}` } };
  const get = (path, name) => http.get(`${API}${path}`, { ...auth, tags: { name: `GET /api/${name}` } });

  group('публичные страницы', () => {
    check(http.get(`${BASE}/`, { tags: { name: 'GET /' } }), { 'главная 200': (r) => r.status === 200 });
    check(http.get(`${BASE}/login.php`, { tags: { name: 'GET /login.php' } }), { 'вход 200': (r) => r.status === 200 });
    check(http.get(`${BASE}/health.php`, { tags: { name: 'GET /health.php' } }), { 'health 200': (r) => r.status === 200 });
  });

  group('API (с токеном)', () => {
    check(get('/groups', 'groups'), { 'группы 200': (r) => r.status === 200 });
    check(get(`/groups/${GROUP_ID}`, 'groups/{id}'), { 'группа 200': (r) => r.status === 200 });
    check(get(`/groups/${GROUP_ID}/expenses`, 'groups/{id}/expenses'), { 'расходы 200': (r) => r.status === 200 });
    check(get(`/groups/${GROUP_ID}/balances`, 'groups/{id}/balances'), { 'балансы 200': (r) => r.status === 200 });
    check(get('/stats?period=90', 'stats'), { 'статистика 200': (r) => r.status === 200 });
  });

  sleep(1);
}
