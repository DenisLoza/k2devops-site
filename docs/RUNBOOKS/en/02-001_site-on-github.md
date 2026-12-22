# 02-001 — Your site on GitHub: a public repository without secrets

**Status:** checked · **Checked:** 22.12.2026 · **Time:** ~8 min

## Why you need this

Git is a program that remembers the history of a project: what changed, when and why — and lets you bring any earlier version back. GitHub is the place where that history lives on the internet, visible to others.

Why your site needs it:

- **History instead of "final-2-new-version".** Every change is a separate commit with a clear message; mistakes are visible and can be rolled back with one command.
- **A portfolio.** A public repository shows an employer the real thing: dates, commits, code and a README. That beats any "I know Git" in a CV.
- **Proper deployment.** Once the code is on GitHub, only the changed files need to travel to the server — no more "delete everything and upload it again".

"Is it safe to put my site out there?" It was public before: any visitor can see its HTML, CSS, JS and texts. The dangerous part is not the files — it is **secrets**: passwords, keys, tokens and the server address, the things that open a door. Check for them once before the first commit — and then relax.

## What you will need

- git (check with `git --version`);
- a terminal — WSL, Linux or macOS;
- a GitHub account;
- the site folder: theme, page sources, scripts;
- 30 minutes.

## Step 1. Decide what goes into the repository

| Goes in | Stays out |
|---|---|
| the site theme: PHP templates, CSS, JS, fonts, images | passwords, keys, tokens, `.env`, `wp-config.php` |
| article sources, the tag registry | database dumps and backups (`*.sql`, `*.sql.gz`) |
| build and deploy scripts | logins and real server addresses |
| site documentation and a README | personal notes, study materials, archives |

## Step 2. Check for secrets — before the first commit

git remembers everything: a file that got into a commit stays in history forever — even if you delete it and commit the deletion later. So the check is done **before** `git init`.

Search the site folder for keys, passwords, tokens and addresses:

```bash
grep -rnE "BEGIN [A-Z ]*PRIVATE KEY|password[[:space:]]*=|ghp_|AKIA|sk-" site tools
grep -rnE "([0-9]{1,3}\.){3}[0-9]{1,3}" site tools
```

The first command looks for keys and passwords/tokens, the second one for IP addresses. Look at what it finds: documentation addresses from examples (like `203.0.113.10` in this article) are fine; the real server address is not.

Also look with your own eyes at: `wp-config.php` (database password), `.env`, `*.sql` and `*.sql.gz`, backup folders, personal notes. Everything found goes either into `.gitignore` or gets replaced with a placeholder: `LOGIN@SERVER-ADDRESS`, `SERVER-ADDRESS`.

## Step 3. `.gitignore` — the list of what does not go

A `.gitignore` file in the project root. The minimum:

```gitignore
.env
wp-config.php
*.sql
*.sql.gz
backups/
*.pem
*.key
__pycache__/
.DS_Store
```

If your project folder holds more than the site (study notes, drafts, archive) — it is easier the other way round, a whitelist: ignore everything and allow only what you need:

```gitignore
/*
!README.md
!.gitignore
!site/
!docs/
!tools/
```

That way extra files physically cannot get into a commit, even if you forget and hit `git add -A`.

## Step 4. The first commit

```bash
cd ~/site
git init -b main
git config user.name "K2"
git config user.email "k2@users.noreply.github.com"
git add .
git status
git commit -m "chore: initial commit — site"
```

- `git init -b main` — create the repository and call the main branch `main`;
- `git config` — the author's name and email for this repository only; the `users.noreply.github.com` address keeps your personal email out of the history;
- `git add .` — stage the changes; `git status` shows exactly what is about to go in. **This is the stop-check moment**: an extra file is caught right here, and cannot be pulled out of history later;
- `git commit -m "…"` — save the snapshot.

Write the message like a human. A short prefix helps: `feat:` — something new, `fix:` — a fix, `docs:` — documentation, `chore:` — housekeeping. A month later the history reads like a diary, not "update1, update2".

`git log --oneline` — the last commit is there.

## Step 5. An access key: a deploy key

Pushing to GitHub goes over SSH. Create a dedicated key for this repository only:

```bash
ssh-keygen -t ed25519 -f ~/.ssh/id_ed25519_site -N "" -C "site-deploy"
cat ~/.ssh/id_ed25519_site.pub
```

`-N ""` — no passphrase (a key for automation), `-f` — its own file name so other keys are untouched. The output of `cat` is one line — the public key (never show the private file `id_ed25519_site` to anyone).

Then in the browser: create an **empty** public repository on GitHub (no README, no .gitignore), then inside it Settings → Deploy keys → Add deploy key → paste the key line → tick **Allow write access** → Add key.

A deploy key is good because it works for one repository only: even a leaked key does not open your other repositories, and revoking it is one button.

To make git pick the right key for GitHub, add this to `~/.ssh/config`:

```ssh_config
Host github.com
    IdentityFile ~/.ssh/id_ed25519_site
    IdentitiesOnly yes
```

Without this block `git push` may answer `Permission denied (publickey)`: git uses the default key and does not know about the right one.

## Step 6. Connect the repository and push

```bash
git remote add origin git@github.com:k2dev/k2devops-site.git
git push -u origin main
```

`git remote add origin` — "a remote copy of the repository lives at this address"; `git push -u origin main` — send the `main` branch there and remember the link. The address is your login and the repository name.

## Step 7. If real data stays in your working folder

Sometimes the working folder contains things that must never reach a public repository (logins, server addresses, internal notes). Then you keep **two copies**:

- **working** — as is, with real data; edit here;
- **public** — a separate folder with a git repository: only site files are copied there, sanitised and checked.

The update goes step by step: edit in the working copy → copy to the public one (only the needed folders) → replace real values with placeholders → run the check from step 2 → `git add`, `git commit`, `git push`. A bit longer, but the working copy stays intact and no secrets leak.

## How to check that everything worked

```bash
git log --oneline
git ls-files | wc -l
ssh -T git@github.com
curl -s https://api.github.com/repos/k2dev/k2devops-site | grep '"private"'
```

- `git log --oneline` — the commit with your message;
- `git ls-files` — the list of files in the repository; `| wc -l` — how many. Run your eyes over it: no `wp-config.php`, no `.sql`, no notes;
- `ssh -T git@github.com` → `Hi k2dev/k2devops-site! You've successfully authenticated…` — your repository, so the key is wired up correctly;
- the API response → `"private": false` — the repository is public.

Finally, open the repository in a browser — the README, files and commit history should all be there.

## Rollback

- Remove the repository from GitHub: Settings → Danger Zone → Delete this repository (irreversible).
- Remove git locally: `rm -rf .git` — the repository is gone, the files stay.
- **If a secret has already got into a commit:** neutralise it first — change the password, revoke the key, reissue the token; only then clean up the history. A secret that has been out in the open is considered compromised.

## What I learned

- The secret check is done once, before the first commit. After that, history is not rewritten, and a secret inside it is treated as leaked.
- A public repository is a shop window and the basis for deployment; the only things to fear in it are secrets and personal data.
- A deploy key for one repository is least privilege: one key is enough to push, and revoking it takes one button.
- `Permission denied (publickey)` almost always means the right key is simply not listed in `~/.ssh/config`.
