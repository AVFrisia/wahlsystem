#!/usr/bin/env bash
# Post-deploy smoke test: walks the full create -> vote -> results flow
# against a live server, exactly like a browser would (same mechanics as
# tests/e2e.sh, but pointed at a real base URL over HTTPS).
#
# The test vote is NOT cleaned up here: it lives in the server's vote store,
# which is only reachable over SSH. The deploy workflow removes the vote file
# afterwards (see .github/workflows/deploy.yml); locally it stays behind in
# the configured WAHL_STORAGE_DIR.
#
# Usage: ./tests/deploy-smoke.sh <base-url>
set -euo pipefail

BASE="${1:?usage: deploy-smoke.sh <base-url>}"
BASE="${BASE%/}"

WORK_DIR="$(mktemp -d)"
COOKIE_JAR="${WORK_DIR}/cookies.txt"
trap 'rm -rf "${WORK_DIR}"' EXIT

fail() { echo "FAIL: $*" >&2; exit 1; }

extract() { # $1 = html, $2 = input name
  printf '%s' "$1" | grep -oE "name=\"$2\" value=\"[^\"]+\"" | sed 's/.*value="//; s/"$//' | head -1
}

# 1. Home page renders and must not be cacheable (it carries CSRF tokens).
STATUS="$(curl -sS --connect-timeout 10 -o /dev/null -w '%{http_code}' "${BASE}/")" \
  || fail "home page unreachable"
[ "${STATUS}" = "200" ] || fail "home page returned ${STATUS}"

HEADERS="$(curl -fsS -D - -o /dev/null "${BASE}/")" || fail "home page headers"
printf '%s' "${HEADERS}" | grep -qi '^cache-control: no-store' || fail "missing Cache-Control: no-store"
printf '%s' "${HEADERS}" | grep -qi '^content-security-policy: .*base-uri' || fail "CSP missing base-uri"

# 2. Create-vote form renders with a suggested PIN. A collision with an
#    existing vote is refused with 400 (never overwritten), so retrying with
#    the next suggestion is safe.
STATUS=""
for _ in 1 2 3 4 5; do
  CREATE_HTML="$(curl -fsS -c "${COOKIE_JAR}" "${BASE}/create-vote.php")" \
    || fail "create-vote form"
  PIN="$(extract "${CREATE_HTML}" pin)"
  CSRF="$(extract "${CREATE_HTML}" csrf)"
  [[ "${PIN}" =~ ^[0-9]{4}$ ]] || fail "no pin in create form"

  STATUS="$(curl -sS -o /dev/null -w '%{http_code}' -b "${COOKIE_JAR}" -c "${COOKIE_JAR}" \
    -d "pin=${PIN}&description=CI%20Deploy-Smoke-Test&type=binary&csrf=${CSRF}" \
    "${BASE}/create-vote.php")" || STATUS="000"
  [ "${STATUS}" = "303" ] && break
  echo "create returned ${STATUS} for pin ${PIN}, retrying with a new suggestion" >&2
done
[ "${STATUS}" = "303" ] || fail "could not create the test vote"

# Export the PIN as early as possible so the workflow can clean up even if a
# later step fails.
if [ -n "${GITHUB_ENV:-}" ]; then
  echo "SMOKE_PIN=${PIN}" >>"${GITHUB_ENV}"
fi
echo "smoke test vote: pin ${PIN}"

# 3. Vote page renders and shows the description.
VOTE_HTML="$(curl -fsS -b "${COOKIE_JAR}" "${BASE}/vote.php?pin=${PIN}")" \
  || fail "vote page"
printf '%s' "${VOTE_HTML}" | grep -q "CI Deploy-Smoke-Test" \
  || fail "vote page missing description"

# 4. Cast a ballot.
VOTE_CSRF="$(extract "${VOTE_HTML}" csrf)"
STATUS="$(curl -sS -o /dev/null -w '%{http_code}' -b "${COOKIE_JAR}" -c "${COOKIE_JAR}" \
  -d "votedata=1&csrf=${VOTE_CSRF}" "${BASE}/vote.php?pin=${PIN}")"
[ "${STATUS}" = "303" ] || fail "cast ballot returned ${STATUS}"

# 5. Results show the tally.
RESULTS_HTML="$(curl -fsS "${BASE}/results.php?pin=${PIN}")" || fail "results page"
printf '%s' "${RESULTS_HTML}" | grep -q "Dafür" || fail "results missing tally"

# 6. Voting again is refused (also proves the .hash-key flow works in prod).
STATUS="$(curl -sS -o /dev/null -w '%{http_code}' -b "${COOKIE_JAR}" \
  "${BASE}/vote.php?pin=${PIN}")"
[ "${STATUS}" = "409" ] || fail "double vote not blocked (got ${STATUS})"

# 7. Unknown PIN yields a 404 (validates routing on the real web server).
STATUS="$(curl -sS -o /dev/null -w '%{http_code}' "${BASE}/vote.php?pin=0000")"
[ "${STATUS}" = "404" ] || fail "unknown pin should be 404, got ${STATUS}"

echo "OK: created, voted and counted pin ${PIN} - remove ${PIN}.json from the vote store"
