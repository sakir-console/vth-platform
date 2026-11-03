# VTH Platform

VTH (Virtual Tutorial Home) is a curriculum-aligned digital learning platform
for primary-level students in Bangladesh, starting with NCTB Class 3. It aims
to behave like a structured digital private tutor: explain, check
understanding, find the concept behind a mistake, remediate, reassess and
track concept-level mastery.

This repository contains the Laravel 13 REST API and the Vue 3 (TypeScript)
web application. A future Flutter app will use the same `/api/v1` API.

**Status:** Phase 1C — password-based identity and authentication (web
sessions, Flutter-compatible tokens, `/api/v1/me`). Institutes, roles and
dashboards arrive in Phases 1D and 1E; signed-in accounts currently see an
"account setup required" page. V1 has no OTP or SMS.

## Requirements

- PHP 8.3 with `pdo_mysql`, `mbstring`, `intl`, `openssl`, `fileinfo`
- Composer 2
- Node.js 24 (≥ 22.12) and npm
- MySQL 8.4 (not needed until Phase 1C)

## Setup

```sh
composer install
npm ci
cp .env.example .env
php artisan key:generate
```

Database credentials are entered into `.env` by the project owner. Do not run
migrations until they are approved (see `docs/database-safety.md`).

## Running locally

Run the Laravel server and the Vite dev server in two terminals:

```sh
php artisan serve --host=localhost --port=8000
```

```sh
npm run dev
```

Then open <http://localhost:8000>. (`composer dev` relies on
`@laravel/multiplex`, which is not available on Windows.)

## Checks

```sh
php artisan test
vendor/bin/pint --test
npm run typecheck
npm test
npm run format:check
npm run build
composer audit
npm audit
```

Browser tests (design parity against `tests/e2e/parity/reference`, the in-repo copy of `D:\VTH-Frontend`, interactions, routes
and accessibility) use Playwright with a project-local Chromium:

```sh
npm run test:e2e:install
```

```sh
npm run build && npm run test:e2e
```

Run a single project with `npm run test:e2e -- --project=e2e` (interactions,
routes, accessibility), `--project=auth` (full-stack sign-in against
`vth_platform_test`) or `--project=parity` (captures the reference first).

Database-backed tests use `vth_platform_test` only (see
`docs/database-safety.md`).

## Documentation

- [Architecture](docs/architecture.md)
- [API conventions](docs/api-conventions.md)
- [Localization](docs/localization.md)
- [Database safety](docs/database-safety.md)
- [Decision log](docs/decisions.md)
- [Design migration](docs/design-migration.md)
- [English copy review](docs/english-copy-review.md)

## Design reference

The approved static design lives in `D:\VTH-Frontend` and is treated as a
read-only visual reference. Phase 1B migrated it into Vue components; the
Playwright `parity` project compares the two screenshot by screenshot.
Parity uses the in-repo copy `tests/e2e/parity/reference/`, which differs from
the original only by owner-approved wording and the owner-approved credit strip
(see `docs/design-migration.md`).
