# Installing the Hub

Four ways, from "just have a look" to "run it for the company". They all end in the same place: the Hub with a [company pack](PACK_GUIDE.md).

| I want to… | Use | Needs |
|---|---|---|
| look around, in a minute | [The demo in Docker](#1-try-it-in-a-minute-docker) | Docker |
| look around, without Docker | [The demo from the release zip](#2-the-release-zip) | PHP 8.3 |
| run it for my company on a server | [The release zip](#2-the-release-zip) or [the Docker stack](#3-docker-on-a-server) | PHP 8.3 and a web server, or Docker |
| work on the code | [From source](#4-from-source) | PHP 8.3, Composer, Node |

## 1. Try it in a minute (Docker)

```bash
docker run --rm -p 127.0.0.1:8000:8000 ghcr.io/silencewf/mon-o-lith-demo
```

Open http://localhost:8000 and sign in as `admin@helios-foods.example` with the password `password`.

* **Fictional company, known password.** Helios Foods and everybody in it are made up, and the password is the same for all of them. That is why the command publishes
  the port on `127.0.0.1` only: **do not** expose this container to a network.
* It starts in English; add `-e DEMO_LOCALE=el` for Greek. The language buttons at the top change it any time.
* There is a little life in it: room bookings, a visitor at the front desk, a contractor's pass, a banner, colleagues in the office, a laptop on loan and a new starter's checklist.
* **Nothing is kept** when you stop it. To keep your changes, add `-v mon-o-lith-demo:/var/www/html/storage`.
* Another port: `-p 127.0.0.1:9000:8000 -e APP_URL=http://localhost:9000`.
* On an Apple-silicon Mac or a Raspberry Pi the image runs natively (it is built for amd64 and arm64).

## 2. The release zip

For a server (or your own computer) with **PHP 8.3** and the extensions `intl`, `zip`, `xml`, `gd`, `mbstring`, `fileinfo` and `pdo_sqlite` or `pdo_mysql`. **No Composer, no Node, no build.**

1. Download `mon-o-lith-<version>.zip` and `mon-o-lith-<version>.zip.sha256` from the [releases page](https://github.com/SilenceWF/mon-o-lith/releases) and check the zip:

   ```bash
   sha256sum -c mon-o-lith-<version>.zip.sha256
   ```

   (macOS: `shasum -a 256 -c mon-o-lith-<version>.zip.sha256`. Windows: `certutil -hashfile mon-o-lith-<version>.zip SHA256`, and compare with the file.)

2. Unpack it where the Hub should live and set it up:

   ```bash
   unzip mon-o-lith-<version>.zip && cd mon-o-lith-<version>
   ```

   ```bash
   cp .env.example .env && php artisan key:generate && touch database/database.sqlite && php artisan migrate --force
   ```

3. **To look around:** `php artisan hub:demo --sample` sets up the fictional company (it refuses on a Hub that already has a company or people), then `php artisan serve` opens http://localhost:8000.
   **For your company:** make a pack (`php artisan pack:new`, see [QUICKSTART.md](QUICKSTART.md)) and `php artisan pack:install packs/<yours>`.

4. **On a server**, point the web server's document root at the `public` folder, make `storage` and `bootstrap/cache` writable by the web server's user, run `php artisan schedule:run` every minute (cron or Windows
   Task Scheduler), set `APP_URL` in `.env` to the address people use, and use HTTPS. Windows with Laragon: [HOSTING_WINDOWS.md](HOSTING_WINDOWS.md). Ubuntu with nginx, or moving a Windows install there: [HOSTING_UBUNTU.md](HOSTING_UBUNTU.md). `php artisan hub:doctor` lists anything that is missing.

**Updating:** unpack the new zip next to the old one, copy over `.env`, `storage/` and `database/database.sqlite` (or keep the MySQL database), your `packs/<yours>`, then `php artisan migrate --force` and
`php artisan hub:sync-roles`. Take a backup first (`php artisan hub:backup`, see [BACKUP.md](BACKUP.md)) and read the [changelog](../CHANGELOG.md).

## 3. Docker on a server

The stack in `docker-compose.yml` is the Hub (PHP-FPM), a scheduler, MySQL 8 and Nginx.

```bash
cp .env.example .env
```

Edit `.env`: `APP_URL`, `DB_PASSWORD`, `DB_ROOT_PASSWORD`, and `APP_KEY` (the output of `docker run --rm php:8.3-cli php -r "echo 'base64:'.base64_encode(random_bytes(32));"`). Then:

```bash
docker compose up -d --build
```

* It builds the production image from this folder. To use the published image instead, replace each `build:` block of `app`, `scheduler` and `reverb` in the compose file with
  `image: ghcr.io/silencewf/mon-o-lith:<version>` (a version number, never `latest`, on a server you care about).
* Put your pack in `packs/` (mounted read-only) and `docker compose exec app php artisan pack:install packs/<yours>`, or upload it as a `.zip` on the first-run screen.
* The app is on port `8080` (`HTTP_PORT`); put a reverse proxy with HTTPS in front and set `TRUSTED_PROXIES`.
* Updating: pull the new version, `docker compose up -d --build`. The container runs the migrations by itself.

## 4. From source

```bash
git clone https://github.com/SilenceWF/mon-o-lith.git && cd mon-o-lith
```

```bash
composer install && npm install && npm run build
```

```bash
cp .env.example .env && php artisan key:generate && touch database/database.sqlite && php artisan migrate && php artisan hub:demo --sample && php artisan serve
```

The release zip and the images are made from exactly this, by [the release workflow](RELEASING.md).
