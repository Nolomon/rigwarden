# Rigwarden: agent guide

Rigwarden lets a signed-in user manage their crypto-mining machines (miners): add them, repoint them to another pool, and see an audit trail of every pool change. It is a take-home task for MM International that must read as production code. `PLAN.md` holds the requirements and product decisions.

## Stack

Laravel 13 on PHP 8.6, Inertia 3 + React 19 + TypeScript, Tailwind 4 with shadcn/ui, Fortify (TOTP 2FA, passkeys), Pest 5, Larastan. SQLite locally and in tests; PostgreSQL in production and in CI. No public API: the Inertia UI is the only client, so session auth and CSRF are the only auth surface.

## Layout

- `app/Actions` — one class per state-changing use case (for example `Miners/ChangeMinerPool`). Controllers stay thin: validate (Form Request), authorize (Policy), call an action, redirect.
- `app/Http/Requests` — all input validation. Reuse rules from `app/Rules` instead of repeating regexes.
- `app/Policies` — ownership checks. Deny with `Response::denyAsNotFound()` so other users' records look missing (404), not forbidden (403).
- `app/Support` — small framework-agnostic helpers (image re-encoding).
- `resources/js/pages` — Inertia pages. Shared UI lives in `resources/js/components`; shadcn primitives in `components/ui` are generated, don't hand-edit them beyond theming.
- `deploy/` — server config referenced by the README (nginx, backups). Keep it in sync with the README.

## Rules

- American English in code, comments, docs, and UI copy.
- Security first: validate every input in a Form Request, authorize every record access through a Policy, never trust client file names or MIME types, never mass-assign `user_id`, and never log secrets, 2FA secrets, or recovery codes.
- Every pool change goes through `ChangeMinerPool`, which writes the audit row in the same transaction. Audit rows are append-only: never add update or delete paths for them. The one exception is deleting an account, which deletes the user's miners and their audit rows by database cascade: the owner's data leaves with the owner.
- Uploaded images are decoded and re-encoded server-side, stored on the private disk under a generated name, and served by a controller with `nosniff`. Never move an upload into `public/`.
- Every bug fix and every security rule gets a feature test. Don't weaken or delete a test to make a change pass.
- Deployment target is a single Ubuntu LTS server (nginx, PHP-FPM, PostgreSQL), not Laravel Cloud; ignore the Laravel Cloud deployment note in the Boost block below.

## Checks

- `composer ci:check` — Vite+ lint/format, TypeScript, Pint, Larastan, and Pest. Run it before pushing.
- `composer lint` and `npm run check:fix` fix formatting.
- CI (`.github/workflows/ci.yml`) runs the same checks plus the test suite on PostgreSQL, `composer audit`, and `npm audit`.

## Phases

`PLAN.md` says what each phase must achieve. When Nour asks for a phase:

1. Check that the previous phase is merged or that Nour asked to stack on it. If its **Needs Nour** decisions block this phase, say what's missing and stop.
2. Build it as small stacked PRs on the previous phase's top branch (or `main` once merged). Name branches `phase<N>/<two-digit number>-<name>`. Being asked to build a phase allows committing, pushing its new branches, and opening and linking its PRs. It doesn't allow merging, or force-pushing without asking.
3. Draft every commit message with the `commit_msg` skill. Tick a **Done when** item only in the PR that completes it, after checking it, and put the evidence in that PR. Never tick **Needs Nour** items.
4. Push each branch and open its PR with a body that says what changed, why, and how to verify it. When all are open, add them to the repo's single GitHub Stack, bottom to top, with `gh stack link <PR numbers>`.
5. Once every **Done when** item is ticked, a Stop hook asks you to run the `phase-review` skill. Run it as it is: don't add context, review the phase yourself, or change files while it runs. Don't dispute or edit its report; give Nour its summary.
6. Nour reviews the report and merges by merging a phase's **top** PR. A `review-fixes` branch holds only the review's own fixes: never add commits to it.
7. Build each change Nour asks for after the review on its own branch on top of the stack, named `phase<N>/<next two-digit number>-<name>`, and run the checks. Open its PR as in step 4, say in its body which review finding it answers or that it's a new request, and link it into the stack. The new branch becomes the phase's top, so the Stop hook runs the review again: build every change Nour asked for before you stop, so one review covers them all.
8. Change requirements or **Product decisions** in `PLAN.md` only when Nour asks, and add an entry to its **Decision log** in the same commit. While a phase is being built, put the change in the PR whose code depends on it. After the phase's review, put it on its own branch as in step 7. Once the phase is merged, put it in the bottom PR of the next phase that isn't merged, with any code it needs as a **Done when** item there, or on a branch off `main` if no phase is open. Leave a merged phase's ticked items as they are, except to clarify them.

<laravel-boost-guidelines>
=== foundation rules ===

# Laravel Boost Guidelines

## Foundational Context

