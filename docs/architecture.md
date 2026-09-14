# VTH Platform — Architecture

VTH (Virtual Tutorial Home) is a curriculum-aligned digital tutor for primary
students in Bangladesh, starting with NCTB Class 3. This document describes the
technical shape of the platform and is updated at the end of every phase.

**Current phase:** 1B — Existing design migration (complete, awaiting review).
Phase 1A (foundation) is accepted. See `docs/design-migration.md` for the
homepage and login migration.

## System overview

```
Browser (Vue SPA) ──same-origin cookies──┐
                                         ├──> Laravel 13 ──> MySQL 8.4
Flutter app (future) ──Bearer tokens─────┘      /api/v1 (REST, JSON)
```

- One Laravel application serves both the REST API (`/api/v1`) and the Blade
  shell that boots the Vue application for every other browser route.
- All business rules, validation and authorization live in Laravel. The Vue
  client and the future Flutter client are presentation layers over the same API.
- There is no Inertia, no starter kit and no server-rendered business UI.

## Technology (resolved versions)

| Layer | Package | Version |
| --- | --- | --- |
| Runtime | PHP | 8.3.26 |
| Framework | laravel/framework | 13.31.0 (skeleton 13.10.1) |
| API auth | laravel/sanctum | 4.3.3 (foundation only) |
| Tests | pestphp/pest, pest-plugin-laravel, phpunit | 4.7.8, 4.1.0, 12.5.33 |
| Formatting | laravel/pint | 1.32.1 |
| Database | MySQL | 8.4.3 LTS (not used in Phase 1A) |
| UI | vue, vue-router, pinia, vue-i18n | 3.5.42, 4.6.4, 3.0.4, 11.4.10 |
| Build | vite, laravel-vite-plugin, @vitejs/plugin-vue | 8.3.0, 3.2.0, 6.0.9 |
| Types | typescript, vue-tsc | 5.9.3, 3.3.11 |
| Frontend tests | vitest, @vue/test-utils, jsdom | 4.1.11, 2.4.6, 29.1.1 |
| Formatting | prettier | 3.9.6 |
| Browser tests | @playwright/test, playwright-core, Chromium headless shell | 1.62.1, 1.62.1, 151.0.7922.34 |
| Accessibility tests | @axe-core/playwright, axe-core | 4.13.0, 4.13.0 |
| Font | Hind Siliguri 400/500/600/700 (self-hosted WOFF2, SIL OFL 1.1) | Google Fonts v14 files |

## Repository layout

```
app/
  Http/Controllers/Api/V1/   platform-level API controllers (MetaController)
  Http/Controllers/Web/      SpaPageController (shell pages, real 404)
  Http/Middleware/           SetRequestLocale, EnsureVisualFixturesEnabled
  Support/Api/               ApiErrorCode, ApiExceptionRenderer
  Support/Database/          DestructiveDatabaseGuard
  Support/Web/               SpaShell (route metadata), VisualFixtures
  Modules/                   domain modules — created only when their phase starts
bootstrap/app.php            routing, middleware, exception rendering
config/vth.php               supported locales, API version
lang/{bn,en}/                backend messages and server page metadata
resources/views/app.blade.php  SPA shell (metadata, pre-paint theme script)
resources/css/               base/ (tokens, fonts, base, shared), site/, home/, auth/
resources/fonts/             self-hosted Hind Siliguri + licence and provenance
resources/images/            originals/ (never served) and derived/ (served)
resources/js/                Vue application (TypeScript)
  api/ components/{ui,site,home,auth,forms} composables/ content/ directives/
  fixtures/ i18n/ layouts/ pages/ router/ stores/ utils/ test-utils/
routes/api.php → routes/api/v1.php
routes/web.php               public pages, legacy redirects, fixtures, 404 fallback
scripts/                     playwright.mjs (project-local browsers), images/build-derivatives.php
tests/{Unit,Feature,Arch}    Pest
tests/e2e/                   Playwright: parity/, interactions/, routes/, a11y/, support/
docs/                        architecture, conventions, design migration
```

## Modular monolith

The platform grows as one deployable application divided into domain modules:

| Module | Phase | Responsibility |
| --- | --- | --- |
| IdentityAccess | 1C | users, identities, OTP challenges, sessions and tokens, contexts |
| Notification | 1C | SMS sender contract (array and log drivers), later in-app notifications |
| Institute | 1D | applications, institutes, memberships, features, delegation, histories |
| Academic | 2 | sessions, academic levels, sections, subjects, assignments, enrolments |
| Curriculum | 3 | curricula, versions, chapters, topics, learning concepts |
| Content | 3 | content, versions, blocks, media, scopes, review and publishing |
| Learning | 4 | lesson player progress, confusion records, mastery, remediation |
| Assessment | 5 | questions, misconceptions, assessments, attempts |
| Analytics | 5 | reporting read models |

