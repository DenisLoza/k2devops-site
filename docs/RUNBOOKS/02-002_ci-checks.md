# 02-002 — CI для сайта: проверки, которые ловят ошибки до публикации

**Статус:** проверен · **Проверено:** 22.12.2026 — путь целиком пройден на реальном репозитории сайта: 7 проверок, первый прогон покраснел (и это было полезно), второй — зелёный за 13 секунд.

## Зачем это нужно

Представь: ты поправил кусок кода на сайте, сделал коммит и запушил. Через час выясняется, что в одном файле пропущена точка с запятой — страница упала белым экраном. Или хуже: в публичный репозиторий уехал файл с паролем от сервера.

**CI** (Continuous Integration, «непрерывная интеграция») — это робот, который после каждого пуша сам запускает проверки на отдельной машине и говорит «всё хорошо» или «сломалось вот тут». Робот работает на серверах GitHub (GitHub Actions), твой компьютер при этом выключен, а для публичных репозиториев эти минуты бесплатны.

Главная мысль: **одна проверка — одна твоя реальная боль**. Не надо ставить проверку «на всякий случай»: если она никогда не падала бы, она не нужна.

## Что будем проверять

Семь быстрых проверок, которые вместе занимают секунды. Вот они — с болью, которую каждая лечит:

| Проверка | Что ловит | Боль |
|---|---|---|
| PHP syntax | синтаксические ошибки в `.php` | «белый экран» после правки темы |
| Bash syntax | ошибки в скриптах `tools/*.sh` | скрипт деплоя упал на середине |
| Python syntax | ошибки в `tools/*.py` | импорт контента не запустился |
| JSON-инварианты | битые данные импорта: пропавшие статьи, теги не из реестра | половина сайта не обновилась после импорта |
| Секрет-скан | пароли, токены, ключи, настоящие IP, личные пути | секрет уехал в публичный репозиторий |
| Граница публичности | файлы вне разрешённых папок | учебные или личные файлы попали в публичный репо |
| HTML-ссылки | ссылки на несуществующие страницы | читатель кликает — 404 |

## Что понадобится

- Репозиторий сайта на GitHub с веткой `main` — публичный (если ещё не сделал, сначала пройди [02-001](atlas-02-001.html)).
- Право делать `git push` в `main`.
- 15 минут. И ещё — не мешает Python 3 на компьютере, чтобы прогнать проверки локально до пуша (команды в конце).

## Шаг 1. Где живёт CI и как его включить

Никакой отдельной панели настраивать не нужно. CI — это файл `.github/workflows/ci.yml` в корне репозитория. Как только файл появится в `main`, GitHub сам найдёт его и запустит.

Создай папку `.github/workflows` в корне репозитория и положи туда `ci.yml` с таким началом:

```yaml
name: CI

on:
  push:
    branches: [main]
  pull_request:
  workflow_dispatch:

permissions:
  contents: read

jobs:
  checks:
    name: Checks
    runs-on: ubuntu-latest
    timeout-minutes: 5
    steps:
      - uses: actions/checkout@v4
```

Что тут написано:

- `on` — когда запускаться: после пуша в `main`, на pull request и по кнопке (вкладка Actions → Run workflow). Кнопка удобна для отладки.
- `permissions: contents: read` — робот получает только чтение репозитория. Проверки не должны иметь права что-то писать в код.
- `jobs.checks` — один «работник» по имени Checks. `runs-on: ubuntu-latest` — чистая машина с Ubuntu, которая создаётся на время прогона и исчезает.
- `timeout-minutes: 5` — если что-то зависло, GitHub убьёт прогон через 5 минут, а не через часы.
- `actions/checkout@v4` — первый шаг: скачать твой репозиторий на эту машину. Дальше все проверки работают с файлами локально. Это единственный сторонний экшен, больше нам не понадобится.

Дальше к этому файлу мы добавляем шаги `- name: … run: …`.

## Шаг 2. Проверяем синтаксис: PHP, Bash, Python

Самое простое и самое частое. В PHP есть встроенная команда `php -l` (lint) — она не запускает файл, а только читает его и говорит, есть ли синтаксическая ошибка. На машине GitHub PHP уже установлен.

```yaml
      - name: PHP syntax (php -l)
        run: |
          set -e
          n=0
          while IFS= read -r -d '' f; do
            php -l "$f" > /dev/null
            n=$((n+1))
          done < <(find site tools -name '*.php' -print0)
          echo "PHP files checked: $n"
```

`find … -print0` и `while read -d ''` — просто безопасный способ перебрать все `.php` в папках `site` и `tools` (пути с пробелами не сломают цикл). `set -e` и `php -l` возвращают ненулевой код на первой же ошибке — шаг краснеет, прогон останавливается.

