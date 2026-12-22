#!/bin/sh
# "Try it in a minute": one container with SQLite and the fictional demo company (Helios Foods).
# Never for a real company: the demo people share a well-known password.
set -e
cd "${APP_DIR:-/var/www/html}"

# `docker run -it <image> sh` opens a shell instead (to look around or debug).
if [ "$#" -gt 0 ]; then exec "$@"; fi

DATA="${HUB_DEMO_DATA:-storage/app/demo}"
LOCALE="${DEMO_LOCALE:-en}"
mkdir -p "$DATA"
DB="$(pwd)/$DATA/database.sqlite"
KEY_FILE="$DATA/app.key"

# One key for as long as the data lives (mount a volume on storage to keep both).
[ -f "$KEY_FILE" ] || php -r 'echo "base64:".base64_encode(random_bytes(32));' > "$KEY_FILE"

cat > .env <<ENV
APP_NAME="mon-o-lith demo"
APP_ENV=production
APP_DEBUG=false
APP_KEY=$(cat "$KEY_FILE")
APP_URL=${APP_URL:-http://localhost:8000}
APP_LOCALE=$LOCALE
APP_FALLBACK_LOCALE=en
LOG_CHANNEL=stderr
LOG_LEVEL=warning
DB_CONNECTION=sqlite
DB_DATABASE=$DB
SESSION_DRIVER=database
SESSION_SECURE_COOKIE=false
CACHE_STORE=database
QUEUE_CONNECTION=sync
BROADCAST_CONNECTION=log
HUB_LIVE=poll
ENABLE_LOCAL_AUTH=true
ENV

touch "$DB"
php artisan migrate --force --no-interaction >/tmp/migrate.log 2>&1 || { cat /tmp/migrate.log; exit 1; }
php artisan hub:demo --locale="$LOCALE" --sample

echo
echo "  mon-o-lith demo is running:  ${APP_URL:-http://localhost:8000}"
echo "  Sign in as admin@helios-foods.example (or manager@, employee@, auditor@, reception@) with the password: password"
echo "  Fictional company, known password: do not expose this container to a network."
echo

# The scheduler (reminders, release of rooms nobody used, clean-up) in the background, the web server in front.
php artisan schedule:work >/dev/null 2>&1 &
cd public
export PHP_CLI_SERVER_WORKERS="${PHP_CLI_SERVER_WORKERS:-4}"
exec php -S 0.0.0.0:8000 ../vendor/laravel/framework/src/Illuminate/Foundation/resources/server.php
