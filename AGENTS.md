# AGENTS.md

## Overview
Anonymous, database-less voting system (plain PHP 8+, Twig 3, Composer, UIkit frontend). Deploy by copying all files into a web root (README) or via `Dockerfile` (`php:8-apache` + `composer install`).

## Entry points (repo root)
- `index.php` – home page.
- `create-vote.php` – GET: form with random 4-digit PIN; POST (`type`, `description`, `pin`): creates the vote, redirects to `vote.php?pin=...`.
- `vote.php` – GET `?pin=`: voting form (errors if vote missing or session already voted); POST `votedata`: appends vote, redirects to `results.php?pin=...`.
- `results.php` – GET `?pin=`: results.
- `pull.php` – DANGEROUS and web-reachable: runs `git reset --hard HEAD && git pull` via `shell_exec`. Never request it.

## Votes
- Types: `grade` (int), `binary` (bool; `"NULL"` = abstention), `text` — see `append_vote()` in `util.php`.
- Stored as JSON at `sys_get_temp_dir()/<pin>.json`, written with `LOCK_EX` + `chmod 0600`. Entry fields: `time`, `ip` (sha1 of REMOTE_ADDR), `session-id`, `contents`. One vote per PHP session (`has_voted()`).

## Setup & checks
- `composer install` (only runtime deps: `twig/twig`, `uikit/uikit`; no `require-dev`, so `--no-dev` changes nothing).
- No test suite. CI: `linter.yml` (Super Linter, changed files only), `php.yml` (`composer validate --strict` + install), `docker-image.yml` (docker build). Dependabot updates composer/actions daily.
- Psalm is NOT installed: `psalm.xml` exists (errorLevel 5) but Psalm is not in `composer.json`/`composer.lock`, and `psalm.xml` references a `footer.php` that no longer exists. Don't assume `vendor/bin/psalm` works.

## Gotchas
- HTTPS is mandatory in production (README "Sicherheit") — PINs and votes must not travel in plaintext.
- `vendor/` (incl. UIkit assets served from `/vendor/uikit/...`) and the Twig cache dir `.cache/` must be present and writable in the deployed web root; both are gitignored.