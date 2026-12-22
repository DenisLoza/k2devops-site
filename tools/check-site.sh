#!/usr/bin/env bash
# check-site.sh — проверка сайта K2Ops после деплоя (smoke-тесты).
#
# Проверяет:
#   1. ответы HTTP (главная, REST API);
#   2. что страницы рендерит наша тема (класс k2-main), а не дефолтная;
#   3. что подключён наш CSS с версией;
#   4. что в HTML нет PHP-ошибок (Warning/Fatal/Notice) — типичный след полудеплоя;
#   5. по желанию — одну запись по URL и лог nginx.
#
# Использование:
#   tools/check-site.sh                            # http://172.30.241.42
#   tools/check-site.sh --url https://denisloza.com
#   tools/check-site.sh --url … --post /test-permalink/
#   tools/check-site.sh --url … --log /var/log/nginx/error.log
#
# Коды возврата: 0 — всё в порядке, 1 — есть проблемы.

set -uo pipefail

URL="http://172.30.241.42"
POST=""
LOG=""

while [ $# -gt 0 ]; do
  case "$1" in
    --url)  URL="${2%/}"; shift 2 ;;
    --post) POST="$2"; shift 2 ;;
    --log)  LOG="$2"; shift 2 ;;
    -h|--help) sed -n '2,20p' "${BASH_SOURCE[0]}"; exit 0 ;;
    *) echo "Неизвестный аргумент: $1" >&2; exit 1 ;;
  esac
done

pass=0; fail=0
ok()  { printf '  \033[32m✓\033[0m %s\n' "$*"; pass=$((pass+1)); }
bad() { printf '  \033[31m✗\033[0m %s\n' "$*"; fail=$((fail+1)); }
hdr() { printf '\n\033[1m%s\033[0m\n' "$*"; }

code() { curl -s -o /dev/null -w '%{http_code}' --max-time 15 "$1"; }

hdr "1. Коды ответов"
c=$(code "$URL/");                          [ "$c" = "200" ] && ok "главная: 200" || bad "главная: $c (ожидался 200)"
c=$(code "$URL/wp-json/");                  [ "$c" = "200" ] && ok "REST API: 200" || bad "REST: $c (nginx/постоянные ссылки?)"
for slug in atlas journal mission; do
  c=$(code "$URL/$slug/");                  [ "$c" = "200" ] && ok "/$slug/: 200" || bad "/$slug/: $c (страница раздела не создана?)"
done
if [ -n "$POST" ]; then
  c=$(code "$URL$POST");                    [ "$c" = "200" ] && ok "запись $POST: 200" || bad "запись $POST: $c"
fi

hdr "2. Наша тема на страницах"
home=$(curl -s --max-time 15 "$URL/")
grep -q 'k2-guide-hero' <<< "$home" && ok "главная отрисована темой k2ops (k2-guide-hero)" || bad "на главной нет k2-guide-hero — тема не активна или шаблон не сработал"
grep -q 'k2-header' <<< "$home" && ok "шапка k2ops на месте" || bad "на главной нет k2-header"
if grep -qo 'k2-site.css?ver=[0-9]*' <<< "$home"; then
  ok "CSS подключён: $(grep -o 'k2-site.css?ver=[0-9]*' <<< "$home" | head -1)"
else
  bad "CSS k2-site.css не найден в HTML"
fi
if grep -qo 'k2.js?ver=[0-9]*' <<< "$home"; then
  ok "JS подключён: $(grep -o 'k2.js?ver=[0-9]*' <<< "$home" | head -1)"
else
  bad "JS k2.js не найден в HTML"
fi
# страница Атласа: список материалов из базы (а не пустой шаблон)
atlas=$(curl -s --max-time 15 "$URL/atlas/")
grep -q 'k2-atlas-link' <<< "$atlas" && ok "Атлас: материалы выводятся" || bad "Атлас: нет ни одной ссылки k2-atlas-link (контент не импортирован?)"

hdr "3. Следы PHP-ошибок в HTML"
if grep -Eq 'Warning:|Fatal error|Parse error|Notice:' <<< "$home"; then
  bad "в HTML есть PHP-ошибки — деплой неполный или конфликт плагинов"
  grep -Eo '(Warning|Fatal error|Parse error|Notice):[^<]{0,120}' <<< "$home" | head -3
else
  ok "PHP-ошибок в разметке нет"
fi

if [ -n "$LOG" ]; then
  hdr "4. Лог сервера"
  if [ -r "$LOG" ]; then
    n=$(tail -200 "$LOG" | grep -c 'PHP Fatal error' || true)
    [ "$n" -eq 0 ] && ok "фатальных ошибок в последних 200 строках нет" || bad "найдено $n 'PHP Fatal error' в логе"
  else
    bad "лог недоступен для чтения: $LOG (нужен sudo или другой путь)"
  fi
fi

printf '\n\033[1mИтог:\033[0m успешно %d, проблем %d\n' "$pass" "$fail"
[ "$fail" -eq 0 ] || exit 1