This application is a Laravel application running on PHP 8.6. Always use the APIs that match the installed major version of each package — do not assume a version.

Before relying on a package's API, confirm its installed version:
- PHP packages: run `composer show --direct` to list direct dependencies with versions, or `composer show <vendor/package>` for a single package.
- JS packages: check `package.json` for the installed versions.

## Skills Activation

This project has domain-specific skills available in `**/skills/**`. You MUST activate the relevant skill whenever you work in that domain — don't wait until you're stuck.

## Conventions

- You must follow all existing code conventions used in this application. When creating or editing a file, check sibling files for the correct structure, approach, and naming.
- Use descriptive names for variables and methods. For example, `isRegisteredForDiscounts`, not `discount()`.
- Check for existing components to reuse before writing a new one.

## Verification Scripts

- Do not create verification scripts or tinker when tests cover that functionality and prove they work. Unit and feature tests are more important.

## Application Structure & Architecture

- Stick to existing directory structure; don't create new base folders without approval.
- Do not change the application's dependencies without approval.

## Frontend Bundling

- If a frontend change doesn't show in the UI or you get a "Unable to locate file in Vite manifest" error, run `npm run build` or ask the user to run `npm run dev` or `composer run dev`.

## Documentation Files

- You must only create documentation files if explicitly requested by the user.

=== boost rules ===

# Laravel Boost

## Tools

- Laravel Boost is an MCP server with tools designed specifically for this application. Prefer Boost tools over manual alternatives like shell commands or file reads.
- Use `database-query` to run read-only queries against the database instead of writing raw SQL in tinker.
- Use `database-schema` to inspect table structure before writing migrations or models.
- Use `get-absolute-url` to resolve the correct scheme, domain, and port for project URLs. Always use this before sharing a URL with the user.
- Use `browser-logs` to read browser logs, errors, and exceptions. Only recent logs are useful, ignore old entries.

## Searching Documentation (IMPORTANT)

- Use `search-docs` before changes that depend on Laravel ecosystem APIs, behavior, configuration, or version-specific syntax. Skip it for copy-only edits and other changes where package documentation is irrelevant. Reuse sufficient results already in context instead of searching again.
- Pass a `packages` array to scope results when you know which packages are relevant.
- Use multiple broad, topic-based queries: `['rate limiting', 'routing rate limiting', 'routing']`. Expect the most relevant results first.
- Do not add package names to queries because package info is already shared. Use `test resource table`, not `filament 4 test resource table`.

### Search Syntax

1. Use words for auto-stemmed AND logic: `rate limit` matches both "rate" AND "limit".
2. Use `"quoted phrases"` for exact position matching: `"infinite scroll"` requires adjacent words in order.
3. Combine words and phrases for mixed queries: `middleware "rate limit"`.
4. Use multiple queries for OR logic: `queries=["authentication", "middleware"]`.

## Project Rules

- This project contains committed, area-grouped rules in `.ai/rules` when that directory exists, including path-scoped framework guidelines under `.ai/rules/boost`. Before you enter plan mode or create/edit any file, you MUST first: open @.ai/rules/index.md (it maps file globs to rule files), read every rule file whose globs cover the path(s) in scope, and run `grep -rin 'keyword' .ai/rules` to catch what a path match alone misses. Do not write code until you have read and are following every matching rule. If `.ai/rules` does not exist, continue without it.

## Artisan

- Run Artisan commands directly via the command line (e.g., `php artisan route:list`). Use `php artisan list` to discover available commands and `php artisan [command] --help` to check parameters.
- Inspect routes with `php artisan route:list`. Filter with: `--method=GET`, `--name=users`, `--path=api`, `--except-vendor`, `--only-vendor`.
- Read configuration values using dot notation: `php artisan config:show app.name`, `php artisan config:show database.default`. Or read config files directly from the `config/` directory.

## Tinker

- Execute PHP in app context for debugging and testing code. Do not create models without user approval, prefer tests with factories instead. Prefer existing Artisan commands over custom tinker code.
- Always use single quotes to prevent shell expansion: `php artisan tinker --execute 'Your::code();'`
  - Double quotes for PHP strings inside: `php artisan tinker --execute 'User::where("active", true)->count();'`

=== php rules ===

# PHP

- Always use curly braces for control structures, even for single-line bodies.
- Use PHP 8 constructor property promotion: `public function __construct(public GitHub $github) { }`. Do not leave empty zero-parameter `__construct()` methods unless the constructor is private.
- Use explicit return type declarations and type hints for all method parameters: `function isAccessible(User $user, ?string $path = null): bool`
- Use TitleCase for Enum keys: `FavoritePerson`, `BestLake`, `Monthly`.
- Prefer PHPDoc blocks over inline comments. Only add inline comments for exceptionally complex logic.
- Use array shape type definitions in PHPDoc blocks.

=== deployments rules ===

# Deployment

