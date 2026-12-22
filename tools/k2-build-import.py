#!/usr/bin/env python3
"""k2-build-import.py — конвертер статей сайта K2Ops в данные для импорта в WordPress.

Что делает:
  читает  site/deploy/atlas-NN-NNN.html  (14 статей — исходники контента),
          site/deploy/tags-data.js        (реестр тегов: описания),
          этапы 00–06                     (список разделов),
  и пишет tools/k2-import-data.json — его потом читает tools/k2-import.php.

Запуск: python3 tools/k2-build-import.py   (никаких зависимостей, только stdlib)
"""
import json
import re
import sys
from pathlib import Path

ROOT = Path(__file__).resolve().parent.parent
DEP = ROOT / 'site' / 'deploy'
OUT = ROOT / 'tools' / 'k2-import-data.json'

STAGES = [
    ('00-start', 'Start', 0), ('01-linux', 'Linux', 1), ('02-git-ci', 'Git & CI', 2),
    ('03-docker', 'Docker', 3), ('04-iac', 'IaC', 4), ('05-kubernetes', 'Kubernetes', 5),
    ('06-production', 'Production', 6),
]


def parse_article(f: Path, lang: str = 'ru') -> dict:
    code = f.stem.replace('atlas-', '')
    s = f.read_text(encoding='utf-8')

    m = re.search(r'<div class="k2-format"[^>]*>(.*?)</div>', s, re.S)
    kind = 'journal' if (m and ('Бортовой журнал' in m.group(1) or "Ship's Log" in m.group(1))) else 'atlas'
    rm = re.search(r'<div class="k2-format"[^>]*data-rubric="([a-z]+)"', s)   # рубрика журнала (spin/core/alert/check/orbit)
    rubric = rm.group(1) if (rm and kind == 'journal') else ''

    h1 = re.sub(r'<[^>]+>', '', re.search(r'<h1>(.*?)</h1>', s, re.S).group(1)).strip()
    title = h1.split(' — ', 1)[1].strip() if ' — ' in h1 else h1

    lede = re.search(r'<p class="k2-lede">(.*?)</p>', s, re.S)
    lede = lede.group(1).strip() if lede else ''

    mi = s.index('<div class="k2-meta">')
    mj = s.index('</div>', mi) + len('</div>')
    meta = s[mi:mj]

    read = re.search(r'<span class="k2-meta-info">(.*?)</span>', meta)
    read = read.group(1).strip() if read else ''
    level = re.search(r'k2-meta-status-level[^>]*>.*?</i>(.*?)</span>', meta, re.S)
    level = level.group(1).strip() if level else ''
    verified = 'k2-meta-status-done' in meta
    tags = re.findall(r'class="k2-hashtag" href="tag\.html\?tag=([a-z0-9-]+)"', meta)

    k = s.index('<p class="k2-tags-row">')
    content = s[mj:k].strip()
    if content.startswith('<main'):
        content = content.split('>', 1)[1]

    return dict(code=code, kind=kind, title=title, lede=lede, read=read,
                level=level, verified=verified, tags=tags, stage=code[:2], content=content, lang=lang, rubric=rubric)


def parse_registry() -> dict:
    td = (DEP / 'tags-data.js').read_text(encoding='utf-8')
    reg = {}
    for m in re.finditer(r'\n    ([a-z0-9-]+):\s*\{\s*title:\s*"([^"]*)",\s*desc:\s*"([^"]*)"\s*\}', td):
        reg[m.group(1)] = {'title': m.group(2), 'desc': m.group(3)}
    return reg


def main() -> int:
    files = sorted(DEP.glob('atlas-??-???.html'))
    if not files:
        print('нет файлов site/deploy/atlas-*.html', file=sys.stderr)
        return 1
    arts = [parse_article(f) for f in files]
    en_dir = DEP / 'en'
    en_files = sorted(en_dir.glob('atlas-??-???.html')) if en_dir.is_dir() else []
    arts += [parse_article(f, 'en') for f in en_files]
    data = {'articles': arts, 'registry': parse_registry(), 'stages': STAGES}
    OUT.write_text(json.dumps(data, ensure_ascii=False), encoding='utf-8')
    ru_n = sum(1 for a in arts if a.get('lang') == 'ru')
    print(f'k2-build-import.py: статей {len(arts)} (ru {ru_n}, en {len(arts)-ru_n}), тегов {len(data["registry"])} → {OUT.name}')
    return 0


if __name__ == '__main__':
    sys.exit(main())
