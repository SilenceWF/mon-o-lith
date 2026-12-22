#!/usr/bin/env bash
# Checks over HTTP that a running demo (the demo image, or `docker/demo-entrypoint.sh`) really works:
# the sign-in page opens, the administrator can sign in, the sample company is there, and the main pages open.
#
#   scripts/smoke-demo.sh [base-url] [seconds-to-wait]        default: http://127.0.0.1:8000 and 120
set -euo pipefail

BASE="${1:-http://127.0.0.1:8000}"
WAIT="${2:-120}"
JAR="$(mktemp)"
trap 'rm -f "$JAR"' EXIT
fail() { echo "smoke-demo: $*" >&2; exit 1; }

echo "waiting for $BASE ..."
for _ in $(seq 1 "$WAIT"); do
    curl -fsS -o /dev/null "$BASE/login" 2>/dev/null && break
    sleep 1
done
curl -fsS -o /dev/null "$BASE/login" || fail "the sign-in page does not open"

TOKEN="$(curl -fsS -c "$JAR" "$BASE/login" | sed -n 's/.*name="_token" value="\([^"]*\)".*/\1/p' | head -n 1)"
[ -n "$TOKEN" ] || fail "no form token on the sign-in page"
HOME_PAGE="$(curl -fsS -b "$JAR" -c "$JAR" -L --data-urlencode "_token=$TOKEN" --data-urlencode "email=admin@helios-foods.example" --data-urlencode "password=password" "$BASE/login")"
grep -q "Welcome to the demo\|Καλώς ήρθατε στο demo" <<<"$HOME_PAGE" || fail "signed in, but the demo banner is not on the home page"
echo "signed in as the demo administrator"

for path in /rooms /visitors/desk /onboarding /people /admin /admin/onboarding; do
    code="$(curl -sS -o /dev/null -w '%{http_code}' -b "$JAR" "$BASE$path")"
    [ "$code" = "200" ] || fail "$path answered $code"
    echo "  $path 200"
done
echo "the demo works"
