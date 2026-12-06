# AGENTS.md

## Overview
Anonymous, database-less voting system: plain PHP 8.1+ with Twig 3 and UIkit, Composer, no framework and no database. Votes are JSON files on disk. UI text is German; keep it that way.

## Layout
- `bootstrap.php` – front controller shared by every entry point: autoload, error display off, security headers, session cookie params, `session_start()`, builds `App\Application`.
- `index.php`, `create-vote.php`, `vote.php`, `results.php`, `vote-redirect.php` – thin controllers: parse request → `VotingService` → render or redirect. Business logic does **not** belong here.
- `src/` – PSR-4 `App\`: `Pin` (four digits, the only thing allowed near a file path), `VoteType` (enum, also does ballot parsing), `Vote`/`Ballot`/`VoteResults`, `VoteStore` (file I/O + locking), `VotingService` (use cases), `Hasher` (keyed pseudonymisation of IP/session), `Config` (env vars), `Http\*`, `View\TemplateRenderer`, `Exception\*` — `InvalidInputException` → 400 and `VoteNotFoundException` → 404 are the only expected failures (mapped in `Application::handle`); anything else becomes a 500.
- `templates/` – Twig; `base.html` loads UIkit from `/vendor/uikit/...`. No inline scripts or `javascript:` URLs — the CSP forbids them; site JS lives in `js/` as static files.
- `bin/purge.php` – optional manual cleanup deleting votes older than `WAHL_RETENTION_DAYS`; the normal lifecycle is PIN recycling (see invariants), nothing runs on a schedule.
- `tests/` – `tests/Unit` (PHPUnit), `tests/Integration` (multi-process `VoteStore` race regression via `proc_open`), `tests/e2e.sh` (curl flow against `php -S` via `tests/e2e-router.php`), `tests/deploy-smoke.sh` (the same flow against any live base URL; the deploy workflow runs it after rsync).

## Commands
```bash
composer install      # dev deps (PHPUnit 11, Psalm 6) are required for the checks
composer check        # Psalm (level 3) + PHPUnit — run before committing
composer test         # PHPUnit only (unit + integration suites)
composer psalm        # Psalm only
vendor/bin/phpunit --testsuite unit    # or: integration; --filter testCreateRefusesExistingPin for one test
./tests/e2e.sh        # full create -> vote -> results flow, isolated temp dirs (optional port arg, default 8123)
WAHL_SECURE_COOKIES=0 php -S localhost:8000 -t . tests/e2e-router.php   # manual local run
```
CI (`.github/workflows/php.yml`) runs `composer validate --strict`, install, Psalm, PHPUnit and `tests/e2e.sh` on the newest PHP, plus a `floor` job that installs `--no-dev` on PHP 8.1 and runs `tests/e2e.sh` there. After CI succeeds on `main`, `.github/workflows/deploy.yml` rsyncs the tree to shared hosting (`--delete` with excludes; `tests/`, `.cache/`, `var/`, `.htaccess` and `.well-known/acme-challenge/` never reach the server) and runs `tests/deploy-smoke.sh` against the live site.

## Invariants (do not break)
- **On-disk format is the API**: `<pin>.json` with `pin`, `description`, `type`, `votes[]` where each ballot has `time`, `ip` (keyed hash of the client address), `session-id` (keyed hash of the PHP session id), `contents`. Old vote files must keep loading; `contents` is a number/`true`/`false`/`null`/string depending on `type`.
- **No personal data in plaintext**: IP address and session id reach disk only through `App\Hasher` (HMAC-SHA256 with `WAHL_HASH_KEY`, or `.hash-key` in the storage dir; both must be ≥32 chars — the `Hasher` refuses shorter configured keys). Never log or store either raw, and never fall back to a bare `sha1()` — IPv4 space is brute-forceable. The key file must not be deleted (it would break double-vote detection for existing ballots).
- Vote types are exactly `grade` (1–5), `binary` (`1`, `0`, `NULL` = abstention), `text` (≤500 chars).
- **PIN recycling**: `VoteStore::create` decides inside the storage lock — a collision with a vote modified within the `WAHL_RETENTION_DAYS` window regenerates the PIN and re-checks; a collision with an older vote atomically overwrites the file. Never implement check-then-create across lock boundaries. There is deliberately no deletion promise in the UI.
- One ballot per PHP session, enforced inside the storage lock.
- **Every store access goes through `VoteStore`**, which serialises all readers and writers on a `.lock` sidecar in the storage dir (a dotfile — the purge glob only matches `*.json`, keep it that way); ballot writes are temp file + `rename()` + `chmod 0600`. Never `flock()` the data file itself: `rename()` swaps the inode out from under that lock and voters lose ballots (`tests/Integration` reproduces this).
- All POSTs require the CSRF token (`App\Http\Csrf`); PINs always go through `App\Pin::fromRequest()`. Unexpected exceptions must never escape `Application::handle()` — render the 500 page and `error_log()`. Every page sends `Cache-Control: no-store`; the session cookie gets `Secure` when `WAHL_SECURE_COOKIES=1`.

## Gotchas
- No static analysis without dev deps; `vendor/bin/psalm` only exists after a full `composer install` (not `--no-dev`).
- Twig's cache dir comes from `WAHL_TWIG_CACHE`; in `dev` (`WAHL_APP_ENV=dev`) `strict_variables` is on, so templates fail loudly on typos.
- The app must be served over HTTPS in production (`WAHL_SECURE_COOKIES=1` assumes it); only the e2e script and local `php -S` run without it.
- Redirects are **303** (`Response::redirect`), not 302 — assert 303 in curl-based tests.
- `.cache/`, `vendor/` and `var/` are gitignored; the Docker image sets `WAHL_STORAGE_DIR=/var/lib/wahlsystem` as a volume.
- **PHP version**: `require.php` is `>=8.1` (the runtime floor), but `composer.json` sets `config.platform.php` to the newest PHP and CI runs on the latest version. Dev dependencies (Psalm → symfony/console) need a recent PHP; after changing the pin, run `composer update --lock` so `composer install` keeps working on the CI image. Never run `composer update` with a platform older than CI, or the lock gets packages CI cannot install.
