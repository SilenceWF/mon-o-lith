#!/usr/bin/env bash
# Checks over HTTP that a running demo (the demo image, or `docker/demo-entrypoint.sh`) really works:
# the sign-in page opens, the administrator can sign in, the sample company is there, and the main pages open.
#
#   scripts/smoke-demo.sh [base-url] [seconds-to-wait]        default: http://localhost:8000 and 120
# Use the address the demo was told about (APP_URL, default http://localhost:8000): after signing in the Hub redirects to it,
# and a cookie for 127.0.0.1 is not sent to localhost.
set -euo pipefail

BASE="${1:-http://localhost:8000}"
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
PAGE_FILE="$(mktemp)"
trap 'rm -f "$JAR" "$PAGE_FILE"' EXIT
FINAL_URL="$(curl -fsS -b "$JAR" -c "$JAR" -L -o "$PAGE_FILE" -w '%{url_effective}' --data-urlencode "_token=$TOKEN" --data-urlencode "email=admin@helios-foods.example" --data-urlencode "password=password" "$BASE/login")"
if ! grep -q "Welcome to the demo\|Καλώς ήρθατε στο demo" "$PAGE_FILE"; then
    echo "smoke-demo: signed in, but the demo banner is not on the page at $FINAL_URL" >&2
    echo "  title: $(sed -n 's/.*<title>\(.*\)<\/title>.*/\1/p' "$PAGE_FILE" | head -n 1)" >&2
    grep -o 'role="alert"[^<]*<[^<]*\|These credentials[^<]*\|does not match[^<]*\|Page Expired[^<]*' "$PAGE_FILE" | head -n 5 >&2 || true
    exit 1
fi
echo "signed in as the demo administrator"

for path in /rooms /visitors/desk /onboarding /people /admin /admin/onboarding; do
    code="$(curl -sS -o /dev/null -w '%{http_code}' -b "$JAR" "$BASE$path")"
    [ "$code" = "200" ] || fail "$path answered $code"
    echo "  $path 200"
done
echo "the demo works"
