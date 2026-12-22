#!/usr/bin/env bash
# k2-deploy-git.sh — деплой сайта K2DevOps через git: на сайт уходят ТОЛЬКО изменённые файлы.
#
# Запуск (из корня репозитория; sudo пароль спросится сам при копировании):
#   cd /mnt/d/hermes/workspace/projects/k2devops-site && bash tools/k2-deploy-git.sh
#   --from <ref> --to <ref>    явный диапазон коммитов (по умолчанию: от прошлого деплоя до HEAD)
#   --dry-run                  показать, что будет задеплоено, ничего не менять
#   --url <url>                адрес сайта для проверки (по умолчанию http://k2ops.local)
#   --theme-dir <path>         куда класть тему (/var/www/html/wp-content/themes/k2ops)
#   --wp-load <path>           wp-load.php для импорта контента (/var/www/html/wp-load.php)
#   --backup-dir <path>        куда класть бэкап темы (/mnt/d/hermes/workspace/backups/theme)
#   --db-dest <path>           куда класть бэкап БД перед импортом (/mnt/d/hermes/workspace/backups/db)
#   --no-check                 не запускать check-site.sh
#   --permalinks               разрешить менять структуру постоянных ссылок при импорте (на проде — НЕ надо)
#
# Как работает:
#   1. git diff «прошлый деплой..HEAD» → список изменённых файлов темы (site/theme/k2ops)
#      и контента (site/deploy). Прошлый деплой хранится в .git/k2-last-deploy;
#      первый запуск = все файлы темы.
#   2. Бэкап темы (tar.gz) + php -l только изменённых PHP-файлов.
#   3. В тему на сайте копируются только изменённые/новые файлы; удалённые в git — удаляются.
#   4. Если менялся контент — пересборка (k2-build-import.py) и импорт (k2-import.php).
#   5. check-site.sh; SHA деплоя записывается в .git/k2-last-deploy.
#
# Откат: вернуться на прошлый коммит (git checkout <sha> -- site/theme/k2ops) и повторить деплой.

set -uo pipefail

REPO_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
cd "$REPO_DIR" || exit 1

URL="http://k2ops.local"
THEME_DIR="/var/www/html/wp-content/themes/k2ops"
WP_LOAD="/var/www/html/wp-load.php"
BACKUP_DIR="/mnt/d/hermes/workspace/backups/theme"
DB_DEST="/mnt/d/hermes/workspace/backups/db"
EMPTY_TREE="4b825dc642cb6eb9a060e54bf8d69288fbee4904"
FROM=""
TO="HEAD"
DRY=0
DO_CHECK=1
PERMAL=0
FAIL=0

while [ $# -gt 0 ]; do
  case "$1" in
    --from) FROM="$2"; shift 2 ;;
    --to) TO="$2"; shift 2 ;;
    --dry-run) DRY=1; shift ;;
    --url) URL="${2%/}"; shift 2 ;;
    --theme-dir) THEME_DIR="$2"; shift 2 ;;
    --wp-load) WP_LOAD="$2"; shift 2 ;;
    --backup-dir) BACKUP_DIR="$2"; shift 2 ;;
    --db-dest) DB_DEST="$2"; shift 2 ;;
    --no-check) DO_CHECK=0; shift ;;
    --permalinks) PERMAL=1; shift ;;
    -h|--help) sed -n '2,26p' "${BASH_SOURCE[0]}"; exit 0 ;;
    *) echo "Неизвестный аргумент: $1" >&2; exit 1 ;;
  esac
done

step() { printf '\n\033[1m== %s\033[0m\n' "$*"; }
ok()   { printf '  \033[32m✓\033[0m %s\n' "$*"; }
bad()  { printf '  \033[31m✗\033[0m %s\n' "$*" >&2; }
info() { printf '    %s\n' "$*"; }

git rev-parse --git-dir >/dev/null 2>&1 || { bad "не git-репозиторий: $REPO_DIR"; exit 1; }

TO_SHA="$(git rev-parse --verify "$TO" 2>/dev/null)" || { bad "неизвестная ревизия --to: $TO"; exit 1; }

if [ -z "$FROM" ]; then
  if [ -f .git/k2-last-deploy ]; then
    FROM="$(cat .git/k2-last-deploy)"
  else
    FROM="$EMPTY_TREE"
    info "прошлого деплоя нет — это первый деплой (все файлы темы)"
  fi
fi
FROM_SHA="$(git rev-parse --verify "$FROM" 2>/dev/null)" || { bad "неизвестная ревизия --from: $FROM"; exit 1; }

if [ "$FROM_SHA" = "$TO_SHA" ]; then
  step "Изменений с прошлого деплоя нет"
  ok "деплоить нечего ($TO_SHA)"
  exit 0
fi

if [ -n "$(git status --porcelain -- site/theme/k2ops site/deploy)" ]; then
  bad "есть незакоммиченные изменения темы/контента — они НЕ попадут в деплой (закоммить и повтори)"
fi

step "1. Изменения $FROM_SHA..$TO_SHA"
CHANGES="$(git diff --name-status --no-renames "$FROM_SHA" "$TO_SHA" -- site/theme/k2ops site/deploy)"
if [ -z "$CHANGES" ]; then
  info "файлов темы/контента не изменилось"
