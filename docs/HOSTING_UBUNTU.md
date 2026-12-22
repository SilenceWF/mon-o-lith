# Hosting on Ubuntu (nginx + PHP-FPM), and moving a Windows install there

This moves a Hub that already runs on Windows (for example with Laragon) to an Ubuntu server **as it is**: code, company pack, people,
bookings, settings and secrets. No Docker, Composer or Node is needed on the server.

Replace `hub.company.local` with your name for the Hub and `user@server` with your login.

## Before you start

* **DNS:** `hub.company.local` points to the server.
* **What already listens there:** `sudo ss -ltnp | grep -E ':(80|443) '`. Nothing, or `nginx`, is fine (the Hub becomes one more site).
  If it shows `apache2` or `docker-proxy`, these steps do not fit: nginx cannot share the ports.
* **Database:** in `.env` on Windows, `DB_CONNECTION=sqlite` means the database is a file inside the folder and travels with it.
  For `mysql`, see [MySQL](#mysql-instead-of-sqlite) as well.
* **Accounts:** everything moves, including any demo accounts and their passwords. Check who can sign in before others can reach the server.

## 1. Pack the folder (Windows, PowerShell)

Stop the Hub (Ctrl+C in the window that runs it), and in the Hub folder bring it up to date:

```powershell
git pull
```

```powershell
composer install
```

```powershell
npm install
```

```powershell
npm run build
```

```powershell
php artisan migrate
```

Then, from the folder that holds it (`C:\laragon\www` with Laragon):

```powershell
tar -czf $HOME\mon-o-lith.tar.gz --exclude=node_modules --exclude=public/hot mon-o-lith
```

```powershell
scp $HOME\mon-o-lith.tar.gz user@server:/tmp/
```

The archive holds your `.env`, with its keys and passwords: delete both copies of the archive once the server works.

## 2. Install the services (Ubuntu)

```bash
sudo apt update
```

```bash
sudo apt install -y nginx php-fpm php-cli php-sqlite3 php-mysql php-mbstring php-xml php-intl php-zip php-gd php-curl php-bcmath
```

`php -v` must say 8.3 or newer (Ubuntu 24.04 or newer does).

Allow uploads as large as the Hub accepts:

```bash
for d in /etc/php/*/fpm/conf.d; do printf 'upload_max_filesize=50M\npost_max_size=55M\nmemory_limit=256M\n' | sudo tee $d/99-mon-o-lith.ini; done
```

## 3. Unpack and adjust

```bash
sudo mkdir -p /var/www && sudo tar -xzf /tmp/mon-o-lith.tar.gz -C /var/www
```

```bash
cd /var/www/mon-o-lith
```

Remove what only makes sense on the Windows computer (cached settings and views with `C:\` paths):

```bash
sudo rm -f bootstrap/cache/*.php storage/framework/views/*.php public/hot
```

Owned by `root` with the web server's group, data writable by the web server, and the settings, data and company pack closed to other accounts:

```bash
sudo chown -R root:www-data .
```

```bash
sudo chown -R www-data:www-data storage bootstrap/cache database
```

```bash
sudo chmod -R o= .env storage database packs
```

Set the new address and production mode:

```bash
sudo sed -i 's|^APP_URL=.*|APP_URL=https://hub.company.local|; s|^APP_ENV=.*|APP_ENV=production|; s|^APP_DEBUG=.*|APP_DEBUG=false|' .env
```

Send the sign-in cookie over `https` only:

```bash
sudo sed -i '/^SESSION_SECURE_COOKIE=/d' .env && printf '\nSESSION_SECURE_COOKIE=true\n' | sudo tee -a .env
```

Keep `APP_KEY` as it is: stored secrets (mail, connected apps) can only be read with it. If `.env` has a line with a `C:\` path
(for example `DB_DATABASE`), delete that line.

```bash
sudo -u www-data php artisan migrate --force
```

```bash
sudo -u www-data php artisan hub:sync-roles
```

## 4. Certificate

With your own certificate authority (the folder with `ca.crt` and `ca.key`), on the computer that holds it:

```bash
openssl req -new -newkey rsa:2048 -nodes -keyout hub.key -out hub.csr -subj "/CN=hub.company.local"
```

```bash
printf 'basicConstraints=CA:FALSE\nkeyUsage=digitalSignature,keyEncipherment\nextendedKeyUsage=serverAuth\nsubjectAltName=DNS:hub.company.local\n' > hub.ext
```

```bash
openssl x509 -req -in hub.csr -CA ca.crt -CAkey ca.key -CAcreateserial -out hub.crt -days 825 -sha256 -extfile hub.ext
```

Put `hub.crt` in `/etc/ssl/certs/` and `hub.key` in `/etc/ssl/private/` on the server.

So that other apps **on a server** (training) can call the Hub over `https`, that server must trust the authority too:

```bash
sudo cp ca.crt /usr/local/share/ca-certificates/company-ca.crt && sudo update-ca-certificates
```

## 5. nginx

```bash
sudo tee /etc/nginx/sites-available/mon-o-lith >/dev/null <<'NGINX'
server {
    listen 80;
    server_name hub.company.local;
    return 301 https://$host$request_uri;
}

server {
    listen 443 ssl;
    server_name hub.company.local;
    root /var/www/mon-o-lith/public;
    index index.php;
    client_max_body_size 55m;

    ssl_certificate /etc/ssl/certs/hub.crt;
    ssl_certificate_key /etc/ssl/private/hub.key;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location ~ \.php$ {
        include snippets/fastcgi-php.conf;
        fastcgi_pass unix:/run/php/php-fpm.sock;
        fastcgi_read_timeout 120;
    }

    location ~ /\.(?!well-known) {
        deny all;
    }
}
NGINX
```

```bash
sudo ln -sf /etc/nginx/sites-available/mon-o-lith /etc/nginx/sites-enabled/mon-o-lith
```

```bash
sudo nginx -t && sudo systemctl restart 'php*-fpm' nginx
```

## 6. Scheduler

Reminders, the daily summary and the clean-up of old data need it:

```bash
echo '* * * * * www-data cd /var/www/mon-o-lith && php artisan schedule:run >/dev/null 2>&1' | sudo tee /etc/cron.d/mon-o-lith
```

## 7. Check

```bash
sudo -u www-data php artisan hub:doctor
```

Lines marked `!` are suggestions. Do take the nightly backup: add `BACKUP_ENABLED=true` to `.env` ([BACKUP.md](BACKUP.md)).

Open `https://hub.company.local`, sign in, and look at *Administration → Health* a few minutes later.

Then point the connected apps at the new address (training: *Admin → Settings → Hub alerts → Address of the Hub*). The connections and
their secrets moved with the database, so nothing else changes. Delete `/tmp/mon-o-lith.tar.gz` and the copy on the Windows computer.

## Updating later

```bash
cd /var/www/mon-o-lith && sudo -u www-data php artisan hub:backup
```

Then unpack the new [release zip](INSTALL.md#2-the-release-zip) next to the folder, copy over `.env`, `storage/`, `database/database.sqlite` and your
`packs/<company>`, repeat the ownership commands of step 3, run `php artisan migrate --force` and `hub:sync-roles`, and swap the folders.

## MySQL instead of SQLite

The database stays on the Windows computer, so take a [backup](BACKUP.md) there **before** packing:

```powershell
php artisan hub:backup
```

On the server, create an empty database and user, put them in `.env` (`DB_HOST`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`), then
instead of `migrate` run:

```bash
sudo -u www-data php artisan hub:restore storage/app/backups/<the newest file>.zip --force
```
