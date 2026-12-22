#!/usr/bin/env bash
# k2-cover-local.sh — локальный WP (k2ops.local): выложить тему + обложку материала и привязать её.
# Готовит мини-обложку 480×270 (webp) для карточки журнала.
# Запуск (sudo спросит пароль один раз):
#   bash tools/k2-cover-local.sh <код> <путь-к-чистому-кадру.png>
#   bash tools/k2-cover-local.sh 00-001 social/posts/2026-12-20-00-001-first-login/cover-v3.png
set -uo pipefail

CODE="${1:-}"; IMG_ARG="${2:-}"
if [ -z "$CODE" ] || [ -z "$IMG_ARG" ]; then
  echo "нужно: bash tools/k2-cover-local.sh <код> <путь-к-чистому-кадру.png>" >&2; exit 1
fi
PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
IMG_SRC="$IMG_ARG"; case "$IMG_SRC" in /*) ;; *) IMG_SRC="$PROJECT_DIR/$IMG_SRC";; esac
[ -f "$IMG_SRC" ] || { echo "нет файла: $IMG_SRC" >&2; exit 1; }

THEME_SRC="$PROJECT_DIR/site/theme/k2ops"
WP_ROOT="/var/www/html"
THEME_DST="$WP_ROOT/wp-content/themes/k2ops"
REL="$(date +%Y/%m)"
IMG_DST="$WP_ROOT/wp-content/uploads/$REL/k2-$CODE-cover.png"
THUMB_TMP="/tmp/k2-$CODE-cover-480.webp"
THUMB_DST="$WP_ROOT/wp-content/uploads/$REL/k2-$CODE-cover-480.webp"

step() { printf '\n\033[1m== %s\033[0m\n' "$*"; }

step "1. Синтаксис PHP"
for f in functions.php single-material.php page-journal.php; do php -l "$THEME_SRC/$f" || exit 1; done
node --check "$THEME_SRC/assets/k2.js" || exit 1

step "2. Мини-обложка 480×270 (webp) для $CODE"
python3 - "$IMG_SRC" "$THUMB_TMP" <<'PY' || exit 1
import sys
from PIL import Image
im = Image.open(sys.argv[1]).convert("RGB").resize((480, 270), Image.LANCZOS)
im.save(sys.argv[2], "WEBP", quality=82, method=6)
print("webp:", sys.argv[2])
PY
ls -la "$THUMB_TMP"

step "3. Копирование темы и картинок (sudo)"
sudo rsync -a --exclude='.git/' --exclude='*.bak' "$THEME_SRC/" "$THEME_DST/" || { echo "rsync не прошёл"; exit 1; }
sudo chown -R www-data:www-data "$THEME_DST"
sudo install -d -o www-data -g www-data -m 755 "$WP_ROOT/wp-content/uploads/$REL"
sudo install -o www-data -g www-data -m 644 "$IMG_SRC" "$IMG_DST" || { echo "install обложки не прошёл"; exit 1; }
sudo install -o www-data -g www-data -m 644 "$THUMB_TMP" "$THUMB_DST" || { echo "install мини-обложки не прошёл"; exit 1; }
ls -la "$IMG_DST" "$THUMB_DST"

step "4. Привязка обложки к $CODE (поиск по k2_code, RU + EN) в БД"
php "$PROJECT_DIR/tools/k2-cover-local.php" "$CODE" "$REL" || exit 1

step "5. Проверка страниц $CODE"
for u in "http://k2ops.local/material/$CODE/" "http://k2ops.local/en/material/$CODE-2/"; do
  code=$(curl -s -o /tmp/k2c.html -w "%{http_code}" "$u")
  cov=$(grep -c 'k2-article-cover' /tmp/k2c.html)
  og=$(grep -o 'property="og:image" content="[^"]*"' /tmp/k2c.html | head -1)
  echo "$u → HTTP $code · k2-article-cover: $cov · $og"
done