- Laravel can be deployed using [Laravel Cloud](https://cloud.laravel.com/), which is the fastest way to deploy and scale production Laravel applications.

=== tests rules ===

# Test Enforcement

- Add or update tests for behavior and logic changes when a test provides meaningful regression coverage.
- Pure copy, styling, and layout-only changes do not require new or updated tests.
- When test coverage applies, run the affected tests and ensure they pass.
- Test the changed behavior and its important failure modes, but do not add tests beyond them.
- Read the `testing-best-practices` skill before writing tests.

=== inertia-laravel/core rules ===

# Inertia

- Inertia creates fully client-side rendered SPAs without modern SPA complexity, leveraging existing server-side patterns.
- Components live in `resources/js/pages` (unless specified in `vite.config.js`). Use `Inertia::render()` for server-side routing instead of Blade views.
- ALWAYS use `search-docs` tool for version-specific Inertia documentation and updated code examples.
- IMPORTANT: Activate `inertia-react-development` when working with Inertia client-side patterns.

# Inertia v3

- Use all Inertia features from v1, v2, and v3. Check the documentation before making changes to ensure the correct approach.
- New v3 features: standalone HTTP requests (`useHttp` hook), optimistic updates with automatic rollback, layout props (`useLayoutProps` hook), instant visits, simplified SSR via `@inertiajs/vite` plugin, custom exception handling for error pages.
- Carried over from v2: deferred props, infinite scroll, merging props, polling, prefetching, once props, flash data.
- When using deferred props, add an empty state with a pulsing or animated skeleton.
- Axios has been removed. Use the built-in XHR client with interceptors, or install Axios separately if needed.
- `Inertia::lazy()` / `LazyProp` has been removed. Use `Inertia::optional()` instead.
- Prop types (`Inertia::optional()`, `Inertia::defer()`, `Inertia::merge()`) work inside nested arrays with dot-notation paths.
- SSR works automatically in Vite dev mode with `@inertiajs/vite` - no separate Node.js server needed during development.
- Event renames: `invalid` is now `httpException`, `exception` is now `networkError`.
- `router.cancel()` replaced by `router.cancelAll()`.
- The `future` configuration namespace has been removed - all v2 future options are now always enabled.

=== laravel/core rules ===

# Do Things the Laravel Way

- Use `php artisan make:` commands to create new files (i.e. migrations, controllers, models, etc.). You can list available Artisan commands using `php artisan list` and check their parameters with `php artisan [command] --help`.
- If you're creating a generic PHP class, use `php artisan make:class`.
- Pass `--no-interaction` to all Artisan commands to ensure they work without user input. You should also pass the correct `--options` to ensure correct behavior.

### Model Creation

- When creating new models, create useful factories and seeders for them too. Ask the user if they need any other things, using `php artisan make:model --help` to check the available options.

## APIs & Eloquent Resources

- For APIs, default to using Eloquent API Resources and API versioning unless existing API routes do not, then you should follow existing application convention.

## URL Generation

- When generating links to other pages, prefer named routes and the `route()` function.

## Testing

- When creating models for tests, use the factories for the models. Check if the factory has custom states that can be used before manually setting up the model.
- Faker: Use methods such as `$this->faker->word()` or `fake()->randomDigit()`. Follow existing conventions whether to use `$this->faker` or `fake()`.
- When creating tests, make use of `php artisan make:test [options] {name}` to create a feature test, and pass `--unit` to create a unit test. Most tests should be feature tests.

=== wayfinder/core rules ===

# Laravel Wayfinder

Use Wayfinder to generate TypeScript functions for Laravel routes. Import from `@/actions/` (controllers) or `@/routes/` (named routes).

=== pint/core rules ===

# Laravel Pint Code Formatter

- If you have modified any PHP files, you must run `vendor/bin/pint --dirty --format agent` before finalizing changes to ensure your code matches the project's expected style.
- Do not run `vendor/bin/pint --test --format agent`, simply run `vendor/bin/pint --format agent` to fix any formatting issues.

=== pest/core rules ===

# Pest

- This project uses Pest. Create tests with `php artisan make:test --pest {name}`.
- Do not include the test suite directory in `{name}`. Use `SomeFeatureTest`, not `Feature/SomeFeatureTest`.
- Read the `testing-best-practices` skill for guidance on coverage, naming, structure, dependency isolation, and review.
- Do not delete tests or test files without approval. They are part of the application.

## Running Tests

- Run the narrowest set of tests that covers the change. Pass a file path or `--filter=testName` to `php artisan test --compact`.
- Rerun a test after each change to it.
- Run `vendor/bin/pest` to call the test runner directly. It accepts the same file path and `--filter=testName` arguments.

=== inertia-react/core rules ===

# Inertia + React

- IMPORTANT: Activate `inertia-react-development` when working with Inertia React client-side patterns.

</laravel-boost-guidelines>
