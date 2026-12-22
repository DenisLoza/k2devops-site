#!/usr/bin/env bash
# k2-nginx-perf.sh — включает в nginx сжатие статики (gzip) и HTTP/2 для сайта K2Ops.
#
# Запуск на VPS (от root):
#   sudo bash k2-nginx-perf.sh [домен]        # домен по умолчанию: denisloza.com
#
# Что делает (идемпотентно — повторный запуск ничего не портит):
#   1. бэкап /etc/nginx → ~/k2-backups/nginx-<дата>/
#   2. drop-in /etc/nginx/conf.d/k2-perf.conf: только ТЕ gzip-директивы, которых нет
#      в действующей конфигурации (nginx -T). Иначе `gzip on;` в nginx.conf и в drop-in
#      даёт «"gzip" directive is duplicate» → nginx -t падает (так и было на VPS 20.12).
#      Если действующий gzip_types есть, но без text/css — дописываем типы в него.
#   3. в конфиге сайта (файл с server_name <домен>): http2 в строки listen ...443... ssl;
#      строка может кончаться комментарием (`listen 443 ssl; # managed by Certbot`).
#   4. nginx -t → ошибка: восстанавливает бэкап /etc/nginx и выходит с кодом 1; успех: reload
#
# Проверка после:
#   curl -sI -H 'Accept-Encoding: gzip' https://denisloza.com/wp-content/themes/k2ops/assets/k2-site.css | grep -i content-encoding
#   curl -sI https://denisloza.com/ | head -1     # должно быть HTTP/2 200
#
# Переменные для тестов без nginx: NGX_DIR=/tmp/... K2_NGX_NO_APPLY=1 bash k2-nginx-perf.sh
set -uo pipefail

DOMAIN="${1:-denisloza.com}"
NGX_DIR="${NGX_DIR:-/etc/nginx}"
NO_APPLY="${K2_NGX_NO_APPLY:-0}"
BACKUP_BASE="${K2_BACKUP_BASE:-$HOME/k2-backups}"
TS="$(date +%Y-%m-%d-%H%M)"
BACKUP="$BACKUP_BASE/nginx-$TS"
DROPIN="$NGX_DIR/conf.d/k2-perf.conf"
CHANGED=0
FAIL=0

step() { printf '\n== %s\n' "$*"; }
ok()   { printf '  ✓ %s\n' "$*"; }
bad()  { printf '  ✗ %s\n' "$*" >&2; }

[ -d "$NGX_DIR" ] || { bad "нет каталога $NGX_DIR — nginx не установлен?"; exit 1; }
command -v nginx >/dev/null || { bad "nginx не найден в PATH"; exit 1; }

# ---------------------------------------------------------------- 1. бэкап
step "1/4 Бэкап конфигурации nginx → $BACKUP"
mkdir -p "$BACKUP"
for d in nginx.conf conf.d sites-enabled sites-available; do
  [ -e "$NGX_DIR/$d" ] && cp -a "$NGX_DIR/$d" "$BACKUP/" 2>/dev/null
done
ok "бэкап готов"

restore() {
  for d in nginx.conf conf.d sites-enabled sites-available; do
    [ -e "$BACKUP/$d" ] || continue
    rm -rf "${NGX_DIR:?}/$d" && cp -a "$BACKUP/$d" "$NGX_DIR/"
  done
  ok "конфигурация восстановлена из бэкапа"
}

# ---------------------------------------------------------------- 2. gzip drop-in
step "2/4 gzip для CSS/JS/JSON/SVG/XML (drop-in $DROPIN)"
# свой drop-in из разбора исключаем: иначе на 2-м запуске скрипт примет его за конфиг nginx.conf
# и решит, что в drop-in есть дубль gzip on;
DUMP="$(nginx -T 2>/dev/null | awk '
  /^# configuration file .*:$/ { skip = ($0 ~ /k2-perf\.conf:$/); if (!skip) print; next }
  { if (!skip) print }
' || true)"
# активная (не закомментированная) директива в действующей конфигурации?
active() { printf '%s\n' "$DUMP" | grep -qE "^[[:space:]]*$1([[:space:]]|;|\$)"; }

TYPES="text/css text/javascript application/javascript application/x-javascript application/json image/svg+xml text/xml application/xml application/rss+xml font/ttf font/otf"

# действующий gzip_types (если есть) и файл, где он живёт (по заголовкам "nginx -T")
GT_FILE="$(printf '%s\n' "$DUMP" | awk '
  /^# configuration file .*:$/ { f=$0; sub(/^# configuration file /,"",f); sub(/:$/,"",f); cur=f; next }
  /^[[:space:]]*gzip_types[[:space:]]/ { print cur; exit }
')"

