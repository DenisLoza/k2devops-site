#!/usr/bin/env bash
# k2-deploy.sh — ЕДИНАЯ команда деплоя сайта K2Ops на локальный WordPress.
#
# Запуск (одна строка; sudo попросит пароль сам):
#   cd /mnt/d/hermes/workspace/projects/devops && bash tools/k2-deploy.sh
#
# Что делает по шагам (ничего не удаляет; всё обратимо):
#   1. бэкап БД  → /mnt/d/hermes/workspace/backups/db/        (tools/db-dump.sh)
#   2. бэкап темы → /mnt/d/hermes/workspace/backups/theme/    (tar текущей темы с сайта)
#   3. проверка синтаксиса PHP (тема + tools)
#   4. тема: rsync в /var/www/html/wp-content/themes/k2ops     (tools/deploy-theme.sh, sudo)
#   5. контент: site/deploy/atlas-*.html → JSON → импорт в WP (tools/k2-build-import.py + k2-import.php)
#   6. проверка сайта (tools/check-site.sh): коды, тема, CSS/JS, PHP-ошибки
#
# Флаги:
#   --theme-only      только тема (шаги 1–4, 6)
#   --content-only    только контент (шаги 1, 5, 6)
#   --no-backup       без бэкапов (не советую)
#   --url <адрес>     сайт (по умолчанию http://k2ops.local)
#
# Откат:
#   БД:      gunzip < backups/db/db-wordpress-<дата>.sql.gz | mysql ... (см. docs/RUNBOOKS/06-001)
#   Тема:    tar -xzf backups/theme/k2ops-<дата>.tar.gz -C /var/www/html/wp-content/themes
#            (затем sudo chown -R www-data:www-data /var/www/html/wp-content/themes/k2ops)

set -uo pipefail

PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
URL="http://k2ops.local"
DO_THEME=1
DO_CONTENT=1
DO_BACKUP=1
BACKUPS="/mnt/d/hermes/workspace/backups"

while [ $# -gt 0 ]; do
  case "$1" in
    --url)          URL="${2%/}"; shift 2 ;;
    --theme-only)   DO_CONTENT=0; shift ;;
    --content-only) DO_THEME=0; shift ;;
    --no-backup)    DO_BACKUP=0; shift ;;
    -h|--help)      sed -n '2,30p' "${BASH_SOURCE[0]}"; exit 0 ;;
    *) echo "Неизвестный аргумент: $1" >&2; exit 1 ;;
  esac
done

step() { printf '\n\033[1m== %s\033[0m\n' "$*"; }
ok()   { printf '  \033[32m✓\033[0m %s\n' "$*"; }
bad()  { printf '  \033[31m✗\033[0m %s\n' "$*" >&2; }
FAIL=0

TS="$(date +%Y-%m-%d-%H%M)"
THEME_ON_SITE="/var/www/html/wp-content/themes/k2ops"

# ---------------------------------------------------------------- 1. бэкап БД
if [ "$DO_BACKUP" -eq 1 ]; then
  step "1/6 Бэкап базы данных"
  if bash "$PROJECT_DIR/tools/db-dump.sh" | tail -3; then ok "бэкап БД готов"; else bad "бэкап БД не удался — деплой остановлен"; exit 1; fi

  # ------------------------------------------------------------- 2. бэкап темы
  step "2/6 Бэкап темы с сайта"
  mkdir -p "$BACKUPS/theme"
  if [ -d "$THEME_ON_SITE" ]; then
    if tar -czf "$BACKUPS/theme/k2ops-$TS.tar.gz" -C "$(dirname "$THEME_ON_SITE")" "$(basename "$THEME_ON_SITE")" 2>/dev/null; then
      ok "тема сохранена: backups/theme/k2ops-$TS.tar.gz"
      ls -1t "$BACKUPS/theme"/k2ops-*.tar.gz 2>/dev/null | tail -n +11 | xargs -r rm -f   # держим последние 10
    else
      bad "не удалось сохранить тему (продолжаем)"
    fi
  else
    bad "темы на сайте нет ($THEME_ON_SITE) — первый деплой?"
  fi
else
  step "1-2/6 Бэкапы пропущены (--no-backup)"
fi

# ---------------------------------------------------------------- 3. синтаксис
step "3/6 Проверка синтаксиса PHP"
LINT_FAIL=0
while IFS= read -r f; do
  if ! out=$(php -l "$f" 2>&1); then bad "$out"; LINT_FAIL=1; fi
done < <(find "$PROJECT_DIR/site/theme/k2ops" "$PROJECT_DIR/tools" -name '*.php' -type f)
if [ "$LINT_FAIL" -eq 0 ]; then ok "PHP-файлы синтаксически чистые"; else bad "синтаксис PHP — деплой остановлен"; exit 1; fi

# ---------------------------------------------------------------- 4. тема
if [ "$DO_THEME" -eq 1 ]; then
  step "4/6 Тема → сайт (rsync, нужен sudo — введи пароль)"
  if bash "$PROJECT_DIR/tools/deploy-theme.sh" --url "$URL" | sed 's/^/  /'; then
    ok "тема скопирована"
  else
    bad "копирование темы не прошло"; FAIL=1
  fi
else
  step "4/6 Тема пропущена (--content-only)"
fi

# ---------------------------------------------------------------- 5. контент
if [ "$DO_CONTENT" -eq 1 ]; then
  step "5/6 Контент: статьи из репозитория → WordPress"
  if python3 "$PROJECT_DIR/tools/k2-build-import.py" && php "$PROJECT_DIR/tools/k2-import.php" /var/www/html/wp-load.php --permalinks; then
    ok "контент импортирован"
  else
    bad "импорт контента не прошёл"; FAIL=1
  fi
else
  step "5/6 Контент пропущен (--theme-only)"
fi

# ---------------------------------------------------------------- 6. проверка
step "6/6 Проверка сайта"
if bash "$PROJECT_DIR/tools/check-site.sh" --url "$URL"; then
  ok "проверка сайта пройдена"
else
  bad "проверка сайта нашла проблемы — смотри вывод выше"; FAIL=1
fi

printf '\n\033[1mИтог деплоя:\033[0m '
if [ "$FAIL" -eq 0 ]; then
  printf '\033[32mуспешно\033[0m · сайт: %s\n' "$URL"
  exit 0
else
  printf '\033[31mЕСТЬ ПРОБЛЕМЫ\033[0m — смотри ✗ выше\n'
  exit 1
fi
