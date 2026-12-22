#!/usr/bin/env bash
# k2-deploy-remote.sh — деплой сайта K2Ops на УДАЛЁННЫЙ WordPress по ssh (wp-cli на сервере не нужен).
#
# Запуск локально (из WSL, в папке проекта):
#   bash tools/k2-deploy-remote.sh --host user@vps --root /var/www/wp_denisloza --url https://denisloza.com
#
# Что делает по шагам (ничего не удаляет; всё обратимо):
#   1. php -l по теме и tools
#   2. пересборка данных контента из site/deploy/atlas-*.html (локально)
#   3. upload служебных скриптов на сервер → /tmp/k2-deploy (scp)
#   4. печать состояния сайта (info: WP, тема, плагины, постоянные ссылки)
#   5. бэкапы на сервере: БД + текущая тема → ~/k2-backups/ (k2-remote.php)
#   6. тема: rsync → $ROOT/wp-content/themes/k2ops + sudo chown www-data
#   7. активация темы k2ops (switch_theme)
#   8. контент: импорт 14 материалов + страницы/этапы/теги (постоянные ссылки НЕ меняются)
#   9. проверка сайта: tools/check-site.sh --url
#
# Флаги:
#   --theme-only     только тема (шаги 1–7, 9)
#   --content-only   только контент (шаги 1–2, 3, 8, 9)
#   --no-backup      без бэкапов (не советую)
#   --no-activate    не переключать тему (только файлы)
#   --dry-run        показать команды, ничего не делать
#
# Откат на сервере:
#   тема:  ssh user@vps "tar -xzf ~/k2-backups/theme-<дата>.tar.gz -C $ROOT/wp-content/themes && sudo chown -R www-data:www-data $ROOT/wp-content/themes"
#   тема (активная прежняя): ssh user@vps "php /tmp/k2-deploy/k2-remote.php $ROOT/wp-load.php activate <старая_тема>"
#   БД:    ssh user@vps "gunzip < ~/k2-backups/db-<дата>.sql.gz | mysql …" (или восстановление из UpdraftPlus)

set -uo pipefail

PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
THEME_SRC="$PROJECT_DIR/site/theme/k2ops"
HOST=""; ROOT=""; URL=""
DO_THEME=1; DO_CONTENT=1; DO_BACKUP=1; DO_ACTIVATE=1; DRY=0

while [ $# -gt 0 ]; do
  case "$1" in
    --host)         HOST="$2"; shift 2 ;;
    --root)         ROOT="${2%/}"; shift 2 ;;
    --url)          URL="${2%/}"; shift 2 ;;
    --theme-only)   DO_CONTENT=0; shift ;;
    --content-only) DO_THEME=0; shift ;;
    --no-backup)    DO_BACKUP=0; shift ;;
    --no-activate)  DO_ACTIVATE=0; shift ;;
    --dry-run)      DRY=1; shift ;;
    -h|--help)      sed -n '2,32p' "${BASH_SOURCE[0]}"; exit 0 ;;
    *) echo "Неизвестный аргумент: $1" >&2; exit 1 ;;
  esac
done

if [ -z "$HOST" ] || [ -z "$ROOT" ] || [ -z "$URL" ]; then
  echo "нужны параметры. Например:" >&2
  echo "  bash tools/k2-deploy-remote.sh --host user@vps --root /var/www/wp_denisloza --url https://denisloza.com" >&2
  exit 1
fi

RDIR="/tmp/k2-deploy"
step() { printf '\n\033[1m== %s\033[0m\n' "$*"; }
ok()   { printf '  \033[32m✓\033[0m %s\n' "$*"; }
bad()  { printf '  \033[31m✗\033[0m %s\n' "$*" >&2; }
run()  { if [ "$DRY" -eq 1 ]; then echo "  [dry] $*"; else eval "$@"; fi; }

FAIL=0

# ---------------------------------------------------------------- 1. синтаксис
step "1/9 Проверка синтаксиса PHP"
LF=0
while IFS= read -r f; do
  if ! out=$(php -l "$f" 2>&1); then bad "$out"; LF=1; fi
done < <(find "$THEME_SRC" "$PROJECT_DIR/tools" -name '*.php' -type f)
if [ "$LF" -eq 0 ]; then ok "PHP-файлы чистые"; else bad "синтаксис — деплой остановлен"; exit 1; fi