Rules:

1. A module folder is created only when its phase starts. No placeholder folders.
2. Each module follows the same internal layout: `ModuleServiceProvider`,
   `routes/api_v1.php`, `Models`, `Enums`, `Actions`, `Policies`,
   `Http/{Controllers,Requests,Resources}`.
3. Controllers are thin: validate with Form Requests, authorize with Policies,
   delegate to Actions or Services, return API Resources. Never return raw models.
4. Modules communicate through public Actions and Events, not through each
   other's internals.
5. All migrations stay in `database/migrations` in one ordered timeline.
6. Architecture tests (`tests/Arch`) enforce the rules that can be automated.

## Request flow

**Browser page load** — `GET /` or `/login` → `SpaPageController` →
`resources/views/app.blade.php` with route metadata (Bangla `lang`, title,
description, Open Graph, pre-paint theme script, Vite assets; no session) →
Vue boots, the router resolves the page. Unknown public paths receive the same
shell with HTTP 404 and not-found metadata.

**API request** — `GET /api/v1/...` → global `SetRequestLocale` (Accept-Language)
→ `api` middleware group (Sanctum stateful handling for first-party browser
requests) → controller → JSON. Any exception becomes the error envelope via
`ApiExceptionRenderer` (see `api-conventions.md`).

## Frontend architecture

- **Router** (`resources/js/router`): lazy-loaded pages (`/`, `/login`, the
  local/testing login fixture route, not found); `meta.metaKey` drives the
  localized title, description and Open Graph tags (`useDocumentMeta`). Hash
  links scroll with the design's header offset. Role-aware guards arrive in
  Phase 1C/1E.
- **Layouts**: `PublicLayout` (header, search, drawer, footer, back-to-top) and
  `AuthLayout` (brand panel and sign-in card). Dashboards will get their own.
- **Pinia** (`resources/js/stores`): `locale` and `theme` (`vth-theme`, same
  key and pre-paint behaviour as the approved design). Auth and context stores
  arrive in Phase 1C.
- **Design system**: approved CSS split per component (see
  `design-migration.md`), shared UI components in `components/ui`, structural
  homepage data in `content/home.ts`, scroll reveal as `v-reveal`.
- **i18n** (`resources/js/i18n`): Bangla source messages, English secondary,
  Bangla fallback. No visible text is hard-coded in components.
- **API client** (`resources/js/api/client.ts`): the only HTTP entry point.
  Same-origin credentials, XSRF header on state-changing requests,
  `Accept-Language` from the locale store, failures normalised to `ApiError`
  with a stable `code`. Tokens are never stored in the browser.

## Authentication direction (Phase 1C, not implemented)

- Web: Sanctum cookie sessions (`statefulApi()` is already enabled).
- Flutter: Sanctum personal access tokens issued by the same business actions.
- Guardians: phone + OTP (replaceable SMS provider; array driver for tests, log
  driver for local only, refused in production).
- Instructors and Institute Admins: phone or email + password.
  Global Admin: email + password. Staff sign-in lives at `/staff/login`.

## Multi-institute direction (Phase 1D, not implemented)

Shared database; institute scope is derived server-side from the authenticated
membership, never from client input; scopes fail closed; cross-institute access
returns a response that does not reveal whether a record exists
(`resource.not_found`).

## Testing

| Suite | Tool | Command |
| --- | --- | --- |
| PHP unit, feature, architecture | Pest | `php artisan test` |
| PHP formatting | Pint | `vendor/bin/pint --test` |
| Types | vue-tsc | `npm run typecheck` |
| Frontend unit and component | Vitest | `npm test` |
| Frontend formatting | Prettier | `npm run format:check` |
| Production build | Vite | `npm run build` |
| Browser: design parity, interactions, routes, accessibility | Playwright + axe | `npm run build && npm run test:e2e` |

Browser tests need the Chromium headless shell once: `npm run test:e2e:install`
(installed inside `node_modules`, never globally). They start a read-only
server for `D:\VTH-Frontend` (override with `VTH_REFERENCE_DIR`) and
`php artisan serve` with `APP_ENV=testing`.

Database-backed tests are opt-in per file and restricted to `vth_platform_test`
(see `database-safety.md`). Phase 1A tests never open a database connection.
