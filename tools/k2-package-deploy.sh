#!/usr/bin/env bash
# K2Ops — установка/обновление сайта на VPS. Один скрипт: бэкап → тема → активация → импорт.
#
# Запуск на сервере:
#   sudo bash deploy.sh                      # WP в /var/www/wp_denisloza (по умолчанию)
#   sudo bash deploy.sh /var/www/другой-сайт # другой путь к WP
#   bash deploy.sh                           # если ты root — sudo не нужен
#
# Повторный запуск безопасен: тема перезаписывается файлами пакета, материалы обновляются по коду.
set -uo pipefail

WP_ROOT="${1:-/var/www/wp_denisloza}"
HERE="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"

# не root — перезапустить через sudo (пароль спросит один раз)
if [ "$(id -u)" -ne 0 ]; then
  if command -v sudo >/dev/null 2>&1; then exec sudo -E bash "$0" "$@"; fi
  echo "нужен root: запусти через sudo" >&2; exit 1
fi

BACKUP_DIR="$HOME/k2-backups"

step() { printf '\n\033[1m== %s\033[0m\n' "$*"; }
ok()   { printf '  ✓ %s\n' "$*"; }
bad()  { printf '  ✗ %s\n' "$*" >&2; }

[ -f "$WP_ROOT/wp-load.php" ] || { bad "нет файла $WP_ROOT/wp-load.php — укажи путь: sudo bash deploy.sh /путь/к/wordpress"; exit 1; }
command -v php >/dev/null || { bad "php (CLI) не найден"; exit 1; }
echo "Сайт: $WP_ROOT"
echo "Пакет: $HERE"

step "1/7 Состояние сайта (только чтение)"
php "$HERE/files/k2-remote.php" "$WP_ROOT/wp-load.php" info

step "2/7 Бэкапы: БД + текущая тема → $BACKUP_DIR"
php "$HERE/files/k2-remote.php" "$WP_ROOT/wp-load.php" backup || { bad "бэкап БД не удался — дальше не идём"; exit 1; }
php "$HERE/files/k2-remote.php" "$WP_ROOT/wp-load.php" theme-backup || bad "бэкап темы не удался (продолжаем)"

step "3/7 Тема k2ops → $WP_ROOT/wp-content/themes/k2ops"
mkdir -p "$WP_ROOT/wp-content/themes/k2ops"
cp -a "$HERE/theme/k2ops/." "$WP_ROOT/wp-content/themes/k2ops/" || { bad "копирование темы не удалось"; exit 1; }
chown -R www-data:www-data "$WP_ROOT/wp-content/themes/k2ops"
# устаревшие шаблоны старой темы v1 (уже не используются) — убираем, если остались
for k2_old in single.php archive.php page.php search.php taxonomy-post_tag.php; do rm -f "$WP_ROOT/wp-content/themes/k2ops/$k2_old"; done
rm -rf "$WP_ROOT/wp-content/themes/k2ops/template-parts"
ok "файлы темы на месте, владелец www-data"

step "4/7 Тема активна (k2ops)"
if php "$HERE/files/k2-remote.php" "$WP_ROOT/wp-load.php" activate k2ops; then :; else bad "не удалось активировать тему (возможно, уже активна)"; fi

step "5/7 Контент: материалы, страницы, этапы, теги (постоянные ссылки не меняются)"
php "$HERE/files/k2-import.php" "$WP_ROOT/wp-load.php" || bad "импорт контента не прошёл"

step "6/7 Обложки материалов: файлы в uploads + привязка к RU/EN записям (k2_cover, подпись, мини-обложка)"
if [ -f "$HERE/files/k2-cover-attach.php" ] && [ -d "$HERE/files/cover" ]; then
  for f in "$HERE"/files/cover/k2-*-cover.png; do
    [ -f "$f" ] || continue
    k2_code=$(basename "$f" | sed 's/^k2-\(.*\)-cover\.png$/\1/')
    php "$HERE/files/k2-cover-attach.php" "$WP_ROOT/wp-load.php" "$HERE/files/cover" "$k2_code" || bad "обложка $k2_code не привязалась (остальное применено)"
  done
else
  bad "в пакете нет files/k2-cover-attach.php или files/cover — шаг обложек пропущен"
fi

step "7/7 nginx: gzip для CSS/JS/SVG + HTTP/2 (бэкап конфига, откат при ошибке nginx -t)"
if [ -f "$HERE/files/k2-nginx-perf.sh" ]; then
  bash "$HERE/files/k2-nginx-perf.sh" denisloza.com || bad "nginx-настройка не применилась (сайт работает как раньше, подробности выше)"
else
  bad "в пакете нет files/k2-nginx-perf.sh — шаг nginx пропущен (сайт работает как раньше)"
fi

step "Готово"
echo "Открой сайт: https://denisloza.com/"
echo "Бэкапы: $BACKUP_DIR"
echo "Откат темы: php $HERE/files/k2-remote.php $WP_ROOT/wp-load.php activate <старая_тема>  (её имя — в шаге 1)"