Точно так же — Bash и Python:

```yaml
      - name: Bash syntax (bash -n)
        run: |
          for f in tools/*.sh; do bash -n "$f"; done

      - name: Python syntax
        run: |
          python3 - <<'PY'
          from pathlib import Path
          for p in sorted(Path('tools').glob('*.py')):
              compile(p.read_text(encoding='utf-8'), str(p), 'exec')
          print('Python OK')
          PY
```

`bash -n` проверяет скрипт, не выполняя его. `compile()` делает то же для Python — и не оставляет после себя мусорных файлов (в отличие от `py_compile`).

## Шаг 3. Проверяем данные сайта (JSON-инварианты)

Это самая «наша» проверка. Сайт хранит статьи в `tools/k2-import-data.json`, а потом скрипт импорта раскладывает их по WordPress. Если в JSON что-то разъехалось — например, у статьи пропал английский перевод или тег переименован, но не добавлен в реестр, — импорт пройдёт, а сайт молча покажет не всё.

Вот что важно проверить:

- JSON вообще читается (парсится);
- у каждой статьи заполнены `code`, `lang`, `title`, `content`, `kind`, `tags`;
- `lang` — только `ru` или `en`, `kind` — только `atlas` или `journal`;
- для каждого кода (`02-002`, `01-001` …) есть ровно две версии: русская и английская;
- каждый тег есть в реестре тегов.

```yaml
      - name: Import JSON invariants
        run: |
          python3 - <<'PY'
          import json, sys
          from pathlib import Path

          data = json.loads(Path('tools/k2-import-data.json').read_text(encoding='utf-8'))
          reg = set(data['registry'])
          fails = []
          langs_by_code = {}
          for a in data['articles']:
              code = a.get('code')
              for key in ('code', 'lang', 'title', 'content', 'kind', 'tags'):
                  if not a.get(key):
                      fails.append(f'{code}: empty {key}')
              if a.get('lang') not in ('ru', 'en'):
                  fails.append(f'{code}: bad lang')
              if a.get('kind') not in ('atlas', 'journal'):
                  fails.append(f'{code}: bad kind')
              for t in a.get('tags') or []:
                  if t not in reg:
                      fails.append(f'{code}: tag {t} not in registry')
              langs_by_code.setdefault(code, set()).add(a.get('lang'))
          for code, langs in sorted(langs_by_code.items()):
              if langs != {'ru', 'en'}:
                  fails.append(f'{code}: ru/en pair incomplete')
          if fails:
              print('\n'.join(fails))
              sys.exit(1)
          print(f"OK: {len(data['articles'])} articles, {len(langs_by_code)} codes")
          PY
```

Если что-то не так — в логе прогона будет точный список: какой код, какое поле. Не «сайт сломался», а «`02-002`: тег `ci` не из реестра».

## Шаг 4. Ищем секреты и личные данные

Публичный репозиторий — витрина. Туда не должны попасть пароли, приватные ключи, токены, настоящие IP-адреса серверов, логины и домашние пути вида `/home/имя`. Это не только про утечку: настоящий IP в тексте статьи — подарок сканерам.

Проверка — это список регулярных выражений, каждое со своим именем, чтобы в логе было понятно, что нашли:

```yaml
      - name: Secret & privacy scan
        run: |
          python3 - <<'PY'
          import re, subprocess, sys
          from pathlib import Path

          PATTERNS = {
              'private_key': re.compile(r'BEGIN [A-Z ]*PRIVATE KEY'),
              'github_token': re.compile(r'(ghp_[A-Za-z0-9]{30,}|github_pat_[A-Za-z0-9_]{20,})'),
              'aws_key': re.compile(r'AKIA[0-9A-Z]{16}'),
              'assign_secret': re.compile(r"(?i)(password|passwd|secret|token|api[_-]?key)\s*[:=]\s*['\"][^'\"\s]{6,}['\"]"),
              'real_ip': re.compile(r'\b(?!127\.0\.0\.1)(?!192\.168\.)(?!10\.)(?!203\.0\.113\.)\d{1,3}\.\d{1,3}\.\d{1,3}\.\d{1,3}\b'),
          }
          TEXT_EXT = {'.html', '.php', '.js', '.css', '.json', '.md', '.sh', '.py', '.svg', '.yml'}
          files = subprocess.run(['git', 'ls-files'], capture_output=True, text=True, check=True).stdout.splitlines()
          hits = []
          for rel in files:
              p = Path(rel)
              if p.suffix.lower() not in TEXT_EXT:
                  continue
              txt = p.read_text(encoding='utf-8', errors='ignore')
              for name, rx in PATTERNS.items():
                  m = rx.search(txt)
                  if m:
                      hits.append(f'{rel}: [{name}] {m.group(0)[:60]}')
          if hits:
              print('\n'.join(hits))
              sys.exit(1)
          print(f'OK: {len(files)} files scanned, 0 hits')
          PY
```

