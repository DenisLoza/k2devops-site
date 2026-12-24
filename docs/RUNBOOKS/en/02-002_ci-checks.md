# 02-002 — CI for a site: checks that catch mistakes before you publish

**Status:** verified · **Verified:** 22.12.2026 — the whole path was walked on the real site repository: 7 checks, the first run went red (and that was useful), the second one was green in 13 seconds.

## Why you need this

Imagine: you tweaked some code on your site, made a commit and pushed. An hour later it turns out a semicolon is missing in one file — the page shows a blank screen. Or worse: a file with a server password has been pushed to a public repository.

**CI** (Continuous Integration) is a robot that runs checks on a separate machine after every push and tells you "all good" or "broken right here". The robot runs on GitHub's servers (GitHub Actions), your computer stays off, and for public repositories these minutes are free.

The key idea: **one check — one real pain of yours**. Don't add a check "just in case": if it would never fail, you don't need it.

## What we will check

Seven fast checks that together take seconds. Here they are, with the pain each one heals:

| Check | Catches | Pain |
|---|---|---|
| PHP syntax | syntax errors in `.php` | "blank screen" after a theme edit |
| Bash syntax | errors in `tools/*.sh` scripts | deploy script died halfway |
| Python syntax | errors in `tools/*.py` | content import didn't start |
| JSON invariants | broken import data: missing articles, unknown tags | half of the site didn't update after import |
| Secret scan | passwords, tokens, keys, real IPs, personal paths | a secret leaked into the public repo |
| Publication boundary | files outside allowed folders | study or personal files made it into the public repo |
| HTML links | links to pages that don't exist | a reader clicks and gets a 404 |

## What you will need

- A site repository on GitHub with a `main` branch — public (if not yet, do [02-001](atlas-02-001.html) first).
- The right to `git push` to `main`.
- 15 minutes. Python 3 on your computer also helps so you can run the checks locally before pushing (commands at the end).

## Step 1. Where CI lives and how it turns on

There is no separate dashboard to configure. CI is a file `.github/workflows/ci.yml` at the root of the repository. As soon as the file appears in `main`, GitHub finds it and runs it on its own.

Create the folder `.github/workflows` at the repository root and put `ci.yml` in it, starting like this:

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

What is written here:

- `on` — when to run: after a push to `main`, on a pull request, and on a button click (Actions tab → Run workflow). The button is handy for debugging.
- `permissions: contents: read` — the robot only gets read access to the repository. Checks must not have the right to write code.
- `jobs.checks` — one "worker" named Checks. `runs-on: ubuntu-latest` — a clean Ubuntu machine created for the run and gone afterwards.
- `timeout-minutes: 5` — if something hangs, GitHub kills the run after 5 minutes, not hours.
- `actions/checkout@v4` — the first step: download your repository onto that machine. All further checks work with files locally. It is the only third-party action we need.

Then we add steps `- name: … run: …` to this file.

## Step 2. Check syntax: PHP, Bash, Python

The simplest and the most frequent. PHP has a built-in command `php -l` (lint): it does not run the file, it just reads it and tells whether there is a syntax error. PHP is already installed on the GitHub machine.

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

