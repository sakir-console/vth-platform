# VTH Platform — Architecture

VTH (Virtual Tutorial Home) is a curriculum-aligned digital tutor for primary
students in Bangladesh, starting with NCTB Class 3. This document describes the
technical shape of the platform and is updated at the end of every phase.

**Current phase:** 1D-B — instructor applications, Institute Admin approval
and instructor accounts, and the instructor panel (implemented; migration of
`vth_platform` awaits a separate owner checkpoint). Phases 1A (foundation), 1B
(design migration, see `docs/design-migration.md`), 1C (password
authentication) and 1D-A (Global Admin, institute registration and approval)
are accepted.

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
| API auth | laravel/sanctum | 4.3.3 |
| Tests | pestphp/pest, pest-plugin-laravel, phpunit | 4.7.8, 4.1.0, 12.5.33 |
| Formatting | laravel/pint | 1.32.1 |
| Database | MySQL | 8.4.3 LTS |
| UI | vue, vue-router, pinia, vue-i18n | 3.5.42, 4.6.4, 3.0.4, 11.4.10 |
| Build | vite, laravel-vite-plugin, @vitejs/plugin-vue | 8.3.0, 3.2.0, 6.0.9 |
| Types | typescript, vue-tsc | 5.9.3, 3.3.11 |
| Frontend tests | vitest, @vue/test-utils, jsdom | 4.1.11, 2.4.6, 29.1.1 |
| Formatting | prettier | 3.9.6 |
| Browser tests | @playwright/test, playwright-core, Chromium headless shell | 1.62.1, 1.62.1, 151.0.7922.34 |
| Accessibility tests | @axe-core/playwright, axe-core | 4.13.0, 4.13.0 |
| Font | Hind Siliguri 400/500/600/700 (self-hosted WOFF2, SIL OFL 1.1) | Google Fonts v14 files |

No dependency was added in Phases 1D-A and 1D-B.

## Repository layout

```
app/
  Http/Controllers/Api/V1/   platform-level API controllers (MetaController)
  Http/Controllers/Web/      SpaPageController (shell pages, real 404)
  Http/Middleware/           SetRequestLocale, EnsureVisualFixturesEnabled
  Support/Api/               ApiErrorCode, ApiExceptionRenderer, RefusedRequest
  Support/Audit/             AuditLog, AuditRecorder (append-only, allow-listed properties)
  Support/Console/           InteractiveTerminal
  Support/Database/          DestructiveDatabaseGuard, ConcurrentTransaction
  Support/Web/               SpaShell (route metadata)
  Support/Localization/      Bengali digits (translator, validator, BengaliDigits)
  Modules/IdentityAccess/    1C: users, identities, sessions, tokens, /me
                             1D-A: Access/ (catalog enums, PlatformAccess, AccountAccess),
                             roles, permissions, platform role assignments, bootstrap command
  Modules/Institute/         1D-A: applications, documents, institutes, memberships,
                             1D-B: institute directory, instructor applications and accounts,
                             instructor workspace, AssignInstituteRole, InstituteAuthority
    Access/ Actions/ Console/ Documents/ Enums/ Http/{Controllers,Middleware,Requests,Resources}/
    Models/ Policies/ Rules/ Support/ routes/api_v1.php, InstituteServiceProvider
bootstrap/app.php            routing, middleware, exception rendering
config/vth.php               locales, API version, auth, platform, institute and instructor limits
lang/{bn,en}/                backend messages (api, auth, institutes, instructors, validation, web)
resources/views/app.blade.php  SPA shell (metadata, pre-paint theme script)
resources/css/               base/, site/, home/, auth/, panel/
resources/js/                Vue application (TypeScript)
  api/ components/{ui,site,home,auth,panel} composables/ content/ directives/
  i18n/ layouts/{Public,Auth,Panel}Layout
  pages/{auth,account,institutes,applications,admin,institute,instructors,instructor}
  router/ stores/ utils/ test-utils/
routes/api.php → routes/api/v1.php
routes/console.php           scheduled maintenance
routes/web.php               public pages, panel shells, legacy redirects, 404 fallback
tests/{Unit,Feature,Arch}    Pest (Helpers/, Support/CommittedTestData)
tests/e2e/                   Playwright: parity/, interactions/, routes/, a11y/, auth/, panels/, support/
docs/                        architecture, conventions, decisions, handoff
```

## Modular monolith