Два приёма из этого кода:

- **Список допустимых IP.** Настоящие IP серверов не попали в паттерн, зато пропущены «домашние» сети (192.168.x, 10.x) и документационные адреса из стандарта (203.0.113.x и т.п.). Примеры в статьях пиши только такими — тогда проверка не будет ругаться на честные примеры.
- **Сканируем только отслеживаемые файлы:** `git ls-files`. Не надо читать `.git`, картинки и всё подряд.

И ещё правило, за которое я поплатился (расскажу ниже): **в самом файле CI не должно быть личных путей буквально.** Если проверке надо искать домашний путь, собери его из частей в коде — `'/home/' + 'k2'` — чтобы строка не лежала в файле целиком. Иначе CI найдёт себя сам.

## Шаг 5. Граница публичности: что вообще можно выкладывать

Самая недооценённая проверка. В публичном репозитории должны лежать только папки сайта и документации. Случайно добавленный рабочий файл, заметка с личным, черновик со студенческими заданиями — всё это однажды уедет в `git push`, и удалять потом придётся историю.

Проще всего сделать белый список: файлы только из разрешённых верхних папок.

```yaml
      - name: Publication boundary
        run: |
          python3 - <<'PY'
          import subprocess, sys
          ALLOWED_TOP = {'site', 'tools', 'docs', '.github', 'README.md', '.gitignore'}
          files = subprocess.run(['git', 'ls-files'], capture_output=True, text=True, check=True).stdout.splitlines()
          bad = [f for f in files if f.split('/')[0] not in ALLOWED_TOP]
          if bad:
              print('\n'.join(bad))
              sys.exit(1)
          print(f'OK: {len(files)} files inside allowed roots')
          PY
```

Захотел новую папку — добавь её в `ALLOWED_TOP` осознанно. Проверка не даст сделать это случайно.

## Шаг 6. Проверяем ссылки в HTML

Самая коварная проверка, если сайт двуязычный. У нас русские страницы лежат в `site/deploy/`, а английские — в `site/deploy/en/`, но пути в английских страницах такие же, как у корневых (`../brand/…`, `atlas.html`). Если проверять их «как есть, от текущей папки», получится сотни ложных «битых» ссылок. Правило простое: **страницы в `en/` — это зеркало корня, их ссылки считаем от `site/deploy/`.**

```yaml
      - name: HTML internal links
        run: |
          python3 - <<'PY'
          import re, sys
          from pathlib import Path
          from urllib.parse import urlsplit, unquote

          deploy = Path('site/deploy')
          rx = re.compile(r'(?:href|src)="([^"]+)"')
          broken = []
          files = links = 0
          for p in deploy.rglob('*.html'):
              files += 1
              base = p.parent.parent if p.parent.name == 'en' else p.parent
              for m in rx.finditer(p.read_text(encoding='utf-8', errors='ignore')):
                  u = m.group(1).strip()
                  if not u or u.startswith(('#', 'http://', 'https://', '//', 'mailto:', 'tel:', 'javascript:', 'data:')):
                      continue
                  links += 1
                  path = unquote(urlsplit(u).path)
                  if not path:
                      continue
                  target = (deploy / path.lstrip('/')) if path.startswith('/') else (base / path)
                  if not target.resolve().exists():
                      broken.append(f'{p} -> {u}')
          if broken:
              print('\n'.join(broken[:50]))
              sys.exit(1)
          print(f'OK: {files} files, {links} links, 0 broken')
          PY
```

Что пропускаем: внешние ссылки (`http://`, `https://`), якоря (`#…`), `mailto:`, `tel:`, `javascript:`, `data:`. Что проверяем: все внутренние относительные пути — файл или папка должны существовать.

## Шаг 7. Пушим и смотрим результат

Файл готов — добавь его в Git, закоммить и запушь:

```bash
git add .github/workflows/ci.yml
git commit -m "ci: add GitHub Actions workflow"
git push
```

Через несколько секунд открой репозиторий на GitHub → вкладка **Actions**. Там появится прогон: жёлтая точка — идёт, зелёная галочка — все проверки прошли, красный крестик — что-то упало.