# ---------------------------------------------------------------- 2. данные контента
step "2/9 Данные контента (site/deploy/atlas-*.html → JSON)"
if python3 "$PROJECT_DIR/tools/k2-build-import.py"; then ok "JSON готов"; else bad "не удалось собрать JSON"; exit 1; fi

# ---------------------------------------------------------------- 3. upload
step "3/9 Скрипты на сервер → $RDIR"
if [ "$DRY" -eq 0 ]; then
  ssh "$HOST" "mkdir -p $RDIR" || { bad "ssh не пускает на $HOST"; exit 1; }
  scp -q "$PROJECT_DIR/tools/k2-import.php" "$PROJECT_DIR/tools/k2-import-data.json" "$PROJECT_DIR/tools/k2-remote.php" "$HOST:$RDIR/" \
    || { bad "scp не прошёл"; exit 1; }
fi
ok "загружено: k2-import.php, k2-import-data.json, k2-remote.php"

# ---------------------------------------------------------------- 4. состояние
step "4/9 Состояние сайта (info)"
run "ssh \"$HOST\" \"php $RDIR/k2-remote.php '$ROOT/wp-load.php' info\"" || bad "info не выполнилось (wp-load по пути $ROOT/wp-load.php есть?)"

# ---------------------------------------------------------------- 5. бэкапы
if [ "$DO_BACKUP" -eq 1 ]; then
  step "5/9 Бэкапы на сервере (БД + тема → ~/k2-backups/)"
  run "ssh \"$HOST\" \"php $RDIR/k2-remote.php '$ROOT/wp-load.php' backup\"" || { bad "бэкап БД не удался — деплой остановлен"; exit 1; }
  run "ssh \"$HOST\" \"php $RDIR/k2-remote.php '$ROOT/wp-load.php' theme-backup\"" || bad "бэкап темы не удался (продолжаем)"
  ok "бэкапы сделаны"
else
  step "5/9 Бэкапы пропущены (--no-backup)"
fi

# ---------------------------------------------------------------- 6-7. тема
if [ "$DO_THEME" -eq 1 ]; then
  step "6/9 Тема → сервер (rsync по ssh)"
  if [ "$DRY" -eq 1 ]; then
    echo "  [dry] rsync -az --exclude .git/ $THEME_SRC/ $HOST:$ROOT/wp-content/themes/k2ops/"
  else
    if rsync -az --exclude '.git/' --exclude '.gitignore' --exclude '*.bak' --exclude '*.log' \
         "$THEME_SRC/" "$HOST:$ROOT/wp-content/themes/k2ops/"; then
      ok "файлы темы доставлены"
    else
      bad "rsync не прошёл"; FAIL=1
    fi
    ssh "$HOST" "sudo chown -R www-data:www-data '$ROOT/wp-content/themes/k2ops'" \
      && ok "владелец www-data выставлен" || bad "chown не выполнен (нужен sudo у $HOST)"
  fi

  if [ "$DO_ACTIVATE" -eq 1 ]; then
    step "7/9 Активация темы k2ops"
    run "ssh \"$HOST\" \"php $RDIR/k2-remote.php '$ROOT/wp-load.php' activate k2ops\"" || { bad "не удалось активировать тему"; FAIL=1; }
    ok "тема активирована"
  else
    step "7/9 Активация темы пропущена (--no-activate)"
  fi
else
  step "6-7/9 Тема пропущена (--content-only)"
fi

# ---------------------------------------------------------------- 8. контент
if [ "$DO_CONTENT" -eq 1 ]; then
  step "8/9 Контент → WordPress (14 материалов, страницы, этапы, теги)"
  run "ssh \"$HOST\" \"php $RDIR/k2-import.php '$ROOT/wp-load.php'\"" || { bad "импорт контента не прошёл"; FAIL=1; }
  ok "контент импортирован"
else
  step "8/9 Контент пропущен (--theme-only)"
fi

# ---------------------------------------------------------------- 9. проверка
step "9/9 Проверка сайта ($URL)"
if [ "$DRY" -eq 1 ]; then
  echo "  [dry] bash tools/check-site.sh --url $URL"
else
  bash "$PROJECT_DIR/tools/check-site.sh" --url "$URL" || { bad "проверка нашла проблемы"; FAIL=1; }
fi

printf '\n\033[1mИтог удалённого деплоя:\033[0m '
if [ "$FAIL" -eq 0 ]; then printf '\033[32mуспешно\033[0m · %s\n' "$URL"; exit 0
else printf '\033[31mЕСТЬ ПРОБЛЕМЫ\033[0m — смотри ✗ выше\n'; exit 1; fi
