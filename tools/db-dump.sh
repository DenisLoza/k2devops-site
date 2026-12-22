#!/usr/bin/env bash
# db-dump.sh — снимок базы WordPress в файл (страховка перед экспериментами).
#
# Что делает:
#   1. читает реквизиты БД из wp-config.php (пароль не попадает в командную строку);
#   2. делает консистентный дамп (--single-transaction) и сжимает gzip;
#   3. проверяет, что архив читается и содержит таблицы;
#   4. удаляет старые снимки, оставляя KEEP последних.
#
# Использование:
#   tools/db-dump.sh                    # локальный сайт /var/www/html
#   tools/db-dump.sh --root /var/www/other
#   tools/db-dump.sh --dest ~/backups   # другой каталог хранения
#   tools/db-dump.sh --keep 20          # сколько снимков хранить
#
# Каталог по умолчанию: /mnt/d/hermes/workspace/backups/db
# Коды возврата: 0 — снимок сделан и проверен, 1 — ошибка.

set -uo pipefail

WP_ROOT="/var/www/html"
DEST="/mnt/d/hermes/workspace/backups/db"
KEEP=10

while [ $# -gt 0 ]; do
  case "$1" in
    --root) WP_ROOT="$2"; shift 2 ;;
    --dest) DEST="$2"; shift 2 ;;
    --keep) KEEP="$2"; shift 2 ;;
    -h|--help) sed -n '2,20p' "${BASH_SOURCE[0]}"; exit 0 ;;
    *) echo "Неизвестный аргумент: $1" >&2; exit 1 ;;
  esac
done

bad() { printf '\033[31m✗\033[0m %s\n' "$*" >&2; }
ok()  { printf '\033[32m✓\033[0m %s\n' "$*"; }

CFG="$WP_ROOT/wp-config.php"
[ -r "$CFG" ] || { bad "не читается $CFG"; exit 1; }
command -v mysqldump >/dev/null || { bad "нет mysqldump (apt install mariadb-client)"; exit 1; }

# --- реквизиты из wp-config.php; пароль уходит в окружение, а не в ps ---------
eval "$(python3 - "$CFG" <<'PY'
import re, sys, shlex
cfg = open(sys.argv[1], encoding='utf-8', errors='replace').read()
def g(key):
    m = re.search(r"define\(\s*'%s'\s*,\s*'([^']*)'" % key, cfg)
    return m.group(1) if m else ''
for k in ('DB_NAME', 'DB_USER', 'DB_PASSWORD', 'DB_HOST'):
    print(f"{k}={shlex.quote(g(k))}")
PY
)"

[ -n "${DB_NAME:-}" ] || { bad "в wp-config.php не найдено DB_NAME"; exit 1; }
DB_HOST="${DB_HOST:-localhost}"
HOSTARG="-h $DB_HOST"
[ "$DB_HOST" = "localhost" ] && HOSTARG="--protocol=socket"

mkdir -p "$DEST" || { bad "не создать каталог $DEST"; exit 1; }
STAMP="$(date +%Y-%m-%d-%H%M)"
FILE="$DEST/db-${DB_NAME}-${STAMP}.sql.gz"

echo "База:    $DB_NAME"
echo "Сервер:  $DB_HOST"
echo "Файл:    $FILE"

# --- дамп -------------------------------------------------------------------
START=$(date +%s)
if ! MYSQL_PWD="$DB_PASSWORD" mysqldump -u "$DB_USER" $HOSTARG \
      --single-transaction --quick --skip-lock-tables --no-tablespaces \
      --default-character-set=utf8mb4 "$DB_NAME" 2>/tmp/k2-dump-err | gzip -9 > "$FILE"; then
  bad "mysqldump завершился с ошибкой:"; sed 's/^/    /' /tmp/k2-dump-err | head -5
  rm -f "$FILE"; exit 1
fi

# --- проверка результата ----------------------------------------------------
SIZE=$(stat -c%s "$FILE" 2>/dev/null || echo 0)
if [ "$SIZE" -lt 1024 ]; then
  bad "файл подозрительно маленький ($SIZE байт)"; rm -f "$FILE"; exit 1
fi
gzip -t "$FILE" 2>/dev/null || { bad "архив повреждён (gzip -t)"; exit 1; }

TABLES=$(gunzip -c "$FILE" | grep -c '^CREATE TABLE' || true)
DUR=$(( $(date +%s) - START ))

ok "снимок готов: $(basename "$FILE")"
echo "    размер: $(( SIZE / 1024 )) КБ · таблиц: $TABLES · время: ${DUR}с"

# --- ротация -----------------------------------------------------------------
COUNT=$(find "$DEST" -maxdepth 1 -name "db-${DB_NAME}-*.sql.gz" | wc -l)
if [ "$COUNT" -gt "$KEEP" ]; then
  find "$DEST" -maxdepth 1 -name "db-${DB_NAME}-*.sql.gz" -printf '%T@ %p\n' \
    | sort -n | head -n $(( COUNT - KEEP )) | cut -d' ' -f2- \
    | while IFS= read -r old; do rm -f "$old"; echo "    удалён старый снимок: $(basename "$old")"; done
fi

echo "    храню последние $KEEP снимков в $DEST"