| Module | Phase | Responsibility |
| --- | --- | --- |
| IdentityAccess | 1C, 1D-A | users, identities, sessions and tokens, permission catalog, platform roles, account access description |
| Institute | 1D-A, 1D-B | institute applications and documents, institutes, memberships and their roles, institute directory, instructor applications, instructor accounts and workspace |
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
3. Controllers are thin: validate with Form Requests, authorize with Policies
   or gates, delegate to Actions, return resources or presenters. Never raw models.
4. Modules communicate through public Actions, models and extension points
   (for example `ContributesAccountAccess`), not through each other's internals.
5. All migrations stay in `database/migrations` in one ordered timeline.
6. Architecture tests (`tests/Arch`) enforce the rules that can be automated.

## Request flow

**Browser page load** — a known path (`/`, sign-in and account pages,
`/institutes/register`, `/applications/...`, `/admin/...`,
`/institute/{ULID}/...`, `/instructors/register`, `/instructor/applications/...`,
`/instructor/{ULID}`) → `SpaPageController` → Blade shell with route
metadata (no session) → Vue boots, the router resolves the page. Panel paths
with malformed record IDs and unknown paths receive the shell with HTTP 404.

**API request** — `SetRequestLocale` → `api` group (Sanctum stateful handling
for first-party browser requests) → route middleware → controller → JSON.
Exceptions become the error envelope (`api-conventions.md`).

## Frontend architecture

- **Router**: lazy pages; `meta.metaKey` drives localized metadata;
  `requiresAuth`, `guestOnly`, `authenticatedRedirect`, `context`
  (`platform` or `institute`) and `permission` (an institute permission from
  `/me`) drive the navigation guards. Record parameters must be ULIDs. Guards
  are navigation only; the API authorises every request.
- **Layouts**: `PublicLayout`, `AuthLayout` (sign-in and account pages) and
  `PanelLayout` (registration, applicant pages, Global Admin, Institute Admin
  and instructor panels). Workspace links come from `/api/v1/me` contexts: one
  link per institute and role.
- **Panel components** (`components/panel`): accessible form fields, status
  badges with text, alerts, tables, pagination, focus-trapped confirmation
  dialog, document list and uploader, history timeline, institute fields form,
  institute directory picker (radio group), instructor application form and the
  one-time temporary password dialog.
- **Pinia**: `locale`, `theme`, `auth` (account, contexts, platform/institute
  context and institute permission helpers). Temporary passwords are never
  stored in Pinia or browser storage.
- **i18n**: namespaces `common`, `home`, `auth`, `meta`, `panel`,
  `applications`, `admin`, `institute`, `instructors`; Bangla source, English secondary,
  Bangla fallback. Division and district keys are shared with the API
  (`resources/js/content/bd-locations.json`).
- **API client**: the only HTTP entry point (JSON or multipart), same-origin
  credentials, XSRF header, `Accept-Language`, errors normalised to `ApiError`.
  Tokens are never stored in the browser.

## Authentication (Phase 1C)

V1 has **no OTP or SMS**. Every account signs in with a password:

| Account | Identifier | Page |
| --- | --- | --- |
| Guardian | Bangladesh mobile number | `/login` |
| Student | Platform-wide username | `/login` |
| Instructor, Institute Admin, applicant | Mobile number or email | `/staff/login` |
| Global Admin | Email | `/staff/login` |

- Identity first: `users` has no role column; `user_identities` holds
  normalised identifiers (binary collation, unique per type).
- One credential check serves both channels; unknown identifiers, wrong
  passwords and inactive accounts get the same 422 `auth.invalid_credentials`.
- Web: Sanctum cookie session, regenerated on sign-in and on self-registration.
- Tokens: `POST /api/v1/auth/tokens` returns a `vth_` token once; 90-day
  expiry, at most 10 per user. See "Access control" for abilities.
- Every authenticated request re-checks the account status; a required
  password change blocks everything except reading the account, changing the
  password, preferences and sign-out.
- Rate limits per IP and per identifier; `login_histories` pruned after 180 days.
- Password rules: 8+ characters, at most 72 UTF-8 bytes, common-password list,
  no reuse of the account's identifiers. No self-service reset in V1.

## Access control (Phases 1D-A and 1D-B)

Separate states, never inferred from each other:

| State | Where |
| --- | --- |
| Account authentication status | `users.status` |
| Application status | `institute_applications.status` |
| Instructor application status | `instructor_applications.status` |
| Institute status | `institutes.status` |
| Membership status | `institute_memberships.status` |
| Identity verification | `user_identities.verified_at` (null in V1; approval never sets it) |

