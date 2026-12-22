#!/usr/bin/env bash
# Builds the release zip of the Hub: everything a server needs, so that nobody has to run Composer or Node to install it.
#
#   scripts/build-release.sh [output-folder] [--verify]
#
# Makes   <output-folder>/mon-o-lith-<version>.zip   and   <output-folder>/mon-o-lith-<version>.zip.sha256   (default folder: dist).
# The version is the newest numbered heading of CHANGELOG.md. Only files that are in git go in (so a company pack of yours
# never does), plus vendor/ (Composer, without the development tools) and public/build (the built CSS and JavaScript).
# --verify unpacks the zip, migrates a throw-away database and sets up the demo company, to prove that it runs.
# Needs: git, php 8.3, composer, node + npm, zip. Run it from a clean checkout of the commit you want to release.
set -euo pipefail

cd "$(dirname "$0")/.."
ROOT="$(pwd)"
OUT="dist"
VERIFY=0
for arg in "$@"; do
    case "$arg" in
        --verify) VERIFY=1 ;;
        *) OUT="$arg" ;;
    esac
done
die() { echo "build-release: $*" >&2; exit 1; }
for tool in git php composer node npm zip; do
    command -v "$tool" >/dev/null 2>&1 || die "'$tool' is needed and was not found."
done

VERSION="$(sed -n 's/^## \([0-9][0-9]*\.[0-9][0-9]*\.[0-9][0-9]*\).*/\1/p' CHANGELOG.md | head -n 1)"
[ -n "$VERSION" ] || die "no numbered version heading (## 0.1.0) in CHANGELOG.md"
if [ -z "${ALLOW_DIRTY:-}" ] && [ -n "$(git status --porcelain --untracked-files=no)" ]; then
    die "there are uncommitted changes: release from a clean checkout (or set ALLOW_DIRTY=1 to try it out)."
fi
COMMIT="$(git rev-parse --short=12 HEAD)"
NAME="mon-o-lith-$VERSION"

mkdir -p "$OUT"
OUT="$(cd "$OUT" && pwd)"
STAGE="$(mktemp -d)"
trap 'rm -rf "$STAGE"' EXIT
mkdir -p "$STAGE/$NAME"

echo "==> $NAME ($COMMIT): copying what is in git"
# The tests and the CI files are for the people who build the Hub, not for the people who run it.
git ls-files -z -- . ':!tests' ':!.github' ':!phpunit.xml' | tar --null -T - -cf - | tar -xf - -C "$STAGE/$NAME"

cd "$STAGE/$NAME"
echo "==> PHP libraries (without the development tools)"
composer install --no-dev --prefer-dist --optimize-autoloader --no-interaction --quiet
# Some setups fetch libraries from source (a whole git history each): only what runs belongs in the zip.
find vendor -maxdepth 3 -type d \( -name .git -o -name .github \) -prune -exec rm -rf {} +
find vendor -mindepth 3 -maxdepth 3 -type d \( -iname tests -o -iname test \) -prune -exec rm -rf {} +
echo "==> built CSS and JavaScript"
npm ci --ignore-scripts --silent
npm run build --silent
rm -rf node_modules bootstrap/cache/*.php
printf 'mon-o-lith %s\ncommit %s\nbuilt %s\n' "$VERSION" "$COMMIT" "$(date -u +%Y-%m-%dT%H:%M:%SZ)" > RELEASE.txt

echo "==> zip"
cd "$STAGE"
rm -f "$OUT/$NAME.zip" "$OUT/$NAME.zip.sha256"
zip -qr -X "$OUT/$NAME.zip" "$NAME"
cd "$OUT"
if command -v sha256sum >/dev/null 2>&1; then sha256sum "$NAME.zip" > "$NAME.zip.sha256"; else shasum -a 256 "$NAME.zip" > "$NAME.zip.sha256"; fi

if [ "$VERIFY" = "1" ]; then
    echo "==> verifying the zip"
    CHECK="$(mktemp -d)"
    trap 'rm -rf "$STAGE" "$CHECK"' EXIT
    unzip -q "$OUT/$NAME.zip" -d "$CHECK"
    cd "$CHECK/$NAME"
    cp .env.example .env
    php artisan key:generate --force --quiet
    touch database/database.sqlite
    php artisan migrate --force --quiet
    php artisan hub:demo --locale=en --sample >/dev/null
    php artisan route:list --quiet >/dev/null
    [ -f public/build/manifest.json ] || die "the built assets are missing from the zip"
    [ ! -d tests ] || die "tests must not be in the zip"
    [ ! -d packs/acme ] || die "a company pack leaked into the zip"
    echo "    runs: migrated, the demo company installed, routes load"
fi

echo
echo "Made $OUT/$NAME.zip ($(du -h "$OUT/$NAME.zip" | cut -f1))"
cat "$OUT/$NAME.zip.sha256"
