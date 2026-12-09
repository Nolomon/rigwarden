# Rigwarden plan

Rigwarden is a small, production-grade app where a signed-in user manages their mining machines. It answers MM International's practical task (build, code review, deployment README, AI workflow) and is due as a public GitHub repo within three days of 2026-12-08.

This file says what each phase must achieve, not how to split it into PRs. `AGENTS.md` explains how phases are built and reviewed.

## Product decisions

Don't change these without asking, and record each change in the **Decision log**.

- **Stack:** Laravel 13 with the official React starter kit (Inertia 3, React 19, TypeScript, Tailwind 4, shadcn/ui, Fortify). It is the framework's own standard for a full-stack app with auth, ships TOTP 2FA, and keeps every endpoint a normal controller route that can be authorized, validated, and rate-limited with built-in tools.
- **No public API in v1:** the Inertia UI is the only client. An API would add a second auth surface (tokens) with no consumer. If fleet agents need one later: Sanctum tokens with abilities, `/api/v1`, API Resources with a `{data, meta, links}` envelope and RFC 9457 problem-details errors, and generated docs behind an admin-only gate.
- **2FA:** TOTP through Fortify, with a password re-check before enabling it or making new recovery codes. Recovery codes are shown once, when they're made, and the app only says how many are left. Opt-in per user, as the task allows; the README explains how to enforce it.
- **Ownership:** a user only ever sees or changes their own miners. Other users' miners answer 404, not 403, so IDs can't be probed.
- **Pool changes:** a dedicated `PATCH` endpoint changes only the pool URL. It is rate-limited per user and per IP, and every change (including the initial pool when a miner is added) writes an append-only audit row with user, time, old value, new value, IP, and user agent, in the same database transaction. Deleting an account deletes its miners and their audit rows with it.
- **Pool URL:** `stratum+tcp://` or `stratum+ssl://`, a valid host name or IP, an explicit port, and nothing else (no credentials, path, query, or fragment).
- **Avatars:** accepted only if the bytes decode as JPEG, PNG, or WebP within size and dimension limits, then re-encoded to a 512×512 WebP with a random name on the private disk and served by a controller with `nosniff`. The original bytes are never stored, so a disguised PHP file or polyglot can't survive, and nothing under the upload path is ever executable.
- **Databases:** SQLite for local setup and the default test run; PostgreSQL in production and in a CI job.
- **Deployment:** a single Ubuntu LTS server: nginx (only `index.php` reaches PHP-FPM), PHP 8.6-FPM, PostgreSQL, Let's Encrypt, UFW. Backups are pushed encrypted with a public key to object storage with object lock, by a user the web server can't impersonate.
- **Design:** dark-first "Copper Glass" look: warm graphite under a soft copper and gold glow, glass panels, ivory and taupe text, and one copper accent (logo, primary actions, the hashboard illustration), monospaced values for IPs and pool URLs, and clear status and audit visuals. Light mode is supported.

## How to use the checklists

- **Done when** covers work the agent can finish and verify. The agent ticks an item in the PR that completes it, after checking it, and gives the evidence in that PR. Once every item in a phase is ticked, the review starts automatically.
- **Needs Nour** covers decisions, accounts, and checks only Nour can do. Agents never tick these, and they don't hold up the review.
- Agents can clarify an item, but must not remove, weaken, or replace one without asking.
- Adding, removing, weakening, or replacing an item or a product decision gets a **Decision log** entry in the same commit. Clarifications don't.

## Phase 1: Foundation

**Goal:** a branded, hardened base app where users can register, sign in, and turn on TOTP 2FA, with agent tooling and CI that keep later phases honest.

### Done when

