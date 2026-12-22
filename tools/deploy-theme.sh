#!/usr/bin/env bash
# deploy-theme.sh — выкладка темы K2Ops из проекта на сайт (локально или по ssh).
#
# Что делает по порядку:
#   1. проверяет синтаксис всех PHP темы (php -l) — если ошибка, ничего не копирует;
#   2. предупреждает о незакоммиченных изменениях в git;
#   3. копирует файлы темы на целевой сайт (rsync, без удаления лишнего);
#   4. выставляет владельца www-data;
#   5. запускает check-site.sh (проверка после деплоя).
#
# Использование:
#   tools/deploy-theme.sh                        # локальный сайт (по умолчанию /var/www/html)
#   tools/deploy-theme.sh --dry-run              # показать, что будет скопировано, ничего не трогая
#   tools/deploy-theme.sh --root /var/www/other  # другой локальный WP
#   tools/deploy-theme.sh --remote user@host     # VPS по ssh (спросит пароль/ключ)
#   tools/deploy-theme.sh --remote user@host --root /var/www/denisloza.com
#
# Коды возврата: 0 — успех, 1 — ошибка (деплой прерван или проверки не прошли).

set -uo pipefail

PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
THEME_SRC="$PROJECT_DIR/site/theme/k2ops"
THEME_NAME="k2ops"
WP_ROOT="/var/www/html"
REMOTE=""
DRY=0
SITE_URL="http://172.30.241.42"

EXCLUDES=(--exclude='.git/' --exclude='.gitignore' --exclude='*.bak' --exclude='*.log' --exclude='.DS_Store')

while [ $# -gt 0 ]; do
  case "$1" in
    --dry-run) DRY=1; shift ;;
    --root)    WP_ROOT="$2"; shift 2 ;;
    --remote)  REMOTE="$2"; shift 2 ;;
    --url)     SITE_URL="$2"; shift 2 ;;
    -h|--help) sed -n '2,24p' "${BASH_SOURCE[0]}"; exit 0 ;;
    *) echo "Неизвестный аргумент: $1" >&2; exit 1 ;;
  esac
done

step() { printf '\n\033[1m== %s\033[0m\n' "$*"; }
ok()   { printf '  \033[32m✓\033[0m %s\n' "$*"; }
bad()  { printf '  \033[31m✗\033[0m %s\n' "$*" >&2; }
info() { printf '    %s\n' "$*"; }

[ -d "$THEME_SRC" ] || { bad "нет папки темы: $THEME_SRC"; exit 1; }

# ---------------------------------------------------------------- 1. синтаксис
step "1. Проверка синтаксиса PHP"
FAIL=0
while IFS= read -r f; do
  if out=$(php -l "$f" 2>&1); then :; else bad "$out"; FAIL=1; fi
done < <(find "$THEME_SRC" -name '*.php' -type f)
[ "$FAIL" -eq 0 ] && ok "все PHP-файлы синтаксически чистые" || { bad "деплой остановлен"; exit 1; }

# ---------------------------------------------------------------- 2. git
step "2. Состояние git"
GIT_DIR="$THEME_SRC"
git -C "$GIT_DIR" rev-parse --git-dir >/dev/null 2>&1 || GIT_DIR="$PROJECT_DIR"
if git -C "$GIT_DIR" rev-parse --git-dir >/dev/null 2>&1; then
  if [ -n "$(git -C "$GIT_DIR" status --porcelain . 2>/dev/null)" ]; then
    bad "есть незакоммиченные изменения — история не зафиксирует эту версию"
    info "проверить: git -C ${GIT_DIR#$PROJECT_DIR/} status"
  else
    ok "изменения закоммичены"
  fi
else
  bad "git не инициализирован — откат будет только вручную"
fi

# ---------------------------------------------------------------- 3. копирование
DEST_LOCAL="$WP_ROOT/wp-content/themes/$THEME_NAME"
step "3. Копирование темы"
if [ -n "$REMOTE" ]; then
  DEST="${REMOTE}:${DEST_LOCAL}"
  info "источник: $THEME_SRC"
  info "цель:     $DEST"
  if [ "$DRY" -eq 1 ]; then
    rsync -an "${EXCLUDES[@]}" --itemize-changes "$THEME_SRC/" "$DEST/" | head -40
    info "(dry-run: ничего не изменено)"
  else
    rsync -a "${EXCLUDES[@]}" --itemize-changes "$THEME_SRC/" "$DEST/" || { bad "rsync не смог доставить файлы"; exit 1; }
    ssh "$REMOTE" "sudo chown -R www-data:www-data '$DEST_LOCAL'" || bad "chown по ssh не выполнен"
    ok "файлы доставлены на $REMOTE"
  fi
else
  info "источник: $THEME_SRC"
  info "цель:     $DEST_LOCAL"
  if [ "$DRY" -eq 1 ]; then
    rsync -an "${EXCLUDES[@]}" --itemize-changes "$THEME_SRC/" "$DEST_LOCAL/" | head -40
    info "(dry-run: ничего не изменено)"
  else
    sudo rsync -a "${EXCLUDES[@]}" --itemize-changes "$THEME_SRC/" "$DEST_LOCAL/" || { bad "rsync не смог доставить файлы"; exit 1; }
    # устаревшие шаблоны старой темы v1 — удаляем (rsync без --delete их не трогает)
    sudo rm -f "$DEST_LOCAL/single.php" "$DEST_LOCAL/archive.php" "$DEST_LOCAL/page.php" "$DEST_LOCAL/search.php" "$DEST_LOCAL/taxonomy-post_tag.php"
    sudo rm -rf "$DEST_LOCAL/template-parts"
    sudo chown -R www-data:www-data "$DEST_LOCAL"
    ok "файлы доставлены локально"
  fi
fi

[ "$DRY" -eq 1 ] && { step "Готово (dry-run)"; exit 0; }

# ---------------------------------------------------------------- 4. проверки
step "4. Проверка сайта после деплоя"
if [ -x "$PROJECT_DIR/tools/check-site.sh" ]; then
  "$PROJECT_DIR/tools/check-site.sh" --url "$SITE_URL" || { bad "проверки не прошли — смотри вывод выше"; exit 1; }
else
  info "check-site.sh не найден, пропускаю"
fi

step "Готово"
ok "тема выложена; если что-то не так — откат: git checkout -- site/theme/k2ops && повторить деплой"