- **Catalog**: `roles` (scope `platform` or `institute`), `permissions`,
  `role_permissions`. Code enums (`RoleKey`, `PermissionKey`) mirror the
  catalog; a data migration inserts it and a test keeps both equal.
- **Global Admin** is a platform role (`platform_role_assignments`, revocation
  keeps history, one active assignment per user and role).
  **Institute Admin** is an institute role on a membership
  (`institute_membership_roles`). **Instructor** is an institute role on a
  membership. A user may hold memberships of several institutes, and a
  membership may hold several roles. `AssignInstituteRole` is the only writer
  of membership roles and refuses platform-scoped roles.
- **Instructor baseline**: only `institute.instructor_workspace.view` (deny by
  default). No class or student access exists before Phase 2 assignments.
  Institute Admins hold `institute.instructor_applications.view|request_information|decide`,
  `institute.instructor_accounts.create` and, separately,
  `institute.instructor_credentials.reissue`.
- **Permissions**: one Laravel gate per platform permission; institute
  permissions come from the membership's roles (`InstituteAccess`). There is
  **no `Gate::before` bypass**: a Global Admin has no access inside an
  institute without a membership. Future feature limits and instructor
  delegation narrow the role baseline in `InstituteAccess::permissions`.
- **Token abilities** are checked together with permissions. Tokens always get
  the standard account abilities; clients may request
  `institute-applications:read|write`, `instructor-applications:read|write`,
  `institute:read|write` and `platform:read|write` (platform abilities only
  for accounts holding a platform role when the token is issued). Abilities are
  only a ceiling: every request also needs the current membership and
  permission, and institute writers re-check both under a shared lock inside
  their transaction (`InstituteAuthority`). Existing tokens are never widened — after
  becoming an Institute Admin or Global Admin, or after a required password
  change, a client issues a new token. Browser sessions are not
  ability-restricted.
- **Context selection is part of the path.** Institute Admin endpoints are
  `/api/v1/institutes/{institute}/...`; `ResolveInstituteMembership` looks up
  the signed-in user's own membership for that institute on every request.
  Not a member → 404; membership, institute or account not active → 403
  (`institute.membership_inactive`, `auth.account_suspended`). No context is
  stored in the session, so switching context cannot grant access and web and
  token clients behave identically. A client-supplied `institute_id` is never read.
