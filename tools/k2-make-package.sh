#!/usr/bin/env bash
# k2-make-package.sh — собрать пакет обновления K2Ops для VPS.
#
# Что делает:
#   1. пересобирает данные контента из site/deploy/atlas-*.html → tools/k2-import-data.json
#   2. складывает готовый пакет в D:\deploy\update  (по умолчанию /mnt/d/deploy/update):
#        deploy.sh, README.txt, CHANGES.txt, files/…, theme/k2ops/…
#   3. обновляет такую же полную копию в D:\deploy\k2ops (первичная установка)
#
# Запуск:  bash tools/k2-make-package.sh
#          bash tools/k2-make-package.sh /mnt/d/deploy/update   (другой путь)
set -euo pipefail

PROJECT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
DEST="${1:-/mnt/d/deploy/update}"
INSTALL="/mnt/d/deploy/k2ops"

echo "== 1/3 Данные контента"
python3 "$PROJECT_DIR/tools/k2-build-import.py"

build_pkg() {
  local d="$1" kind="$2"
  rm -rf "$d"
  mkdir -p "$d/files" "$d/theme"
  rsync -a --exclude '.git/' --exclude '.gitignore' --exclude '*.bak' --exclude '*.log' \
        "$PROJECT_DIR/site/theme/k2ops/" "$d/theme/k2ops/"
  cp "$PROJECT_DIR/tools/k2-import.php" "$PROJECT_DIR/tools/k2-import-data.json" "$PROJECT_DIR/tools/k2-remote.php" "$d/files/"
  cp "$PROJECT_DIR/tools/k2-cover-attach.php" "$d/files/"
  mkdir -p "$d/files/cover"
  # пары «код:папка:имя-чистого-кадра» — новые обложки добавлять сюда
  for spec in "06-001:2026-12-20-06-001-restore-test:cover-v5" "00-001:2026-12-20-00-001-first-login:cover-v3"; do
    IFS=: read -r k2code k2dir k2base <<<"$spec"
    cp "$PROJECT_DIR/social/posts/$k2dir/$k2base.png" "$d/files/cover/k2-$k2code-cover.png"
    cp "$PROJECT_DIR/social/posts/$k2dir/$k2base-480.webp" "$d/files/cover/k2-$k2code-cover-480.webp"
  done
  cp "$PROJECT_DIR/tools/k2-nginx-perf.sh" "$d/files/"
  chmod +x "$d/files/k2-nginx-perf.sh"
  cp "$PROJECT_DIR/tools/k2-package-deploy.sh" "$d/deploy.sh"
  chmod +x "$d/deploy.sh"
  if [ "$kind" = "update" ]; then
    cat > "$d/README.txt" <<'TXT'
K2Ops — пакет ОБНОВЛЕНИЯ сайта (VPS)
=====================================
Внутри: deploy.sh · files/ · theme/k2ops/ · CHANGES.txt

ОБНОВЛЕНИЕ — две команды в PowerShell:

  scp -r D:\deploy\update ЛОГИН@АДРЕС-СЕРВЕРА:/tmp/
  ssh -t -i $env:USERPROFILE\.ssh\имя_ключа ЛОГИН@АДРЕС-СЕРВЕРА "sudo bash /tmp/update/deploy.sh"

(имя_ключа — твой файл ключа; если заходишь как root — sudo можно не писать)

Что в обновлении — смотри CHANGES.txt.
Повторный запуск безопасен: тема перезаписывается, материалы обновляются по коду (00-001 …).
Постоянные ссылки скрипт не меняет. Бэкапы БД и темы — в ~/k2-backups/ на сервере.
TXT
  else
    cat > "$d/README.txt" <<'TXT'
K2Ops — пакет УСТАНОВКИ сайта (VPS)
====================================
Внутри: deploy.sh · files/ · theme/k2ops/ · CHANGES.txt

УСТАНОВКА — две команды в PowerShell:

  scp -r D:\deploy\k2ops ЛОГИН@АДРЕС-СЕРВЕРА:/tmp/
  ssh -t -i $env:USERPROFILE\.ssh\имя_ключа ЛОГИН@АДРЕС-СЕРВЕРА "sudo bash /tmp/k2ops/deploy.sh"

Сайт по умолчанию: /var/www/wp_denisloza (другой путь: sudo bash deploy.sh /путь).
Скрипт: info → бэкап БД и темы → копирует тему → активирует → импортирует контент.
TXT
  fi

  # CHANGES.txt — что в пакете (список материалов и файлов)
  {
    echo "K2Ops — содержимое пакета"
    echo "собрано: $(date '+%Y-%m-%d %H:%M')"
    echo
    echo "Материалы (site/deploy/atlas-*.html → файлы для импорта):"
    python3 - "$PROJECT_DIR/tools/k2-import-data.json" <<'PY'
import json, sys
d = json.load(open(sys.argv[1], encoding='utf-8'))
for a in d['articles']:
    print('  %s  %-8s %-22s %s' % (a['code'], a['kind'], a['title'][:50], ','.join(a['tags'])))
print('  всего: %d' % len(d['articles']))
PY
  } > "$d/CHANGES.txt"
}

echo "== 2/3 Пакет обновления: $DEST"
build_pkg "$DEST" update
echo "== 3/3 Пакет установки:   $INSTALL"
build_pkg "$INSTALL" install

echo
echo "Готово. Содержимое $DEST:"
ls -1 "$DEST"
echo
cat "$DEST/CHANGES.txt" | head -20