- [x] `AGENTS.md`, `.claude/` (settings, plugins, phase gate, phase review), and Laravel Boost's MCP server and skills are committed and work.
- [x] CI runs formatting, linting, TypeScript, Larastan, and the test suite on SQLite and PostgreSQL, plus `composer audit` and `npm audit`, and passes.
- [x] Production hardening is in place and tested: security headers, strict passwords, HTTPS-only cookies and generated URLs in production (the HTTP-to-HTTPS redirect is nginx's job, in Phase 3), and strict Eloquent models.
- [x] Registration, sign-in, and TOTP 2FA (enable, confirm, challenge, recovery codes) work and are covered by feature tests.
- [x] The app has its own name, logo, theme, landing page, and app shell, and looks finished in dark and light mode on desktop and mobile.

### Needs Nour

- [x] Look at the design and say if it fits.

## Phase 2: Miners, pool changes, and avatars

**Goal:** every Part 1 requirement of the task works and is proved by feature tests.

### Done when

- [x] A user can add a miner (name, IP address, pool URL, worker name) and list and view only their own miners.
- [x] A user can change the pool URL of their own miners only. The pool URL rule, the rate limit, and the audit log (user, time, old value, new value, IP) work, and the miner page shows the change history.
- [x] Feature tests prove that a user can't view or change another user's miner, and that a rejected or rate-limited change writes nothing.
- [x] A user can upload, replace, and remove a profile picture. A PHP file renamed to `.jpg` is rejected, a real image carrying PHP code is neutralized by re-encoding, and nothing uploaded can run; feature tests prove each case.

### Needs Nour

- [x] Try the main flows by hand with 2FA on.

## Phase 3: Code review, README, and submission

**Goal:** the repo answers Parts 2–4 of the task and is ready to make public.

### Done when

- [x] Part 2: every problem in the given code is listed with its effect, and the fixed version matches the app's real controllers.
- [ ] Part 3: the README explains setup, 2FA, and how to deploy on a fresh Ubuntu server (web server, PHP, SSL, firewall) with backups the web server can't read or delete, and `deploy/` holds the matching config.
- [ ] nginx answers plain HTTP with a 301 redirect to HTTPS (nothing else is served over HTTP), and the README shows how to check it.
- [ ] Avatar uploads up to the app's 2 MB limit reach Laravel: PHP's `upload_max_filesize` is above 2 MB, `post_max_size` is above that, and nginx's `client_max_body_size` is at least `post_max_size`. The server has PHP's `gd` (with WebP) and `exif` extensions. A file over 2 MB gets a message that names the limit before it's uploaded, so nginx's own error page never shows.
- [x] A PNG with an embedded sRGB color profile, as Photoshop exports, uploads as an avatar, and a feature test uploads such a file. If PHP's image decoder only warns about the profile, the app keeps the image instead of rejecting it.
- [ ] Part 4: the README names the AI tools used and gives at least one real example where the AI was wrong and how it was caught, taken from this build.
- [ ] The repo has been checked for secrets and private data and is ready to go public.

### Needs Nour

- [ ] Read the README, especially the AI workflow section, and adjust it to your own voice.
- [ ] Make the repo public and send the link to MM International.

## Decision log

Changes to the requirements or product decisions after they were first written, newest first, each one asked for by Nour. Clarifications aren't logged.

- **2026-12-09: Phase 3's avatar upload items can now be met as written** ([#37](https://github.com/Nolomon/rigwarden/pull/37)). nginx refuses a file far over 2 MB before the app sees it, so the browser now checks the size first, and the item gives the order of the server limits. The Photoshop PNG failure comes from the app treating decoder warnings as errors, so it's now an app fix with a feature test instead of a server check.
- **2026-12-09: Recovery codes are shown once** ([#32](https://github.com/Nolomon/rigwarden/pull/32)). They were viewable again after a password re-check. Now they're shown only right after 2FA is confirmed or new codes are made, the app shows how many are left, and a used code is removed instead of swapped for one the user never saw. Asked for by Nour after trying the app.
- **2026-12-09: Phase 3 checks avatar uploads on the server** ([#23](https://github.com/Nolomon/rigwarden/pull/23)). Two **Done when** items: nginx and PHP accept uploads up to the app's 2 MB limit and the server has `gd` and `exif`, and a Photoshop PNG uploads with the PHP packages the README installs. Both depend on server config, which Phase 3 writes. Answers Phase 2 review findings D3 and D4.
- **2026-12-09: Deleting an account deletes its pool-change history** ([#21](https://github.com/Nolomon/rigwarden/pull/21)). Audit rows stay append-only, except that deleting an account deletes the user's miners and their audit rows by database cascade, so the owner's data leaves with the owner. Answers Phase 2 review finding D1.
- **2026-12-09: HTTP-to-HTTPS redirect moved to the Phase 3 deploy** ([#12](https://github.com/Nolomon/rigwarden/pull/12)). Phase 1 no longer asks the app to redirect plain HTTP; Phase 3 asks nginx to answer it with a 301. Plain HTTP reaches nginx before the app, so the redirect belongs in the server config.