else
  while IFS=$'\t' read -r st path; do [ -n "${path:-}" ] && info "$st  $path"; done <<< "$CHANGES"
fi

[ "$DRY" -eq 1 ] && { step "Готово (dry-run): ничего не изменено"; exit 0; }

# ---------------------------------------------------------------- 2. синтаксис PHP
step "2. Синтаксис PHP (изменённые файлы)"
LINT_FAIL=0
while IFS=$'\t' read -r st path; do
  [ -z "${path:-}" ] && continue
  case "$st" in A|M) ;; *) continue ;; esac
  case "$path" in
    site/theme/k2ops/*.php)
      if ! outp=$(php -l "$REPO_DIR/$path" 2>&1); then bad "$outp"; LINT_FAIL=1; fi ;;
  esac
done <<< "$CHANGES"
if [ "$LINT_FAIL" -eq 0 ]; then ok "PHP чистый"; else bad "деплой остановлен"; exit 1; fi

# ---------------------------------------------------------------- 3. тема
step "3. Тема: только изменённые файлы"
THEME_FILES="$(printf '%s\n' "$CHANGES" | grep -E $'^[AMD]\tsite/theme/k2ops/' || true)"
if [ -z "$THEME_FILES" ]; then
  info "файлов темы не менялось — копировать нечего"
else
  if [ -d "$THEME_DIR" ]; then
    mkdir -p "$BACKUP_DIR"
    TS="$(date +%Y-%m-%d-%H%M)"
    if tar -czf "$BACKUP_DIR/k2ops-git-$TS.tar.gz" -C "$(dirname "$THEME_DIR")" "$(basename "$THEME_DIR")" 2>/dev/null; then
      ok "бэкап темы: $BACKUP_DIR/k2ops-git-$TS.tar.gz"
    else
      bad "бэкап темы не удался (деплой продолжаем)"
    fi
  fi
  while IFS=$'\t' read -r st path; do
    [ -z "${path:-}" ] && continue
    rel="${path#site/theme/k2ops/}"
    dest="$THEME_DIR/$rel"
    case "$st" in
      D)
        if sudo rm -f "$dest"; then ok "удалён  $rel"; else bad "не удалён $rel"; FAIL=1; fi ;;
      A|M)
        sudo mkdir -p "$(dirname "$dest")"
        if sudo cp -p "$REPO_DIR/$path" "$dest"; then
          sudo chown www-data:www-data "$dest" 2>/dev/null || true
          if [ "$st" = "A" ]; then ok "добавлен   $rel"; else ok "обновлён   $rel"; fi
        else
          bad "не скопирован $rel"; FAIL=1
        fi ;;
    esac
  done <<< "$THEME_FILES"
fi

# ---------------------------------------------------------------- 4. контент
step "4. Контент (site/deploy)"
if printf '%s\n' "$CHANGES" | grep -q $'^[AMD]\tsite/deploy/'; then
  step "4a. Бэкап БД перед импортом контента"
  if bash "$REPO_DIR/tools/db-dump.sh" --root "$(dirname "$WP_LOAD")" --dest "$DB_DEST" 2>&1 | tail -2; then
    ok "бэкап БД готов: $DB_DEST"
  else
    bad "бэкап БД не удался — импорт контента остановлен"; exit 1
  fi
  BUILD_OK=1
  if command -v python3 >/dev/null 2>&1; then
    python3 "$REPO_DIR/tools/k2-build-import.py" || { bad "сборка данных импорта не прошла"; BUILD_OK=0; }
  else
    info "python3 на этой машине нет — беру готовый tools/k2-import-data.json из репозитория"
  fi
  IMPORT_ARGS=("$WP_LOAD")
  [ "$PERMAL" -eq 1 ] && IMPORT_ARGS+=("--permalinks")
  if [ "$BUILD_OK" -eq 1 ] && php "$REPO_DIR/tools/k2-import.php" "${IMPORT_ARGS[@]}"; then
    ok "контент импортирован"
  else
    bad "импорт контента не прошёл"; FAIL=1
  fi
else
  info "контент не менялся — импорт не нужен"
fi

# ---------------------------------------------------------------- 5. проверка
step "5. Проверка сайта"
if [ "$DO_CHECK" -eq 1 ]; then
  if bash "$REPO_DIR/tools/check-site.sh" --url "$URL"; then
    ok "проверка пройдена"
  else
    bad "проверка нашла проблемы — смотри вывод выше"; FAIL=1
  fi
else
  info "проверка пропущена (--no-check)"
fi

printf '\n\033[1mИтог деплоя:\033[0m '
if [ "$FAIL" -eq 0 ]; then
  echo "$TO_SHA" > .git/k2-last-deploy
  printf '\033[32mуспешно\033[0m · сайт: %s · деплой: %s\n' "$URL" "${TO_SHA:0:7}"
  exit 0
else
  printf '\033[31mЕСТЬ ПРОБЛЕМЫ\033[0m — смотри ✗ выше\n'
  exit 1
fi
