# Rigwarden

Rigwarden is a small Laravel app where a signed-in user manages their crypto-mining machines: add a miner, point it at another pool, and see who changed its pool, when, and from where. It answers MM International's practical task.

| Part                      | Where                                                                                             |
| ------------------------- | ------------------------------------------------------------------------------------------------- |
| 1. Build                  | This app. See [What it does](#what-it-does) and the feature tests in `tests/Feature`.             |
| 2. Code review            | [`docs/code-review.md`](docs/code-review.md)                                                      |
| 3. Deployment and backups | [Deploying to a fresh Ubuntu server](#deploying-to-a-fresh-ubuntu-server) and [`deploy/`](deploy) |
| 4. AI workflow            | [AI workflow](#ai-workflow)                                                                       |

Stack: Laravel 13 on PHP 8.6, Inertia 3 with React 19 and TypeScript, Tailwind 4 and shadcn/ui, Fortify for sign-in and two-factor authentication, Pest for tests, Larastan for static analysis. SQLite locally, PostgreSQL in production. The Inertia UI is the only client: there is no public API, so the session and CSRF are the only way in.

## What it does

- **Accounts:** registration with email verification, sign-in, password reset, and optional TOTP two-factor authentication and passkeys. See [Two-factor authentication](#two-factor-authentication).
- **Miners:** a user adds miners (name, IP address, pool URL, worker name) and sees only their own. Anyone else's miner answers 404, not 403, so IDs can't be probed (`app/Policies/MinerPolicy.php`).
- **Pool changes:** a dedicated `PATCH /miners/{miner}/pool` changes only the pool URL. The URL must be `stratum+tcp://` or `stratum+ssl://` with a valid host and an explicit port, and nothing else (`app/Rules/PoolUrl.php`). Changes are limited to 10 a minute per user and 30 per IP address. Every change, including the first pool when a miner is added, writes an append-only audit row (user, time, old value, new value, IP, user agent) in the same transaction (`app/Actions/Miners/ChangeMinerPool.php`). The miner page shows the history.
- **Profile pictures:** an upload is accepted only if its bytes decode as a JPEG, PNG or WebP of at most 2 MB and 4096 × 4096 pixels. It is then redrawn as a new 512 × 512 WebP, so no byte of the original file is kept, and stored under a random name on the private disk outside the web root. A controller serves it with `nosniff` (`app/Support/ImageReencoder.php`, `app/Actions/Users/UpdateUserAvatar.php`). A PHP file renamed to `.jpg` is rejected, and PHP code hidden inside a real image doesn't survive re-encoding.

The feature tests prove the task's cases: `tests/Feature/Miners/MinerPoolTest.php` shows a user can't view or change another user's miner and that a refused or rate-limited change writes nothing, and `tests/Feature/Settings/AvatarTest.php` shows a fake image is rejected and a disguised one is neutralized.

## Running it locally

You need PHP 8.6 with the `gd` (with WebP), `exif`, `intl`, `pdo_sqlite` and `sodium` extensions, Composer 2, and Node.js 24.

```bash
git clone https://github.com/Nolomon/rigwarden.git
cd rigwarden
composer setup   # installs dependencies, creates .env and the SQLite database, migrates, builds assets
composer dev     # serves the app at http://localhost:8000 with Vite
```

Mail goes to the log locally, so the email verification link is in `storage/logs/laravel.log`.

Before pushing, run every check CI runs:

```bash
composer ci:check   # lint and format, TypeScript, Pint, Larastan, and the test suite
```

CI (`.github/workflows/ci.yml`) also runs the tests on PostgreSQL, audits Composer and npm packages, and checks the nginx config in `deploy/`.

## Two-factor authentication

Two-factor authentication is TOTP through Laravel Fortify, and each user chooses whether to turn it on, as the task allows.

1. In **Settings → Security**, the user confirms their password, then scans the QR code with any authenticator app (or types the key), and confirms with a code from the app. Until that code is confirmed, 2FA is not on.
2. The app then shows the recovery codes once. Afterward it only says how many are left. Making new codes needs the password again and shows the new ones once.
3. From then on, signing in asks for a code from the app or one recovery code, which is then used up.

The TOTP secret and recovery codes are stored encrypted with `APP_KEY` and never logged. Passkeys can be added on the same page.

**Making it required for everyone.** Add a middleware that sends any signed-in user without confirmed 2FA to the security page, and put it on every route group except the security page itself. Fortify's own routes (2FA setup, password confirmation, sign-out) are outside those groups, so the setup flow keeps working.

```php
// app/Http/Middleware/RequireTwoFactor.php
public function handle(Request $request, Closure $next): Response
{
    if ($request->user()?->hasEnabledTwoFactorAuthentication() === false) {
        return to_route('security.edit');
    }

    return $next($request);
}
```

Register it as an alias in `bootstrap/app.php`, add it to the `auth` groups in `routes/web.php` and `routes/settings.php` (leaving out `security.edit`), and add a feature test that a user without 2FA is redirected from the dashboard and one with 2FA is not.

## Deploying to a fresh Ubuntu server

**In short:** one Ubuntu 24.04 LTS server runs nginx, PHP 8.6-FPM and PostgreSQL. UFW allows only SSH, HTTP and HTTPS. nginx answers plain HTTP with a 301 to HTTPS, serves TLS certificates from Let's Encrypt, and passes only `index.php` to PHP. The app's code belongs to a deploy user, and PHP can write only to `storage/` and `bootstrap/cache/`. Every night a separate system user dumps the database and the uploaded pictures, encrypts them to a public key, and uploads them to object storage with object lock, using credentials that can only add files. The private key that decrypts them is kept off the server. So someone who takes over the web server can't read the backups, because they are encrypted, and can't delete or overwrite them, because the credentials can't and the bucket's object lock won't let anyone.

The config files are in [`deploy/`](deploy). The steps are for Ubuntu 24.04 LTS, which CI uses to check them. The steps below use `rigwarden.example.com`: replace it with the real host name, in `deploy/nginx/rigwarden.conf` too.

### 1. Base system and firewall

```bash
sudo apt update && sudo apt full-upgrade -y
sudo apt install -y nginx postgresql git unzip acl certbot age rclone unattended-upgrades
sudo dpkg-reconfigure --priority=low unattended-upgrades   # automatic security updates

# SSH: keys only, no root login.
printf 'PasswordAuthentication no\nPermitRootLogin no\n' | sudo tee /etc/ssh/sshd_config.d/10-hardening.conf
sudo systemctl reload ssh

sudo ufw default deny incoming
sudo ufw default allow outgoing
sudo ufw limit OpenSSH        # allows SSH and slows down repeated attempts
sudo ufw allow 'Nginx Full'   # 80 and 443
sudo ufw enable
```

PostgreSQL listens only on localhost by default, so it needs no firewall rule.

### 2. PHP 8.6 and Node.js

```bash
sudo add-apt-repository -y ppa:ondrej/php
sudo apt install -y php8.6-fpm php8.6-cli php8.6-pgsql php8.6-gd php8.6-intl php8.6-mbstring php8.6-xml php8.6-curl
sudo snap install node --classic --channel=24   # only to build the frontend assets
```

Install Composer 2 with the official installer and its checksum check, as described on [getcomposer.org/download](https://getcomposer.org/download/).

Profile pictures need GD with WebP and the EXIF extension (`exif` comes with `php8.6-common`). Check both:

```bash
php8.6 -m | grep -E '^(gd|exif)$'                                     # prints gd and exif
php8.6 -r 'echo gd_info()["WebP Support"] ? "WebP ok\n" : "no WebP\n";'
```

### 3. Database

```bash
sudo -u postgres createuser --pwprompt rigwarden   # choose a long random password
sudo -u postgres createdb --owner=rigwarden rigwarden
```

### 4. The app

The code belongs to a `rigwarden` user that PHP doesn't run as, so a hijacked PHP process can't change it. PHP-FPM runs as `www-data` and can write only to `storage/` and `bootstrap/cache/`.

```bash
sudo useradd --system --create-home --shell /usr/sbin/nologin rigwarden
sudo install -d -o rigwarden -g www-data -m 750 /var/www/rigwarden
sudo -u rigwarden git clone https://github.com/Nolomon/rigwarden.git /var/www/rigwarden
cd /var/www/rigwarden

sudo -u rigwarden cp .env.example .env
sudo -u rigwarden nano .env
```

In `.env`, set at least:

```ini
APP_ENV=production
APP_DEBUG=false
APP_URL=https://rigwarden.example.com

DB_CONNECTION=pgsql
DB_HOST=127.0.0.1
DB_PORT=5432
DB_DATABASE=rigwarden
DB_USERNAME=rigwarden
DB_PASSWORD=the password from step 3

# A real mail provider: users must verify their email address.
MAIL_MAILER=smtp
MAIL_HOST=...
MAIL_PORT=587
MAIL_USERNAME=...
MAIL_PASSWORD=...
MAIL_FROM_ADDRESS=no-reply@rigwarden.example.com
```

In production the app sends HTTPS-only cookies, generates HTTPS URLs, sets HSTS, and checks new passwords against known breaches.

```bash
sudo -u rigwarden composer install --no-dev --optimize-autoloader
sudo -u rigwarden php artisan key:generate
sudo -u rigwarden npm ci
sudo -u rigwarden npm run build
sudo -u rigwarden php artisan migrate --force
sudo -u rigwarden php artisan optimize

# PHP reads the code and .env, and writes only here. New files keep the
# www-data group (the setgid bit on the folders).
sudo chmod 640 .env && sudo chgrp www-data .env
sudo install -d -o www-data -g www-data -m 2770 storage/app/private/avatars
sudo chgrp -R www-data storage bootstrap/cache
sudo find storage bootstrap/cache -type d -exec chmod 2770 {} +
sudo find storage bootstrap/cache -type f -exec chmod 660 {} +
```

Keep a copy of `APP_KEY` somewhere safe off the server, such as a password manager. Without it, a restored database can't decrypt anyone's 2FA secret.

**PHP settings.** `deploy/php/99-rigwarden.ini` raises PHP's upload limits above the app's 2 MB (`upload_max_filesize = 3M`, `post_max_size = 4M`), so an oversized picture gets the app's message naming the limit, never a server error page. It also hides the PHP version, logs errors instead of showing them, and turns on OPcache.

```bash
sudo cp deploy/php/99-rigwarden.ini /etc/php/8.6/fpm/conf.d/
sudo systemctl reload php8.6-fpm
```

**Deploying a new version** later:

```bash
cd /var/www/rigwarden
sudo -u rigwarden git pull --ff-only
sudo -u rigwarden composer install --no-dev --optimize-autoloader
sudo -u rigwarden npm ci && sudo -u rigwarden npm run build
sudo -u rigwarden php artisan migrate --force
sudo -u rigwarden php artisan optimize
sudo systemctl reload php8.6-fpm   # OPcache doesn't check for changed files
```

### 5. nginx and HTTPS

nginx can't start the HTTPS site without a certificate, so get the first one with certbot's own web server while nginx is stopped:

```bash
sudo systemctl stop nginx
sudo certbot certonly --standalone -d rigwarden.example.com -m you@example.com --agree-tos
```

Then install the site from `deploy/nginx/rigwarden.conf`:

```bash
sudo install -d /var/www/letsencrypt
sudo cp deploy/nginx/rigwarden.conf /etc/nginx/sites-available/rigwarden
sudo ln -s /etc/nginx/sites-available/rigwarden /etc/nginx/sites-enabled/rigwarden
sudo rm /etc/nginx/sites-enabled/default
sudo nginx -t && sudo systemctl start nginx
```

The config:

- answers every plain HTTP request with a `301` to the same path on `https://rigwarden.example.com`, and serves nothing over HTTP;
- refuses TLS for any other host name;
- serves only TLS 1.2 and 1.3;
- passes only `/index.php` to PHP-FPM, and answers any other `.php` path, and any dotfile, with a 404;
- accepts request bodies up to 4 MB (`client_max_body_size`), the same as PHP's `post_max_size`.

Renewals then run through nginx. Let's Encrypt follows the HTTP-to-HTTPS redirect, and the HTTPS site serves the challenge files from `/var/www/letsencrypt`:

```bash
sudo certbot reconfigure --cert-name rigwarden.example.com \
    --webroot --webroot-path /var/www/letsencrypt \
    --deploy-hook 'systemctl reload nginx'
sudo certbot renew --dry-run
```

Ubuntu's certbot package runs `certbot renew` twice a day with a systemd timer.

### 6. Check it

```bash
# Plain HTTP answers only with a 301 to HTTPS, keeping the path.
curl -sI http://rigwarden.example.com/miners?page=2
#   HTTP/1.1 301 Moved Permanently
#   Location: https://rigwarden.example.com/miners?page=2

# HTTPS serves the app, with HSTS.
curl -sI https://rigwarden.example.com/login | grep -iE '^(HTTP|strict-transport-security)'

# No PHP file but index.php runs.
curl -s -o /dev/null -w '%{http_code}\n' https://rigwarden.example.com/storage/test.php   # 404

# The upload limits, in order: 2 MB in the app < upload_max_filesize < post_max_size <= client_max_body_size.
sudo php-fpm8.6 -i | sed 's/<[^>]*>/ /g' | grep -E '^ *(upload_max_filesize|post_max_size) '   # 3M and 4M
sudo nginx -T 2>/dev/null | grep client_max_body_size

sudo ufw status verbose
```

CI checks this config on every push. `.github/scripts/check-nginx.sh` installs Ubuntu 24.04's own nginx in a container, runs `deploy/nginx/rigwarden.conf` in it, and makes the same requests. `.github/scripts/check-php.sh` installs PHP on a fresh Ubuntu 24.04 container with the commands from step 2, adds `99-rigwarden.ini`, and checks GD with WebP, EXIF and PHP-FPM's limits. `tests/Unit/DeployConfigTest.php` checks that the upload limits stay in order.

### 7. Backups the web server can't read or delete

The aim: someone with full control of the web server, even root, must not be able to read old backups or destroy them.

- **They can't read them:** each backup is encrypted with [age](https://age-encryption.org) to a public key. The private key is made and kept off the server, for example on an admin's laptop and in a safe. The server has nothing that can decrypt a backup.
- **They can't delete or overwrite them:** backups go to an S3-compatible bucket (AWS S3, Backblaze B2 and others) with versioning and **object lock in compliance mode**, for example 30 days. Until that time is up, nobody can delete or overwrite a backup, not even the bucket's owner. The server's credentials can only add files (`s3:PutObject`, see `deploy/backup/put-only-policy.json`): they can't list, read or delete.
- **The web server can't change the job:** the backup runs as its own system user, `rigwarden_backup`, from a systemd timer. That user has no shell and no sudo rights, and PHP's user `www-data` can't act as it or read its settings. It reads the database through a PostgreSQL role that can read but not change data, and reads the pictures through a read-only ACL.

On a trusted machine, not the server, create the key pair once:

```bash
age-keygen -o rigwarden-backup.key   # private key: keep it off the server, in two safe places
age-keygen -y rigwarden-backup.key   # prints the public key (age1...) for the server
```

In the storage provider, create a bucket (here `rigwarden-backups`) with versioning and object lock on, a default retention in compliance mode (such as 30 days), and a lifecycle rule that deletes old backups after the retention (such as 90 days). Then create an access key whose only permission is `s3:PutObject` on that bucket.

On the server:

```bash
sudo useradd --system --shell /usr/sbin/nologin rigwarden_backup

# A PostgreSQL role with the same name signs in through the local socket, and can only read.
sudo -u postgres createuser rigwarden_backup
sudo -u postgres psql -c 'GRANT pg_read_all_data TO rigwarden_backup;'

# Read-only access to the pictures, for files that exist now and files made later.
sudo setfacl -R -m u:rigwarden_backup:rX -m d:u:rigwarden_backup:rX /var/www/rigwarden/storage/app/private
sudo setfacl -m u:rigwarden_backup:x /var/www/rigwarden /var/www/rigwarden/storage /var/www/rigwarden/storage/app

# Settings only rigwarden_backup and root can read.
sudo install -d -o rigwarden_backup -g rigwarden_backup -m 700 /etc/rigwarden-backup
echo 'age1...' | sudo -u rigwarden_backup tee /etc/rigwarden-backup/recipients.txt
sudo -u rigwarden_backup tee /etc/rigwarden-backup/rclone.conf >/dev/null <<'EOF'
[offsite]
type = s3
provider = AWS
region = eu-central-1
access_key_id = ...
secret_access_key = ...
EOF
sudo chmod 600 /etc/rigwarden-backup/rclone.conf

sudo install -m 755 deploy/backup/rigwarden-backup.sh /usr/local/bin/rigwarden-backup
sudo cp deploy/backup/rigwarden-backup.service deploy/backup/rigwarden-backup.timer /etc/systemd/system/
sudo systemctl daemon-reload
sudo systemctl enable --now rigwarden-backup.timer

sudo systemctl start rigwarden-backup.service   # a first backup now
journalctl -u rigwarden-backup.service -n 20     # ends with "Uploaded rigwarden-....tar.age"
```

The service's `RIGWARDEN_BACKUP_REMOTE` is `offsite:rigwarden-backups`: the rclone remote above and the bucket name. Watch for failed runs with `systemctl list-timers rigwarden-backup.timer` and `systemctl status rigwarden-backup.service`, or add an `OnFailure=` unit that sends an alert.

**Restoring**, on a trusted machine with the private key:

```bash
age --decrypt -i rigwarden-backup.key rigwarden-2026-12-10T030000Z.tar.age | tar -x
pg_restore --clean --if-exists --no-owner --dbname=rigwarden database.dump
tar -xf private-disk.tar   # the private/ folder goes in storage/app/
```

Restore with the same `APP_KEY`, and test a restore regularly: a backup that has never been restored isn't known to work.

## AI workflow

**Tools.** I built this with [Claude Code](https://claude.com/claude-code), working from a written plan. `PLAN.md` holds the requirements, the product decisions and a checklist for each phase. `AGENTS.md` holds the rules the agent must follow: security rules, conventions, and how each phase becomes small stacked pull requests. [Laravel Boost](https://github.com/laravel/boost) gives the agent version-matched Laravel documentation and read-only access to the local database. Hooks in `.claude/` run Pint after every PHP edit and start a review when a phase's checklist is done. CI runs the same checks on every pull request.

Every phase ends with a review by a fresh agent that didn't write the code (`.claude/skills/phase-review`). It reads the whole phase, checks each pull request for bugs, tries to prove or disprove each finding with a test or a small probe, and fixes only clear-cut problems on its own branch. It writes a report for me to decide on. I also try the main flows by hand.

**Where the AI got it wrong: sideways phone photos, three times over.** The profile picture code decodes an upload and redraws it as a new WebP, so nothing in the original file survives. All its tests passed.

1. **The first version.** The phase review pointed out that phone cameras often store pixels sideways and add an EXIF tag that tells viewers to rotate. Re-encoding drops that tag, so a portrait photo would come out on its side. The tests never caught it because every test image was drawn by GD and had no EXIF at all. Fix: read the orientation and rotate before cropping ([#22](https://github.com/Nolomon/rigwarden/pull/22)), with a test that uploads a four-color JPEG in each of the 8 orientations and checks where each color lands.
2. **The fix.** The next review found the fix was still wrong for real phones. It read the EXIF through the same helper that treated any PHP warning as a failure. Many phones write maker tags that make PHP warn while it still reads the orientation correctly. Laravel turns that warning into an exception, the helper reported "no EXIF", and the photo stayed sideways. The reviewer proved it with a probe: a JPEG with orientation 6 plus one tag with an illegal format code. Fix: ignore the warnings and keep what was read ([#36](https://github.com/Nolomon/rigwarden/pull/36)), with that probe JPEG as a test.
3. **The same mistake in decoding.** The first review had also flagged the pattern in decoding itself. PHP's bundled GD reports libpng warnings, such as the one for the sRGB profile Photoshop embeds in PNGs, as PHP warnings, so those PNGs would be refused as "not an image". It couldn't be reproduced here, because this machine's GD prints those warnings to stderr instead, so at first it was left as a check for the server. A later review argued it was an app bug that needed its own test ([#37](https://github.com/Nolomon/rigwarden/pull/37)). Fix: one helper that ignores warnings and lets the result decide, plus tests that upload a PNG with an sRGB profile and fake a warning from the decoder ([#39](https://github.com/Nolomon/rigwarden/pull/39)).

**What I took from it.** The AI wrote code and tests that agreed with each other, because both came from the same assumption that images are clean. A test can't catch an assumption it shares with the code. What caught it each time was a second agent with fresh context reviewing the work, and probes built from the messy files real users have. I now ask for a test made from the real-world case whenever a bug like this comes up, not just a fix.