Нажми на прогон → на job **Checks** → на упавший шаг: увидишь лог с точной ошибкой. Это главное в CI: не «что-то не так», а «файл такой-то, строка такая-то».

Сразу после пуша у нас было два прогона: первый красный, второй зелёный — об этом в следующем разделе.

## Как прогнать проверки локально до пуша

Ждать 15 секунд недолго, но если проверок станет больше, локальный прогон сэкономит нервы: те же шаги из YAML можно выполнить у себя, ничего не пуша.

Нужен Python с библиотекой PyYAML (в WSL она есть, например, у `python3.12`; если нет — `pip install pyyaml`). Скрипт читает YAML, вытаскивает из каждого шага `run` и выполняет его через bash:

```bash
python3 - <<'EOF'
import yaml, subprocess
d = yaml.safe_load(open('.github/workflows/ci.yml', encoding='utf-8'))
for i, s in enumerate(d['jobs']['checks']['steps']):
    if 'run' not in s:
        continue
    open(f'/tmp/ci-step-{i}.sh', 'w').write(s['run'])
    r = subprocess.run(['bash', f'/tmp/ci-step-{i}.sh'])
    print('OK' if r.returncode == 0 else 'FAIL', s.get('name'))
EOF
```

Запускать из корня репозитория. Если все строки `OK` — можно пушить спокойно.

## Что случилось у меня (первый прогон покраснел)

Первый же пуш — и красный крестик. Упал шаг **Secret & privacy scan**. Причина — смешная и очень жизненная: в регэкспе внутри `ci.yml` я искал домашний путь и записал его **буквально**. CI просканировал все файлы — включая сам `ci.yml` — и честно нашёл личный путь. Сработал как надо, но на себе.

Что сделал:

1. Не стал переписывать историю (amend / force-push) — репозиторий уже опубликован, правило «не трогать опубликованное» важнее красоты.
2. Сделал второй коммит: в регэкспе собрал строку из частей — `'/home/' + 'имя'` — и больше она нигде не лежит целиком.
3. Запушил. Второй прогон — зелёный, 13 секунд.

Вывод: **красный прогон — не повод прятать историю, а повод починить и оставить след.** В логе видно оба прогона: один показал проблему, второй — что она решена.

## Бейдж CI в README

В репозитории есть кнопка-картинка со статусом CI — красиво и сразу видно, что проверки живые. Добавь в начало `README.md` (замени `USER/REPO` на свои):

```markdown
[![CI](https://github.com/USER/REPO/actions/workflows/ci.yml/badge.svg)](https://github.com/USER/REPO/actions/workflows/ci.yml)
```

Бейдж обновляется сам после каждого прогона: зелёный — всё хорошо, красный — смотри вкладку Actions.

## Как проверить, что всё работает

Три способа, от простого к автоматическому:

1. **Глазами:** GitHub → Actions → последний прогон зелёный, внутри 7 шагов с галочками.
2. **API, без установки чего-либо** (работает для публичных репозиториев):

```bash
curl -s "https://api.github.com/repos/USER/REPO/actions/runs?per_page=3" | python3 -m json.tool | head -40
```

Ищем поля `status: completed` и `conclusion: success`. Если `conclusion: failure` — там же есть `id` прогона, и шаги с результатом: `.../runs/<id>/jobs`.

3. **Проверка боем:** специально сломай что-нибудь в тестовой ветке (убери точку с запятой в PHP), сделай pull request и убедись, что прогон покраснел. Если покраснел — CI работает. После этого удали ветку.

## Откат

Если CI мешает или нужно его снять — это одна команда:

```bash
git rm .github/workflows/ci.yml
git commit -m "ci: disable workflow"
git push
```

Или в GitHub: Actions → CI → кнопка «…» справа → **Disable workflow** (сохраняет файл, но выключает запуски). История прогонов остаётся в Actions.

## Что я понял

- **CI — это страховка, а не украшение.** Он запускается сам после каждого пуша, занимает секунды и не даёт ошибке доехать до читателя.
- **Одна проверка — одна боль.** Семь маленьких проверок полезнее одной огромной. Каждую можно объяснить одной фразой: что случится без неё.
- **Проверка ловит и тебя самого.** Секрет-скан поймал мой же личный путь в своём же файле. Это не баг, это работа.
- **Красный первый прогон — нормально.** Чинится новым коммитом; опубликованную историю не переписываем.
- **Перед пушем — локальный прогон.** Тот же YAML, те же шаги: все `OK` — можно пушить.
- **Граница публичности — самая дешёвая защита от большой беды.** Белый список папок в CI из 15 строк однажды спасёт от «ой, я случайно закоммитил личное».
