#!/usr/bin/env bash
# End-to-end smoke test: boots the app with PHP's built-in server in an
# isolated temporary directory and walks the full create -> vote -> results
# flow, exactly like a browser would.
#
# Usage: ./tests/e2e.sh [port]      (default port: 8123)
set -euo pipefail

ROOT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")/.." && pwd)"
PORT="${1:-8123}"
BASE="http://127.0.0.1:${PORT}"

if [ ! -d "${ROOT_DIR}/vendor" ]; then
  echo "vendor/ missing - run 'composer install' first" >&2
  exit 1
fi

WORK_DIR="$(mktemp -d)"
COOKIE_JAR="${WORK_DIR}/cookies.txt"
STORAGE_DIR="${WORK_DIR}/votes"
mkdir -p "${STORAGE_DIR}"

export WAHL_STORAGE_DIR="${STORAGE_DIR}"
export WAHL_TWIG_CACHE="${WORK_DIR}/twig-cache"
export WAHL_APP_ENV=dev
# The test server speaks plain HTTP, so the Secure cookie attribute must be off.
export WAHL_SECURE_COOKIES=0

php -S "127.0.0.1:${PORT}" -t "${ROOT_DIR}" "${ROOT_DIR}/tests/e2e-router.php" \
  >"${WORK_DIR}/server.log" 2>&1 &
SERVER_PID=$!
trap 'kill "${SERVER_PID}" 2>/dev/null || true; rm -rf "${WORK_DIR}"' EXIT

for _ in $(seq 1 50); do
  if curl -fsS -o /dev/null "${BASE}/"; then break; fi
  sleep 0.1
done

fail() { echo "FAIL: $*" >&2; echo "--- server log ---" >&2; tail -20 "${WORK_DIR}/server.log" >&2; exit 1; }

# 1. Home page renders.
curl -fsS -o /dev/null "${BASE}/" || fail "home page"

