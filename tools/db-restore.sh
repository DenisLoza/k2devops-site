#!/usr/bin/env bash
# db-restore.sh — восстановление базы WordPress из снимка db-dump.sh.
#
# ВАЖНО: операция перезаписывает таблицы базы. Делайте снимок текущего
# состояния ПЕРЕД восстановлением (скрипт предлагает это сам).
#
# Использование:
#   tools/db-restore.sh                      # показать доступные снимки
#   tools/db-restore.sh db-wordpress-2026-12-11-1930.sql.gz
#   tools/db-restore.sh --dest ~/backups db-...sql.gz
#   tools/db-restore.sh --yes db-...sql.gz   # без интерактивного подтверждения
#
# Коды возврата: 0 — восстановлено и проверено, 1 — ошибка/отмена.

set -uo pipefail

WP_ROOT="/var/www/html"
DEST="/mnt/d/hermes/workspace/backups/db"
FILE=""
ASSUME_YES=0

while [ $# -gt 0 ]; do
  case "$1" in
    --root) WP_ROOT="$2"; shift 2 ;;
    --dest) DEST="$2"; shift 2 ;;
    --yes)  ASSUME_YES=1; shift ;;
    -h|--help) sed -n '2,18p' "${BASH_SOURCE[0]}"; exit 0 ;;
    *) FILE="$1"; shift ;;
  esac
done

bad() { printf '\033[31m✗\033[0m %s\n' "$*" >&2; }
ok()  { printf '\033[32m✓\033[0m %s\n' "$*"; }

CFG="$WP_ROOT/wp-config.php"
[ -r "$CFG" ] || { bad "не читается $CFG"; exit 1; }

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

DB_HOST="${DB_HOST:-localhost}"
HOSTARG="-h $DB_HOST"
[ "$DB_HOST" = "localhost" ] && HOSTARG="--protocol=socket"

# --- без аргумента: показать, что есть --------------------------------------
if [ -z "$FILE" ]; then
  echo "Доступные снимки в $DEST:"
  if ! ls -1t "$DEST"/db-*.sql.gz 2>/dev/null | head -15; then
    bad "снимков нет — сначала tools/db-dump.sh"; exit 1
  fi
  echo
  echo "Запуск: tools/db-restore.sh $(ls -1t "$DEST"/db-*.sql.gz | head -1 | xargs basename)"
  exit 0
fi

# --- путь: имя файла или полный путь ---------------------------------------
[ -f "$FILE" ] || FILE="$DEST/$(basename "$FILE")"
[ -f "$FILE" ] || { bad "файл не найден: $FILE"; exit 1; }

gzip -t "$FILE" 2>/dev/null || { bad "архив повреждён: $FILE"; exit 1; }
TABLES=$(gunzip -c "$FILE" | grep -c '^CREATE TABLE' || true)
SIZE=$(( $(stat -c%s "$FILE") / 1024 ))

echo "Файл:    $FILE"
echo "Размер:  ${SIZE} КБ · таблиц в снимке: $TABLES"
echo "База:    $DB_NAME (таблицы будут перезаписаны)"

if [ "$ASSUME_YES" -ne 1 ]; then
  echo
  echo "Будет сделан снимок текущего состояния, затем восстановление."
  printf 'Для продолжения введите RESTORE: '
  read -r ANSWER
  [ "$ANSWER" = "RESTORE" ] || { echo "Отменено."; exit 1; }
fi

# --- страховочный снимок текущей базы --------------------------------------
SELF_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
"$SELF_DIR/db-dump.sh" --root "$WP_ROOT" --dest "$DEST" || { bad "не удалось сделать страховочный снимок — восстановление остановлено"; exit 1; }

# --- восстановление ---------------------------------------------------------
if ! gunzip -c "$FILE" | MYSQL_PWD="$DB_PASSWORD" mysql -u "$DB_USER" $HOSTARG "$DB_NAME"; then
  bad "ошибка при импорте"; exit 1
fi

AFTER=$(MYSQL_PWD="$DB_PASSWORD" mysql -u "$DB_USER" $HOSTARG -N -e \
  "SELECT COUNT(*) FROM information_schema.tables WHERE table_schema='$DB_NAME';")

ok "база восстановлена · таблиц сейчас: $AFTER"
echo "    если сайт отдаёт старые данные — очистите кэш (WP-Optimize / объектный кэш)"