`find … -print0` and `while read -d ''` are just a safe way to loop over all `.php` files in `site` and `tools` (paths with spaces won't break the loop). `set -e` and `php -l` return a non-zero code on the first error — the step turns red and the run stops.

The same for Bash and Python:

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

`bash -n` checks the script without executing it. `compile()` does the same for Python and leaves no junk files behind (unlike `py_compile`).

## Step 3. Check the site data (JSON invariants)

This is "our own" check. The site keeps articles in `tools/k2-import-data.json`, and an import script then lays them out in WordPress. If something in the JSON drifts — for example, an article lost its English translation or a tag was renamed but not added to the registry — the import succeeds while the site silently shows incomplete content.

Here is what matters to check:

- the JSON parses at all;
- every article has `code`, `lang`, `title`, `content`, `kind`, `tags` filled;
- `lang` is only `ru` or `en`, `kind` is only `atlas` or `journal`;
- every code (`02-002`, `01-001` …) has exactly two versions: Russian and English;
- every tag exists in the tag registry.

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

If something is wrong, the run log has the exact list: which code, which field. Not "the site broke" but "`02-002`: tag `ci` is not in the registry".

## Step 4. Scan for secrets and personal data

A public repository is a shop window. Passwords, private keys, tokens, real server IP addresses, logins and home paths like `/home/name` must never get in. It's not only about leaks: a real IP in an article is a gift to scanners.

The check is a list of regular expressions, each with a name so the log says what was found:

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

Two tricks from this code:

- **List of allowed IPs.** Real server IPs are not in the pattern, while "home" networks (192.168.x, 10.x) and documentation addresses from the standard (203.0.113.x etc.) are skipped. Write examples in articles only with those — then the check won't complain about honest examples.
- **Scan only tracked files:** `git ls-files`. No need to read `.git`, images and everything else.

One more rule that cost me (the story is below): **the CI file itself must not contain personal paths literally.** If a check needs to look for a home path, build it from parts in code — `'/home/' + 'k2'` — so the string never sits in the file whole. Otherwise CI will find itself.

## Step 5. Publication boundary: what may be published at all

The most underrated check. The public repository should contain only the site and documentation folders. A working file added by accident, a note with personal things, a study assignment draft — all of it leaves with one `git push`, and removing it afterwards means rewriting history.

The easiest is a whitelist: files only from allowed top-level folders.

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

Need a new folder — add it to `ALLOWED_TOP` on purpose. The check won't let you do it by accident.

## Step 6. Check links in HTML

The trickiest check when the site is bilingual. Our Russian pages live in `site/deploy/`, English ones in `site/deploy/en/`, but paths inside English pages are the same as in root pages (`../brand/…`, `atlas.html`). If you check them "as is, from the current folder", you get hundreds of false "broken" links. The rule is simple: **pages in `en/` mirror the root, so their links are resolved from `site/deploy/`.**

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

What we skip: external links (`http://`, `https://`), anchors (`#…`), `mailto:`, `tel:`, `javascript:`, `data:`. What we check: all internal relative paths — the file or folder must exist.

## Step 7. Push and see the result

The file is ready — add it to Git, commit and push:

```bash
git add .github/workflows/ci.yml
git commit -m "ci: add GitHub Actions workflow"
git push
```

A few seconds later open the repository on GitHub → the **Actions** tab. A run will appear there: yellow dot — in progress, green check — all checks passed, red cross — something failed.

Click the run → job **Checks** → the failed step: you'll see a log with the exact error. That's the main thing about CI: not "something is wrong" but "this file, this line".

Right after the push we had two runs: the first red, the second green — more on that in the next section.

## Run the checks locally before pushing

Waiting 15 seconds is not long, but when checks grow, a local run saves nerves: the same steps from the YAML can be executed at home without pushing.

You need Python with the PyYAML library (on WSL it's available, for example in `python3.12`; if missing — `pip install pyyaml`). The script reads the YAML, pulls `run` from every step and executes it through bash:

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

Run it from the repository root. If every line is `OK` — you can push safely.

## What happened to me (the first run went red)

The very first push — and a red cross. The **Secret & privacy scan** step failed. The reason is funny and very real: in the regex inside `ci.yml` I looked for a home path and wrote it **literally**. CI scanned all the files — including `ci.yml` itself — and honestly found a personal path. It worked as intended, but on itself.

What I did:

1. Did not rewrite history (amend / force-push) — the repository is already published, and the "don't touch what's published" rule matters more than looks.
2. Made a second commit: in the regex I built the string from parts — `'/home/' + 'name'` — so it never sits in the file whole.
3. Pushed. The second run was green in 13 seconds.

The lesson: **a red run is not a reason to hide history; it's a reason to fix it and leave a trace.** The log shows both runs: one exposed the problem, the other proved it's fixed.

## CI badge in README

The repository has a status badge — nice, and you see at once that the checks are alive. Add this at the top of `README.md` (replace `USER/REPO` with yours):

```markdown
[![CI](https://github.com/USER/REPO/actions/workflows/ci.yml/badge.svg)](https://github.com/USER/REPO/actions/workflows/ci.yml)
```

The badge updates itself after every run: green — all good, red — check the Actions tab.

## How to check that everything works

Three ways, from simple to automatic:

1. **With your eyes:** GitHub → Actions → the latest run is green, 7 steps with check marks inside.
2. **API, nothing to install** (works for public repositories):

```bash
curl -s "https://api.github.com/repos/USER/REPO/actions/runs?per_page=3" | python3 -m json.tool | head -40
```

Look for `status: completed` and `conclusion: success`. If `conclusion: failure` — the same output has the run `id`, and the steps with results are at `.../runs/<id>/jobs`.

3. **A live test:** deliberately break something in a test branch (remove a semicolon in PHP), open a pull request and make sure the run goes red. If it went red — CI works. Then delete the branch.

## Rollback

If CI gets in the way or you need it gone — one command:

```bash
git rm .github/workflows/ci.yml
git commit -m "ci: disable workflow"
git push
```

Or in GitHub: Actions → CI → the "…" button on the right → **Disable workflow** (keeps the file, turns off runs). The run history stays in Actions.

## What I learned

- **CI is insurance, not decoration.** It runs by itself after every push, takes seconds, and stops mistakes from reaching the reader.
- **One check — one pain.** Seven small checks beat one huge one. Each can be explained in one phrase: what happens without it.
- **A check catches you too.** The secret scan caught my own personal path in my own file. That's not a bug, that's the job.
- **A red first run is normal.** Fixed by a new commit; published history is never rewritten.
- **Run locally before pushing.** Same YAML, same steps: all `OK` — push away.
- **The publication boundary is the cheapest protection from big trouble.** A folder whitelist in CI of 15 lines will one day save you from "oops, I committed something personal by accident".