# 2. Create-vote form renders with a PIN.
CREATE_HTML="$(curl -fsS -c "${COOKIE_JAR}" "${BASE}/create-vote.php")" || fail "create-vote form"
PIN="$(printf '%s' "${CREATE_HTML}" | grep -oE 'name="pin" value="[0-9]{4}"' | grep -oE '[0-9]{4}' | head -1)"
[ -n "${PIN}" ] || fail "no pin in create form"
CSRF="$(printf '%s' "${CREATE_HTML}" | grep -oE 'name="csrf" value="[^"]+"' | sed 's/.*value="//; s/"$//' | head -1)"
echo "pin=${PIN}"

# 3. Create a binary vote.
curl -fsS -o /dev/null -b "${COOKIE_JAR}" -c "${COOKIE_JAR}" \
  -d "pin=${PIN}&description=E2E%20Wahl&type=binary&csrf=${CSRF}" \
  "${BASE}/create-vote.php" || fail "create vote"

# 4. Vote page renders and shows the description.
VOTE_HTML="$(curl -fsS -b "${COOKIE_JAR}" "${BASE}/vote.php?pin=${PIN}")" || fail "vote page"
printf '%s' "${VOTE_HTML}" | grep -q "E2E Wahl" || fail "vote page missing description"

# 5. Cast a vote.
VOTE_CSRF="$(printf '%s' "${VOTE_HTML}" | grep -oE 'name="csrf" value="[^"]+"' | sed 's/.*value="//; s/"$//' | head -1)"
curl -fsS -o /dev/null -b "${COOKIE_JAR}" -c "${COOKIE_JAR}" \
  -d "votedata=1&csrf=${VOTE_CSRF}" "${BASE}/vote.php?pin=${PIN}" || fail "cast vote"

# 6. Results show the vote and the majority.
RESULTS_HTML="$(curl -fsS -b "${COOKIE_JAR}" "${BASE}/results.php?pin=${PIN}")" || fail "results page"
printf '%s' "${RESULTS_HTML}" | grep -q "Dafür" || fail "results missing tally"

# 7. Voting again is refused.
curl -sS -b "${COOKIE_JAR}" "${BASE}/vote.php?pin=${PIN}" | grep -qiE "bereits|Schon" || fail "double vote not blocked"

# 8. Unknown PIN yields a 404.
STATUS="$(curl -s -o /dev/null -w '%{http_code}' "${BASE}/vote.php?pin=0000")"
[ "${STATUS}" = "404" ] || fail "unknown pin should be 404, got ${STATUS}"

# 9. Path traversal is rejected.
STATUS="$(curl -s -o /dev/null -w '%{http_code}' "${BASE}/vote.php?pin=../../etc/passwd")"
[ "${STATUS}" = "400" ] || fail "traversal pin should be 400, got ${STATUS}"

# 10. POST without CSRF token is rejected.
STATUS="$(curl -s -o /dev/null -w '%{http_code}' -b "${COOKIE_JAR}" \
  -d "pin=1111&description=x&type=grade" "${BASE}/create-vote.php")"
[ "${STATUS}" = "400" ] || fail "missing csrf should be 400, got ${STATUS}"

# 11. Votes are only created with a valid CSRF token.
[ ! -f "${STORAGE_DIR}/1111.json" ] || fail "vote created without csrf token"

# 12. The stored file is private and valid JSON.
MODE="$(stat -c '%a' "${STORAGE_DIR}/${PIN}.json")"
[ "${MODE}" = "600" ] || fail "expected mode 600, got ${MODE}"
php -r 'exit(json_decode(file_get_contents($argv[1]), true) === null ? 1 : 0);' "${STORAGE_DIR}/${PIN}.json" \
  || fail "stored vote is not valid JSON"

# 13. A malformed UTF-8 description is rejected as bad input, not a server error.
STATUS="$(curl -s -o /dev/null -w '%{http_code}' -b "${COOKIE_JAR}" \
  --data-binary "pin=9901&description=%C3&type=grade&csrf=${CSRF}" "${BASE}/create-vote.php")"
[ "${STATUS}" = "400" ] || fail "malformed utf-8 should be 400, got ${STATUS}"
[ ! -f "${STORAGE_DIR}/9901.json" ] || fail "malformed utf-8 created a vote file"

# 14. Caches must not store pages: they carry ballots and CSRF tokens.
HEADERS="$(curl -fsSI -b "${COOKIE_JAR}" "${BASE}/results.php?pin=${PIN}")"
printf '%s' "${HEADERS}" | grep -qi '^cache-control: no-store' || fail "missing Cache-Control: no-store"
printf '%s' "${HEADERS}" | grep -qi "^content-security-policy: .*base-uri 'none'" || fail "CSP missing base-uri"

# 15. Purge --dry-run reports without deleting.
DRY="$(WAHL_RETENTION_DAYS=7 php "${ROOT_DIR}/bin/purge.php" --dry-run)" || fail "purge dry run failed"
printf '%s' "${DRY}" | grep -q 'DRY-RUN' || fail "unexpected dry run output: ${DRY}"
[ -f "${STORAGE_DIR}/${PIN}.json" ] || fail "dry run deleted a vote"

# 16. The real purge keeps fresh votes and leaves the lock and hash key alone.
PURGE="$(WAHL_RETENTION_DAYS=7 php "${ROOT_DIR}/bin/purge.php")" || fail "purge run failed"
printf '%s' "${PURGE}" | grep -qi 'no votes' || fail "unexpected purge output: ${PURGE}"
[ -f "${STORAGE_DIR}/${PIN}.json" ] || fail "purge deleted a fresh vote"
[ -f "${STORAGE_DIR}/.lock" ] || fail "purge deleted the storage lock"
[ -f "${STORAGE_DIR}/.hash-key" ] || fail "purge deleted the hash key"

# 17. The other vote types work end to end, each with its own session.
run_vote_flow() {
  local type="$1" ballot="$2" needle="$3"
  local jar html pin csrf
  jar="$(mktemp "${WORK_DIR}/cookies.XXXXXX")"
  html="$(curl -fsS -c "${jar}" "${BASE}/create-vote.php")" || fail "create form (${type})"
  pin="$(printf '%s' "${html}" | grep -oE 'name="pin" value="[0-9]{4}"' | grep -oE '[0-9]{4}' | head -1)"
  csrf="$(printf '%s' "${html}" | grep -oE 'name="csrf" value="[^"]+"' | sed 's/.*value="//; s/"$//' | head -1)"
  curl -fsS -o /dev/null -b "${jar}" -c "${jar}" \
    -d "pin=${pin}&description=E2E%20${type}&type=${type}&csrf=${csrf}" \
    "${BASE}/create-vote.php" || fail "create vote (${type})"
  html="$(curl -fsS -b "${jar}" "${BASE}/vote.php?pin=${pin}")" || fail "vote page (${type})"
  csrf="$(printf '%s' "${html}" | grep -oE 'name="csrf" value="[^"]+"' | sed 's/.*value="//; s/"$//' | head -1)"
  curl -fsS -o /dev/null -b "${jar}" -c "${jar}" \
    -d "votedata=${ballot}&csrf=${csrf}" "${BASE}/vote.php?pin=${pin}" || fail "cast vote (${type})"
  if ! curl -fsS -b "${jar}" "${BASE}/results.php?pin=${pin}" | grep -q "${needle}"; then
    fail "results missing '${needle}' (${type})"
  fi
}

run_vote_flow grade 5 "Durchschnittsnote"
run_vote_flow text "E2E%20Textstimme" "E2E Textstimme"

echo "OK: end-to-end flow passed (pin ${PIN})"