GZIP_CONF="# K2Ops: сжатие статики (k2-nginx-perf.sh). Только директивы, которых нет в nginx.conf —
# иначе nginx ругается на дубль («directive is duplicate»)."
NEED=0
add_line() { GZIP_CONF="$GZIP_CONF
$1"; NEED=1; }

if [ -n "$GT_FILE" ]; then
  if grep -qE '^[[:space:]]*gzip_types[[:space:]].*text/css' "$GT_FILE"; then
    ok "gzip_types в $GT_FILE уже включает text/css — не трогаем"
  else
    sed -i -E "s|^([[:space:]]*gzip_types[[:space:]]+)([^;]*);|\1\2 ${TYPES};|" "$GT_FILE"
    ok "gzip_types в $GT_FILE дополнен типами K2Ops"
    CHANGED=1
  fi
else
  active 'gzip' || add_line "gzip on;"
  add_line "gzip_types ${TYPES};"
fi
active 'gzip_vary'       || add_line "gzip_vary on;"
active 'gzip_comp_level' || add_line "gzip_comp_level 6;"
active 'gzip_min_length' || add_line "gzip_min_length 256;"
active 'gzip_proxied'    || add_line "gzip_proxied any;"

mkdir -p "$NGX_DIR/conf.d"
if [ "$NEED" -eq 1 ]; then
  if [ -f "$DROPIN" ] && [ "$(cat "$DROPIN")" = "$GZIP_CONF" ]; then
    ok "уже настроено — без изменений"
  else
    printf '%s\n' "$GZIP_CONF" > "$DROPIN"
    ok "записан $DROPIN ($(printf '%s\n' "$GZIP_CONF" | grep -cE '^gzip') директив: $(printf '%s\n' "$GZIP_CONF" | grep -E '^gzip' | cut -d' ' -f1 | tr '\n' ' '))"
    CHANGED=1
  fi
elif [ -f "$DROPIN" ]; then
  # всё уже настроено в nginx.conf — убираем свой drop-in, если он дублирует gzip
  if grep -qE '^gzip on;' "$DROPIN" && active 'gzip'; then
    rm -f "$DROPIN"; ok "убран устаревший $DROPIN (дублировал gzip on;)"; CHANGED=1
  else
    ok "уже настроено — без изменений"
  fi
else
  ok "gzip уже настроен в nginx.conf — без изменений"
fi

# ---------------------------------------------------------------- 3. HTTP/2
step "3/4 HTTP/2 в конфиге сайта ($DOMAIN)"
SITE_FILES="$(grep -rlE "server_name[[:space:]][^;]*\b${DOMAIN//./\\.}\b" "$NGX_DIR/sites-enabled" "$NGX_DIR/sites-available" "$NGX_DIR/conf.d" "$NGX_DIR/nginx.conf" 2>/dev/null | grep -vE '/k2-perf\.conf$|\.k2-perf\.bak-' || true)"
if [ -z "$SITE_FILES" ]; then
  bad "не нашёл конфиг с server_name $DOMAIN в $NGX_DIR/{sites-enabled,sites-available,conf.d,nginx.conf}"
  FAIL=1
else
  NGX_VER="$(nginx -v 2>&1 | grep -oE '[0-9]+\.[0-9]+\.[0-9]+' | head -1)"
  echo "  nginx $NGX_VER, файлы: $(echo $SITE_FILES | tr '\n' ' ')"
  for f in $SITE_FILES; do
    if grep -qE 'http2' "$f"; then
      ok "$f: http2 уже есть — без изменений"
      continue
    fi
    cp -a "$f" "$f.k2-perf.bak-$TS"
    if [ "${NGX_VER%%.*}" -ge 2 ] || { [ "${NGX_VER%%.*}" = 1 ] && [ "$(echo "$NGX_VER" | cut -d. -f2)" -ge 25 ]; }; then
      # nginx ≥ 1.25: отдельная директива http2 on; в каждой секции server
      awk '
        /^[[:space:]]*server[[:space:]]*\{/ { in_srv=1; seen=0 }
        { print }
        in_srv && /^[[:space:]]*listen[[:space:]][^;]*443[^;]*ssl/ && !seen { print "    http2 on;"; seen=1 }
        in_srv && /^[[:space:]]*}/ { in_srv=0 }
      ' "$f" > "$f.k2-new" && mv "$f.k2-new" "$f"
    else
      # nginx < 1.25: параметр http2 в строке listen ... 443 ... ssl
      # (конец строки может быть комментарием: `listen 443 ssl; # managed by Certbot`)
      sed -i -E '/^[[:space:]]*listen[[:space:]]/{
        /(^|[^0-9])443([^0-9]|$)/{
          /[[:space:]]ssl/{
            /http2/! s/^([[:space:]]*listen[[:space:]][^;]*);/\1 http2;/
          }
        }
      }' "$f"
    fi
    if grep -qE 'http2' "$f"; then
      ok "$f: http2 добавлен (копия рядом: $(basename "$f").k2-perf.bak-$TS)"
      CHANGED=1
    else
      bad "$f: строку listen 443 ssl не нашёл — пропускаю (проверь вручную)"
      FAIL=1
    fi
  done
fi

# ---------------------------------------------------------------- 4. проверка и reload
step "4/4 Проверка конфигурации и reload"
if [ "$NO_APPLY" = "1" ]; then
  echo "  (тестовый режим: nginx -t и reload пропущены)"
elif [ "$CHANGED" -eq 0 ] && [ "$FAIL" -eq 0 ]; then
  ok "менять нечего — reload не нужен"
else
  if nginx -t 2>&1; then
    ok "nginx -t: конфигурация в порядке"
    if systemctl reload nginx 2>/dev/null || nginx -s reload; then
      ok "nginx перечитал конфигурацию"
    else
      bad "reload не удался"
      exit 1
    fi
  else
    bad "nginx -t нашёл ошибку — откатываю конфигурацию"
    restore
    nginx -t >/dev/null 2>&1 && ok "после отката конфигурация снова валидна"
    exit 1
  fi
fi

step "Готово"
echo "Проверка снаружи (с любой машины):"
echo "  curl -sI -H 'Accept-Encoding: gzip' https://$DOMAIN/wp-content/themes/k2ops/assets/k2-site.css | grep -i content-encoding   # ждём gzip"
echo "  curl -sI https://$DOMAIN/ | head -1                                                                    # ждём HTTP/2 200"
[ "$FAIL" -eq 0 ] || exit 1
