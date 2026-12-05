#!/usr/bin/env bash
# Сквозной тест API: bash tests/api_smoke.sh http://localhost/splitbill
B="${1:-http://localhost/splitbill}/api"
fail=0
ok(){ echo "  ok   $1"; }
bad(){ echo "  FAIL $1 -> $2"; fail=1; }
expect(){ [[ "$3" == *"$2"* ]] && ok "$1" || bad "$1" "$3"; }
j(){ curl -s -X "$1" "$B/$2" -H 'Content-Type: application/json' ${TOKEN:+-H "Authorization: Bearer $TOKEN"} ${3:+-d "$3"}; }

EMAIL="smoke$RANDOM@test.local"
r=$(j POST auth/register "{\"name\":\"Smoke\",\"email\":\"$EMAIL\",\"password\":\"password123\"}"); expect "регистрация" '"token"' "$r"
TOKEN=$(echo "$r" | sed -E 's/.*"token":"([a-f0-9]+)".*/\1/')
r=$(j GET me); expect "GET /me" "$EMAIL" "$r"
r=$(j POST groups '{"name":"Тест","currency":"KZT"}'); expect "создание группы" '"id"' "$r"
GID=$(echo "$r" | sed -E 's/.*"id":([0-9]+).*/\1/')
r=$(j GET "users/search?q=%D0%90%D0%B9%D0%B4%D0%B0%D1%80"); expect "поиск пользователя" 'Айдар' "$r" ; [[ "$r" == *'a***@splitbill.local'* ]] && ok "email замаскирован" || bad "маска email" "$r"
r=$(j POST friends '{"user_id":2}'); expect "заявка в друзья" '"sent"' "$r"
r=$(j POST friends '{"user_id":2}'); expect "повторная заявка -> ошибка" 'error' "$r"
r=$(j POST groups/$GID/members '{"user_id":2}'); expect "не друг -> нельзя добавить" 'друзья' "$r"
r=$(j POST groups/$GID/members '{"email":"aidar@splitbill.local"}'); expect "добавление участника" 'true' "$r"
UID_ME=$(j GET me | sed -E 's/.*"id":([0-9]+).*/\1/')
r=$(j POST groups/$GID/expenses "{\"title\":\"Ужин\",\"amount\":\"10000.01\",\"participants\":[$UID_ME,2]}"); expect "создание расхода" '"id"' "$r"
r=$(j GET groups/$GID/balances); expect "баланс: долг 5000.00" '"amount":"5000.00"' "$r"
r=$(j POST groups/$GID/expenses '{"title":"x","amount":"abc","participants":[1]}'); expect "валидация суммы" 'error' "$r"
r=$(curl -s "$B/groups"); expect "без токена -> 401" 'Bearer' "$r"
r=$(j GET admin/stats); expect "не-админ -> 403" 'администратора' "$r"
r=$(j GET "stats?period=all"); expect "статистика" '"totals"' "$r"
exit $fail