- `/api/v1/me` adds `roles`, `memberships` (with `usable`), `contexts`
  (institute contexts carry the membership's `roles`), `default_context`,
  `permissions` (per scope), `applicant` and `instructor_applicant`
  (`AccountAccess` collects them from tagged contributors).

## Institute registration and approval (Phase 1D-A)

**Registration.** A new visitor creates an active account (own password,
unverified identifiers) and a draft in one transaction and gets a web session.
An identifier that already exists is refused (422 on `identifier`); nothing is
attached to that account and its password is not touched. Signed-in users
create drafts with their existing account. Applicants hold no institute
privileges before approval; an application's status never changes the
account status.

**Lifecycle** (actors in brackets; every step writes a status-history row and
an audit record; writes are pinned to `version`):

| From | To | Actor |
| --- | --- | --- |
| — | draft | applicant (at most 3 open applications) |
| draft, more_information_required | pending_global_approval | applicant (submit / resubmit) |
| pending_global_approval | more_information_required | Global Admin (visible message) |
| pending_global_approval | approved | Global Admin |
| pending_global_approval, more_information_required | rejected | Global Admin (visible reason) |
| draft, pending_global_approval, more_information_required | withdrawn | applicant |

`approved`, `rejected` and `withdrawn` are final. `pending_verification` is
not stored: in V1 it is the synchronous submission check (required fields,
contact and EIIN format, at least one document). A reviewer never decides on
their own application. Applicant-visible notes and internal notes are
separate columns; internal notes appear only on platform endpoints.

**EIIN and contacts.** The EIIN is optional (many primary schools have none).
It is normalised to a digit string with leading zeros (Bangla digits,
spaces and hyphens accepted; no fixed length) and only format-checked — never
officially verified. Registered institutes have a unique EIIN (including
soft-deleted ones); one applicant may have one open application per EIIN
(generated column `open_eiin` + unique index); different applicants may apply
for the same EIIN and reviewers see the conflict. Institute contact phone and
email are institute data, separate from sign-in identifiers; landlines are
accepted (`+880` plus 8–10 national digits).

**Atomic approval** (`ApproveApplication`, one transaction): lock the
applicant and the application; check status, version, self-review, applicant
account status and completeness; lock-check the EIIN; create the institute,
the active membership and the Institute Admin role; mark approved; write
history and audit. Unique indexes (institute EIIN, `source_application_id`,
membership per user and institute) make repeated or concurrent approval fail
without partial records. The applicant's account status and identity
verification are never changed.

**Concurrency.** Lock order for every writer: users → institute_applications
→ institute_application_documents → institutes → instructor_applications →
institute_memberships.
`ConcurrentTransaction` retries deadlocks and lock-wait timeouts up to three
times, then answers 409 `resource.conflict`.

**Relationships.** `institutes.source_application_id` references the approved
application (one way only, unique); memberships reference their source
application. Applications do not reference institutes, so there is no
circular foreign key.

## Instructor onboarding (Phase 1D-B)

**Directory.** `GET /institute-directory?q=` (public, 60/minute per IP) lists
at most 20 active institutes whose setup is complete, matching the name
(Bangla or English) or the exact normalised EIIN. Results carry name, type and
location only — never the EIIN, contact details or people.

**Self-service.** A new visitor creates an active account (own password,
unverified identifiers) and an application in one transaction and gets a web
session; an existing identifier is refused and nothing is attached or
changed. Signed-in accounts apply without any credential or identifier in the
request. The requested institute is only the application's target: it is
re-validated under lock and never used as an access context. Applicants hold
no institute access before approval; the application never changes the
account status.

**Lifecycle** (every step writes a status-history row and an audit record;
writes are pinned to `version`):

| From | To | Actor |
| --- | --- | --- |
| — | pending_institute_approval | applicant (declaration; at most 3 open, 1 per institute) |
| — | approved (origin `institute_admin`, no declaration) | Institute Admin creating an account |
| pending_institute_approval | more_information_required | Institute Admin (visible message) |
| more_information_required | pending_institute_approval | applicant (response note, declaration) |
| pending_institute_approval | approved | Institute Admin |
| pending_institute_approval, more_information_required | rejected | Institute Admin (visible reason) |
| pending_institute_approval, more_information_required | withdrawn | applicant |

`approved`, `rejected` and `withdrawn` are final; rejected or withdrawn
applicants may apply again. An Institute Admin never decides their own
application. Applicant contact details appear in full only in the reviewer
detail and masked in reviewer lists; internal notes only to reviewers.

**Atomic approval** (`ApproveInstructorApplication`): lock the applicant, the
institute (active and set up), the application and the applicant's
membership; re-check status, version, self-review, the reviewer's own
permission and the applicant's account; create an active membership or use the
existing active one (a suspended or revoked membership is refused, never
reactivated); grant the Instructor role; write history and audit. The account
status, password and identity verification never change.

**Admin-created accounts** (`CreateInstructorAccount`, after the admin
confirms their own password): an active account with a 16-character
server-generated temporary password (72-hour expiry, forced change),
unverified identifiers, an approved `institute_admin` record without a
declaration, an active membership and the Instructor role, in one transaction.
The password is returned once with `Cache-Control: no-store` and shown once in
a dialog; it is never logged, audited or stored in the browser. An identifier
that belongs to any account is refused (422) and audited with identity types
only.

**Reissue** (`ReissueInstructorTemporaryPassword`, separate permission,
current password): only for an active account that never changed its
password whose single membership (this institute, admin-created, Instructor
only) and single instructor record came from this institute's admin workflow,
with no institute application and no platform assignment. Checked on locked
rows; revokes the account's sessions and tokens; otherwise 409.

**Instructor panel.** `GET /institutes/{institute}/instructor-workspace`
returns the institute, the person's own profile (masked identifiers), the
membership and the approval with visible history. No teaching statistics or
academic data.

## Documents (Phase 1D-A)

- PDF, JPG/JPEG, PNG; at most 5 MB each; 5 active files per application
  (uploads in progress count) and 15 rows including removed ones.
- The permitted extension, the MIME type detected from the content (`finfo`)
  and the file signature must agree; images must decode within 12,000 px.
- Stored unchanged on the private `institute_documents` disk at
  `{application ULID}/{document ULID}`; the original filename is cleaned
  display metadata only (NFC, no control, bidi or path characters).
- Laravel's local-disk `/storage/{path}` GET and PUT routes are disabled
  (`local.serve = false`); no disk has a URL; there are no signed links.
- **Upload in three steps**: reserve an `uploading` row under the application
  lock → write the file outside the transaction → finalise under the lock,
  re-checking that the application is still editable and the reservation
  still exists. Failures delete the row and the file. Submission, withdrawal
  and deletion are refused while a reservation exists.
- **Deletion**: never-submitted documents are deleted with their file;
  submitted documents are marked removed and kept for reviewers.
- **Cleanup** (`vth:institute-documents:clean`, hourly): stale reservations
  (60 min), never-submitted files of applications withdrawn more than 30 days
  ago, and unreferenced files older than 24 hours. Submitted documents are
  retained until a retention policy is decided.
- **Downloads** stream only after authorisation (owner or
  `platform.institute_application_documents.view`) with `Content-Disposition:
  attachment` (UTF-8 and ASCII names), `X-Content-Type-Options: nosniff`,
  `Content-Security-Policy: default-src 'none'; sandbox`,
  `Cache-Control: private, no-store`, `Referrer-Policy: no-referrer` and
  `Cross-Origin-Resource-Policy: same-origin`. Reviewer downloads are audited.
- **Malware scanning is a production-readiness requirement**; every document
  records `scan_status = not_scanned` and reviewers are warned.

## Audit (Phase 1D-A)

`audit_logs` is append-only and has no foreign keys so records outlive their
subjects. `AuditRecorder` accepts only allow-listed properties (identifiers,
statuses, changed field names, MIME type, size, checksum, role key,
environment); passwords, credentials, document contents, filenames, notes,
reasons and contact details are rejected. Recorded events include Global
Admin bootstrap and password reissue, self-registration, application
creation, updates, submission, resubmission, information requests, approval,
rejection, withdrawal, document upload, deletion, removal, download and
cleanup, institute creation, membership creation, role assignment and setup
completion. Phase 1D-B adds instructor application submission, resubmission,
information requests, approval, rejection and withdrawal, accounts created by
an Institute Admin, refused account creation, record creation and temporary
password reissue.

## Global Admin bootstrap (Phase 1D-A)

`php artisan vth:platform:bootstrap-global-admin --email=...` (server console
only; no endpoint):

- refuses unless output is an interactive terminal; in production also needs
  `--confirm-production` and an explicit confirmation;
- creates the first Global Admin only: an active account with a 24-character
  temporary password (hash stored, expires after 24 hours, must be changed at
  first sign-in), an unverified email identity, the platform role assignment
  and an audit record, in one transaction serialised by a lock on the role row;
- running it again for the same email changes nothing; a different email is
  refused while a Global Admin exists; an existing account is never elevated;
- `--reissue-temporary-password` replaces an unused temporary password only
  (never one the admin has set) and revokes sessions and tokens;
- the temporary password is printed once after commit, never logged.

## Scheduled maintenance

`routes/console.php` schedules `sanctum:prune-expired --hours=24` (daily),
`model:prune` for `LoginHistory` (daily, 180-day retention) and
`vth:institute-documents:clean` (hourly), each without overlapping.

The schedule runs only when the server's scheduler calls Laravel every minute.
This is configured by the server operator, not by project tooling:

- Linux cron: `* * * * * cd /path/to/vth-platform && php artisan schedule:run >> /dev/null 2>&1`
- Windows Task Scheduler: a task repeating every minute that runs
  `php artisan schedule:run` in the project directory
- Local development: `php artisan schedule:work` in a terminal

`php artisan schedule:list` shows the registered tasks.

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
| Browser: full-stack password sign-in (test database) | Playwright | `npm run test:e2e -- --project=auth` |
| Browser: institute and instructor onboarding and panels (test database) | Playwright + axe | `npm run test:e2e -- --project=panels` |

Browser tests need the Chromium headless shell once: `npm run test:e2e:install`.
They start a read-only server for `D:\VTH-Frontend` and `php artisan serve`
with `APP_ENV=testing`, the test database, a high registration rate limit and
documents stored under `storage/playwright/institute-documents`.

Database-backed tests are opt-in per file and restricted to `vth_platform_test`
(see `database-safety.md`). Lock-contention tests hold row locks from a second
connection on committed test data (`CommittedTestData`). The full homepage parity matrix is kept for major
public UI changes and release candidates; routine phases run the four-state
homepage smoke check (1440 light, 760 light, 375 light, 375 dark).
