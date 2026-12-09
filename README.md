# Rigwarden

Rigwarden is a small Laravel app where a signed-in user manages their crypto-mining machines: add a miner, point it at another pool, and see who changed its pool, when, and from where. It answers MM International's practical task.

<picture>
  <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/dashboard-dark.webp">
  <img src="docs/screenshots/dashboard-light.webp" alt="Rigwarden's dashboard: a prompt to turn on two-factor authentication and the latest pool changes across the user's miners">
</picture>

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

<table>
  <tr>
    <td width="50%">
      <picture>
        <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/miners-dark.webp">
        <img src="docs/screenshots/miners-light.webp" alt="The miners list, each with its IP address, worker name and pool URL">
      </picture>
      <p align="center"><sub>Each user sees only their own miners.</sub></p>
    </td>
    <td width="50%">
      <picture>
        <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/miner-history-dark.webp">
        <img src="docs/screenshots/miner-history-light.webp" alt="A miner's page with its pool history: who changed the pool, when, from which IP address and browser">
      </picture>
      <p align="center"><sub>Every pool change is recorded, with who made it and from where.</sub></p>
    </td>
  </tr>
  <tr>
    <td width="50%">
      <picture>
        <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/change-pool-dark.webp">
        <img src="docs/screenshots/change-pool-light.webp" alt="The change pool dialog, which accepts only a stratum+tcp or stratum+ssl URL with a host and port">
      </picture>
      <p align="center"><sub>A pool change takes only a stratum URL with a host and port.</sub></p>
    </td>
    <td width="50%">
      <picture>
        <source media="(prefers-color-scheme: dark)" srcset="docs/screenshots/two-factor-dark.webp">
        <img src="docs/screenshots/two-factor-light.webp" alt="Two-factor authentication setup with a QR code and a setup key">
      </picture>
      <p align="center"><sub>Optional TOTP two-factor authentication.</sub></p>
    </td>
  </tr>
</table>

## Running it locally

You need PHP 8.6 with the `gd` (with WebP), `exif`, `intl`, `pdo_sqlite` and `sodium` extensions, Composer 2, and Node.js 24.

```bash
git clone https://github.com/Nolomon/rigwarden.git
cd rigwarden
composer setup   # installs dependencies, creates .env and the SQLite database, migrates, builds assets
composer dev     # serves the app at http://localhost:8000 with Vite
```

> [!IMPORTANT]
> **No email is sent locally. Look in the log instead.** After you register, the app asks you to verify your email address before you can use it. The verification email, and any password-reset email, is written to the log: it appears in the **logs** pane of `composer dev` and in `storage/logs/laravel.log`. Copy the link from the latest message into the browser.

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

One Ubuntu 24.04 LTS server runs nginx, PHP 8.6-FPM and PostgreSQL. The config files are in [`deploy/`](deploy), and each one says where it goes.

- **Firewall and SSH:** UFW blocks all incoming traffic except SSH (rate-limited), HTTP and HTTPS. SSH accepts keys only, with no root login, and unattended upgrades install security updates. PostgreSQL listens only on localhost.
- **PHP:** PHP 8.6-FPM from the `ondrej/php` PPA, with `gd` (with WebP) and `exif` for profile pictures. `deploy/php/99-rigwarden.ini` raises the upload limits just above the app's 2 MB, hides the PHP version, and turns on OPcache.
- **The app:** a deploy user owns the code, and PHP runs as `www-data`, which can write only to `storage/` and `bootstrap/cache/`. In production (`APP_ENV=production`, `APP_DEBUG=false`) the app forces HTTPS URLs and secure cookies and sends HSTS. Set `MAIL_*` to a real mail provider, because users must verify their email address and may need to reset their password. Keep a copy of `APP_KEY` off the server, because it decrypts the 2FA secrets.
- **nginx and SSL:** `deploy/nginx/rigwarden.conf` answers all plain HTTP with a 301 to HTTPS, refuses TLS for unknown host names, and serves TLS 1.2 and 1.3 with a Let's Encrypt certificate that certbot renews. It passes only `index.php` to PHP-FPM and answers any other `.php` path with a 404, so an uploaded file can never run. To check the redirect, `curl -I http://rigwarden.example.com` should answer `301` with an `https://` location.

**Backups the web server can't read or delete.** Every night a systemd timer dumps the database and the uploaded pictures, encrypts them, and uploads them off the server (`deploy/backup/`).

- **Can't read them:** backups are encrypted with [age](https://age-encryption.org) to a public key. The private key that decrypts them never touches the server.
- **Can't delete them:** they go to an S3-compatible bucket with object lock in compliance mode (for example 30 days), using credentials that can only add files. Until the lock ends, nobody can delete or overwrite a backup, not even the bucket's owner.
- **Can't tamper with the job:** it runs as its own system user, with no shell or sudo rights, which `www-data` can't act as. It reads the database through a read-only PostgreSQL role.

CI checks this setup on every push. It runs the nginx config in Ubuntu 24.04's own nginx to check the redirect, the PHP rule and the upload size limit, and installs PHP on a fresh Ubuntu 24.04 container to check GD, EXIF and the upload limits.

## AI workflow

### Tools and setup

I built Rigwarden with [Claude Code](https://claude.com/claude-code), working from a written plan:

- `PLAN.md` holds the requirements, the product decisions and a checklist for each phase.
- `AGENTS.md` holds the rules the agent follows: security rules, conventions, and how each phase becomes small stacked pull requests.
- [Laravel Boost](https://github.com/laravel/boost) gives the agent version-matched Laravel documentation and read-only access to the local database.
- Hooks in `.claude/` run Pint after every PHP edit and start a review when a phase's checklist is done.
- CI runs the same checks on every pull request.

Each phase ends with a review by a fresh agent that didn't write the code (`.claude/skills/phase-review`). It reads the whole phase, checks each pull request for bugs, and tries to prove or disprove each finding with a test or a small probe. It fixes only clear-cut problems, on its own branch, and writes a report for me to decide on. I also try the main flows by hand.

### Where the AI got it wrong

The AI wrote the nginx config (`deploy/nginx/rigwarden.conf`) with `http2 on;` to turn on HTTP/2. CI ran it in a real nginx and all 12 checks passed. But CI used Docker's `nginx:stable` image, while this README installs Ubuntu's own nginx. Ubuntu 24.04 ships nginx 1.24, and `http2 on;` only exists from 1.25.1, so on the server this README describes, nginx would have refused to start.

### How I caught it

The phase review agent, which hadn't written the config, checked the directive against the nginx version Ubuntu ships and flagged it. The fix ([#46](https://github.com/Nolomon/rigwarden/pull/46)) switches to `listen 443 ssl http2;`, which both versions accept. CI now installs Ubuntu 24.04's own nginx, so it tests the same nginx the README installs.
