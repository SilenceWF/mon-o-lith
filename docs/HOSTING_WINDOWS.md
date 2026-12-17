# Hosting on Windows with Laragon (HTTPS on an intranet)

This guide puts the app on a Windows server running [Laragon](https://laragon.org) (Apache + PHP)
at an internal name such as `https://hub.company.local`, with a certificate from your own
internal certificate authority (CA). Replace the example names, paths and IP with yours.

| Placeholder | Example |
| --- | --- |
| `<HOST>` | `hub.company.local` |
| `<SERVER_IP>` | `10.0.0.20` |
| `<APP_DIR>` | `C:\laragon\www\mon-o-lith` |
| `<CA_DIR>` | the folder with your CA's `ca.crt` and `ca.key` |
| `<PHP>` | `C:\laragon\bin\php\php-8.3.x-Win32-vs16-x64` |

## 1. Install the app

Follow the Quick start in the README inside `<APP_DIR>` (composer install, npm run build,
`.env`, migrate, pack install). Stop `php artisan serve` once Apache takes over.

## 2. DNS

Add an A record `<HOST>` → `<SERVER_IP>` in your internal DNS (e.g. on the domain controller):

```powershell
Add-DnsServerResourceRecordA -ZoneName "company.local" -Name "hub" -IPv4Address "<SERVER_IP>"
```

## 3. Certificate from your internal CA

Public CAs (Let's Encrypt) cannot issue for `.local` names, so use an internal CA whose root
certificate your computers already trust (e.g. deployed by Group Policy into *Trusted Root
Certification Authorities*, not *Intermediate*). A name-constrained CA must permit `<HOST>`.

Use the OpenSSL that ships with Laragon's Git (`C:\laragon\bin\git\mingw64\bin\openssl.exe`);
the one in Apache's folder may fail with a DLL error.

```cmd
cd /d <CA_DIR>
```

```cmd
(echo basicConstraints=CA:FALSE& echo keyUsage=digitalSignature,keyEncipherment& echo extendedKeyUsage=serverAuth& echo subjectAltName=DNS:<HOST>) > app.ext
```

```cmd
"C:\laragon\bin\git\mingw64\bin\openssl.exe" genrsa -out app.key 2048
```

```cmd
"C:\laragon\bin\git\mingw64\bin\openssl.exe" req -new -key app.key -out app.csr -subj "/CN=<HOST>"
```

```cmd
"C:\laragon\bin\git\mingw64\bin\openssl.exe" x509 -req -in app.csr -CA ca.crt -CAkey ca.key -CAcreateserial -out app.crt -days 825 -sha256 -extfile app.ext
```

Copy `app.crt` and `app.key` to `C:\laragon\etc\ssl\<HOST>\`.

## 4. Apache virtual host

Create `C:\laragon\etc\apache2\sites-enabled\<HOST>.conf` (no `auto.` prefix, so Laragon keeps it).
If you have a catch-all vhost for the server's IP, keep it first: Apache uses the first `*:443`
vhost for clients that send no server name.

```apache
<VirtualHost *:80>
    ServerName <HOST>
    Redirect permanent / https://<HOST>/
</VirtualHost>

<VirtualHost *:443>
    ServerName <HOST>
    DocumentRoot "C:/laragon/www/mon-o-lith/public"
    <Directory "C:/laragon/www/mon-o-lith/public">
        AllowOverride All
        Require all granted
    </Directory>
    SSLEngine on
    SSLCertificateFile    "C:/laragon/etc/ssl/<HOST>/app.crt"
    SSLCertificateKeyFile "C:/laragon/etc/ssl/<HOST>/app.key"
    Header always set Strict-Transport-Security "max-age=31536000"
</VirtualHost>
```

Laragon → Apache → Reload.

## 5. Application settings

In `<APP_DIR>\.env`:

```dotenv
APP_URL=https://<HOST>
APP_ENV=production
APP_DEBUG=false
SESSION_SECURE_COOKIE=true
FORCE_HTTPS=true
```

With SQLite, leave `DB_DATABASE` commented out: the data then lives in `database\database.sqlite`,
which git ignores. A value such as `DB_DATABASE=monolith` creates the database as a file in the app
folder, where `git add .` would pick it up. The system check (step 8) shows the Database line in red
when that happens.

`FORCE_HTTPS=true` makes the app itself send any `http://` request to `https://`, in addition to the
port-80 vhost above. If `http://<HOST>` still shows another site or a blank page, the request never
reaches the app: run `httpd -S` from Apache's `bin` folder and check which vhost serves `*:80` for
`<HOST>`. A vhost bound to the server's IP (e.g. `<VirtualHost 10.0.0.20:80>`) wins over `*:80`.

```cmd
php artisan config:clear
```

```cmd
php artisan optimize
```

In Microsoft Entra ID, add the redirect URI `https://<HOST>/auth/microsoft/callback` to the app
registration (Authentication → Web).

## 6. Firewall

Inbound TCP 443 must be open on the server. Test from a user's computer:

```powershell
Test-NetConnection <HOST> -Port 443
```

## 7. Scheduler

The Microsoft 365 sync and recurring bookings need `schedule:run` every minute:

```powershell
$action = New-ScheduledTaskAction -Execute "<PHP>\php.exe" -Argument "artisan schedule:run" -WorkingDirectory "<APP_DIR>"
```

```powershell
$trigger = New-ScheduledTaskTrigger -Once -At (Get-Date) -RepetitionInterval (New-TimeSpan -Minutes 1)
```

```powershell
Register-ScheduledTask -TaskName "mon-o-lith scheduler" -Action $action -Trigger $trigger -User "SYSTEM" -RunLevel Highest
```

## Optional: live updates

Pages refresh by polling out of the box. For instant updates add Laravel Reverb behind Apache:
[LIVE_UPDATES.md](LIVE_UPDATES.md#windows-laragon-apache).

## 8. Check

Open `https://<HOST>` from another computer (padlock, no warning), sign in with Microsoft 365,
and look at **Admin → Settings → System check**: the HTTPS line should be green.

## Updating

The server only **pulls**. Never run `git add`, `git commit` or `git push` in `<APP_DIR>`: the folder
holds `.env`, uploaded files and possibly the database, which must not reach the repository. Code
changes go through a branch and a pull request on GitHub, then the server pulls them.

```cmd
git pull
```

```cmd
composer install --no-dev
```

```cmd
php artisan migrate --force
```

```cmd
npm install
```

```cmd
npm run build
```

```cmd
php artisan optimize
```
