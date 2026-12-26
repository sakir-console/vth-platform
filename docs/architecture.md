# VTH Platform — Architecture

VTH (Virtual Tutorial Home) is a curriculum-aligned digital tutor for primary
students in Bangladesh, starting with NCTB Class 3. This document describes the
technical shape of the platform and is updated at the end of every phase.

**Current phase:** 5 — assessment and analytics (implemented, reviewed and
committed at `9df78f6`, with the O-12 learner-data erasure; awaiting the
owner's approval). Phase 4 (learning, gamified slides and rewards, with the
PowerPoint import of O-10) and Phase 3 (curriculum and content) are
implemented and await the owner's approval. Their 24, 27 and 18 migrations
ran on `vth_platform` on 2026-10-06 as batches 7, 8 and 9, one owner
checkpoint each in the order Phase 3 → Phase 4 → Phase 5 (40 → 64 → 91 →
109 migrations run, verified read-only; the schema is identical to
`vth_platform_test`). `learning`, `class_insights` and `assessments` stay
off until the pilot rollout (O-11). Phase 2 (academic
structure and assignments) ran on `vth_platform` as batch 6 and awaits the
owner's manual testing; the owner's instruction of 2026-09-26 to continue
waived its acceptance as a precondition of Phase 3 (D-121). Phases 1A (foundation), 1B (design migration,
see `docs/design-migration.md`), 1C (password authentication), 1D-A (Global
Admin, institute registration and approval), 1D-B (instructors), 1D-C
(students and guardians), 1D-D (feature control and delegation) and 1E (panel
usability) are accepted.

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
| Animation (student slides and Studio previews; lazy chunk) | lottie-web, light build `lottie_light` only (MIT) | 5.13.0 |
| PDF conversion (Studio only; lazy chunk; optional Node-only dependency `@napi-rs/canvas` 1.0.9 recorded in the lock file, never bundled) | pdfjs-dist (Apache-2.0) | 6.3.289 |
| PowerPoint (.pptx) conversion (Studio only; lazy chunk; brings echarts 6.1.0 and zrender 6.1.0 (Apache-2.0), jszip 3.10.2 (MIT or GPL-3.0, used under MIT) and mtx-decompressor 1.8.0 (MPL-2.0, unmodified)) | @aiden0z/pptx-renderer (Apache-2.0) | 1.3.0 |
| Slide rasterising for the .pptx importer (Studio only; lazy chunk; no dependencies) | html-to-image (MIT) | 1.11.13 |

No dependency was added in Phases 1D-A, 1D-B and 1D-C. Phase 4 added exactly
the two packages above, both approved by the owner (D-183) and pinned without
a range (`npm install --save-exact`, D-197); the owner also confirmed that
pdf.js's optional `@napi-rs/canvas` may be recorded in `package-lock.json`.
Both load only as lazy chunks: `lottie_light` (≈ 168 KB minified, no
expression engine) the first time a Lottie slide is shown, and pdf.js
(≈ 459 KB plus a ≈ 1.27 MB same-origin worker) only when an author chooses a
PDF in the Studio. No student page can reach pdf.js (source scan and build
manifest check), and Vite needed no configuration change.

Owner decision O-10 later approved two more packages for direct PowerPoint
upload, pinned the same way: `@aiden0z/pptx-renderer` 1.3.0 and
`html-to-image` 1.11.13. Only `components/authoring/slides/pptxDeck.ts`
imports them, each through `import()`, and `pptxDeck.ts` itself is loaded
only when an author chooses a `.pptx`: the renderer chunk (≈ 1.2 MB
minified with echarts, jszip and mtx-decompressor inside it) and
html-to-image (≈ 13 KB) are Studio-only dynamic entries. The source scan
(`packageImports.spec.ts`) and the build manifest walk
(`assertBundleIsolation`, which also looks for the packages' own messages
in every student-reachable script) prove no student page reaches them.
`vitest.config.ts` gained `assetsInclude: ['**/*.pptx']` so the tests can
read the committed fixtures. `vite.config.ts` gained the build's licence
files (the importer sends the executable form of MPL-2.0 and Apache-2.0
code to authors): Vite's `build.license` writes
`build/third-party-licenses.md` (the licence text of every bundled
package), a small plugin writes `build/third-party-notices.md` (the
renderer's third-party notices with the source location and MPL-2.0 text
of the mtx-decompressor 1.4.2 bundled inside it, the ECMA notice, the
ECharts NOTICE and d3 licence, and the pako licence inside JSZip's browser
build), and every chunk with third-party code starts with a
`/*! … */` banner pointing to both. The renderer chunk is above Vite's 500 KB advisory size; it is
never on a learner's path.

Phase 5 added no dependency (PHP or npm): charts are HTML tables and CSS
bars, print pages use the browser's print with `print.css`, and paper marks
are typed on a phone (no OCR).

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
                             1D-C: account role assignments (Guardian), student usernames
  Modules/Institute/         1D-A: applications, documents, institutes, memberships,
                             1D-B: institute directory, instructor applications and accounts,
                             instructor workspace, AssignInstituteRole, InstituteAuthority
                             1D-C: student applications, guardian–student links, student and
                             guardian accounts, guardian and student workspaces
    Access/ Actions/ Console/ Documents/ Enums/ Http/{Controllers,Middleware,Requests,Resources}/
    Models/ Policies/ Rules/ Support/ routes/api_v1.php, InstituteServiceProvider
  Modules/Academic/          2: catalog, sessions, classes, sections, subjects, enrolments,
                             instructor assignments (3: InstructorClassScope)
  Modules/Curriculum/        3: curricula, versions, outline, concept registry, prerequisites,
                             review workflow; Contracts/ReportsCurriculumUsage (the only extension point)
  Modules/Content/           3: lessons and refreshers, versions, blocks (Blocks/BlockSchema),
                             media library (Media/), coverage, institute library, delivery
                             4: check questions, Slides/ (SlideDeck, SlideTiming), Media/LottieValidator,
                             StoredLottieCheck, vth:content-media:check-lottie
  Modules/Learning/          4: runs, rounds, answers, confusions, evidence, mastery, walks, rewards;
                             Support/ (pure rules: VariantSequence, RoundDraw, RoundScorer, MasteryMachine,
                             RemediationWalker, OptionOrder, ItemOrder, GameGrader, RewardRules, StreakCalendar)
  Modules/Assessment/        5: class checks, bank, prints, results, attempts, paper sheets; Support/ (TeachingScope,
                             StudentAssessmentScope, ChildDataChannel, AssessmentLocks, RosterOrder)
  Modules/Analytics/         5: read models (class and child insights, overview, oversight, guardian week);
                             Support/ (InsightsSince, SmallCount, SchoolWeek)
  Support/Text/              3: PlainText (cleaning), CleansPlainTextInput (Form Requests)
  Support/Hashing/           3: CanonicalJson (document hashes)
bootstrap/app.php            routing, middleware, exception rendering
config/vth.php               locales, API version, auth, platform, institute, instructor and guardian limits
lang/{bn,en}/                backend messages (api, auth, institutes, instructors, guardians, validation, web)
resources/views/app.blade.php  SPA shell (metadata, pre-paint theme script)
resources/css/               base/, site/, home/, auth/, panel/
resources/js/                Vue application (TypeScript)
  api/ components/{ui,site,home,auth,panel} composables/ content/ directives/
  i18n/ layouts/{Public,Auth,Panel}Layout
  pages/{auth,account,institutes,applications,admin,institute,instructors,instructor,guardians,guardian,student}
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
| IdentityAccess | 1C, 1D-A, 1D-C | users, identities, sessions and tokens, permission catalog, platform and account roles, student usernames, account access description |
| Institute | 1D-A, 1D-B, 1D-C | institute applications and documents, institutes, memberships and their roles, institute directory, instructor applications, instructor accounts and workspace, student applications, guardian–student links, student and guardian accounts and workspaces |
| Academic | 2 | sessions, academic levels, sections, subjects, assignments, enrolments |
| Curriculum | 3, 5 | curricula per catalog offering, versions (draft → in review → published → superseded, or discarded), chapters, topics, textbook exercises, the per-subject concept registry, version concepts, topic–concept links and the prerequisite graph; (5) the misconception registry and each version's reviewed catalogue; never imports `Content` (D-142) |
| Content | 3, 4, 5 | lessons and refreshers, versions with five variants, blocks and their translations, the media library, coverage, lesson placement, the institute library and lesson delivery; (4) check questions and mini-games, pre-made slides and generated decks (`Slides/`), Lottie media (`Media/LottieValidator`); (5) the kinds `practice` and `question_set`, wrong-answer links, practice targets, placement kinds and the Studio misconception catalogue |
| Learning | 4, 5 | learner runs, check rounds and answers, confusion records, append-only mastery evidence and the mastery projection, next-day refreshers, the foundation walk (remediation), stars, badges and streaks, the guardian learning card; (5) misconception observations, practice runs and offers, the guarded `vth:testing:learning-history` command, the `LearnerLocks` permission argument and the O-12 erasure (`Erasure/`) |
| Assessment | 5 | class checks (assessments, items, in-app attempts and answers, paper sheets and marks), the teacher's question bank, prints and practice sheets, results and the student's checks; writes no `learning_*` table and locks `learning_profiles` only through `LearnerLocks`; never imports Analytics |
| Analytics | 5 | read-only models computed on read: teacher class and child insights, the Institute Admin learning overview and check oversight, the guardian weekly summary; writes only audit rows |

Academic, Content, Curriculum, IdentityAccess, Institute and Learning never
import Assessment or Analytics (D-200; architecture tests).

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
`/instructor/{ULID}`, `/guardians/register`, `/guardian/...`, `/student/{ULID}`,
`/student/{ULID}/learn/...`)
→ `SpaPageController` → Blade shell with route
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
  `PanelLayout` (registration, applicant pages, Global Admin, Institute Admin,
  instructor, guardian and student panels). Workspace links come from
  `/api/v1/me` contexts: one link per institute and role, plus the guardian
  panel when the account holds the Guardian role or has guardian items waiting.
- **Panel sidebar** (owner request 2026-10-08): pages pass a `PanelNav`
  (`layouts/panelNav.ts`: the panel's role, its institute and the items) from
  `useAdminNav`, `useInstituteNav`, `useInstructorNav`, `useGuardianNav` or
  `useLearnerNav`. Each item has a sprite icon (`IconSprite` plus the panel's
  own `components/panel/PanelIcons.vue`), and may have `match` (deeper pages
  that keep it highlighted, `aria-current="true"`; its own page is
  `aria-current="page"`) and `short` (the phone tab label). The sidebar shows
  the account's card (initial, name, role, institute; an instructor on
  delegated institute pages is named an instructor), the links, and a card
  that opens the role's guide (`/help/<role>`). Menus of more than seven
  links are denser so they fit a laptop screen. Below 900 px the links are
  one scrollable row of chips; under 640 px the student and guardian links
  (2–5 items, all with `short`) are a tab bar fixed to the bottom of the
  screen, and the page keeps room for it. Styles: `resources/css/panel/side.css`.
  Navigation only; the API authorises every request.
- **Panel components** (`components/panel`): accessible form fields, status
  badges with text, alerts, tables, pagination, focus-trapped confirmation
  dialog, document list and uploader, history timeline, institute fields form,
  institute directory picker (radio group), instructor application form,
  guardian account fields and the one-time temporary password dialog (shown
  once per password, one after another when a student and guardian are created).
- **Pinia**: `locale`, `theme`, `auth` (account, contexts, platform, guardian
  and institute context and institute permission helpers). Temporary and
  first passwords are never stored in Pinia or browser storage.
- **i18n**: namespaces `common`, `home`, `auth`, `meta`, `panel`,
  `applications`, `admin`, `institute`, `instructors`, `guardians`,
  `features`, `academics`, (Phase 3) `studio`, `curriculum`, `authoring`,
  `lessons`, `staff` and (Phase 4) `learning`, `slides`; Bangla source,
  English secondary, Bangla fallback.
  Since Phase 3 every `locales/<locale>/*.json` file is registered by glob,
  and every `router/areas/*.ts` route module likewise, so a new namespace or
  route area needs no edit to a shared file (D-144). Division and district keys are shared with the API
  (`resources/js/content/bd-locations.json`).
- **API client**: the only HTTP entry point (JSON or multipart), same-origin
  credentials, XSRF header, `Accept-Language`, errors normalised to `ApiError`.
  Tokens are never stored in the browser.

## Authentication (Phase 1C)

V1 has **no OTP or SMS**. Every account signs in with a password:

| Account | Identifier | Page |
| --- | --- | --- |
| Guardian | Bangladesh mobile number | `/login` (register at `/guardians/register`) |
| Student | Platform-wide, server-generated username | `/login` |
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

## Access control (Phases 1D-A, 1D-B and 1D-C)

Separate states, never inferred from each other:

| State | Where |
| --- | --- |
| Account authentication status | `users.status` |
| Application status | `institute_applications.status` |
| Instructor application status | `instructor_applications.status` |
| Student application status | `student_applications.status` |
| Guardian link status and link verification | `guardian_student_links.status`, `.verified_at` |
| Institute status | `institutes.status` |
| Membership status | `institute_memberships.status` |
| Identity verification | `user_identities.verified_at` (null in V1; approval never sets it) |

- **Catalog**: `roles` (scope `platform`, `institute` or `account`), `permissions`,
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
- **Student** is an institute role with only `institute.student_workspace.view`.
  **Guardian** is an account role (`account_role_assignments`, written only by
  `AssignAccountRole`) with `guardian.workspace.view` and
  `guardian.children.view`; it grants no institute or platform access and no
  child by itself (see "Student and guardian onboarding"). Institute Admins
  hold `institute.student_applications.view|request_information|decide`,
  `institute.student_accounts.create`, `institute.guardian_links.view|decide`,
  `institute.guardian_accounts.create` and, separately,
  `institute.student_credentials.reissue`.
- **Permissions**: one Laravel gate per platform permission; institute
  permissions are the membership's effective permissions from
  `InstituteAccess::evaluate` (roles, Instructor grants and enabled features;
  see "Feature control and Instructor delegation"). There is
  **no `Gate::before` bypass**: a Global Admin has no access inside an
  institute without a membership.
- **Token abilities** are checked together with permissions. Tokens always get
  the standard account abilities; clients may request
  `institute-applications:read|write`, `instructor-applications:read|write`,
  `guardian:read|write`, `institute:read|write` and `platform:read|write` (platform abilities only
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
  `permissions` (per scope), `applicant`, `instructor_applicant` and
  `guardian` (counts only; `AccountAccess` collects them from tagged
  contributors). The Guardian role adds an `account`-scope role, a
  `guardian` context and `account` permissions.

## Feature control and Instructor delegation (Phase 1D-D)

- **Formula** (`EffectivePermissions::compute`, pure and unit-tested): for each
  institute role, its defaults (`role_permissions`) plus active grants that the
  role may receive (`RoleKey::delegable`), kept only inside the role's ceiling
  (`RoleKey::ceiling`); union over roles; keep a permission when it is core
  (`InstitutePermissionMap::CORE`, exempt from feature gating, never granted)
  or its feature (`FeatureKey::permissions`) is enabled; otherwise it is
  paused; an unmapped permission is dropped. Account, membership and
  institute status, token abilities and resource policies apply afterwards.
- **One evaluation point**: `InstituteAccess::evaluate` serves
  `ResolveInstituteMembership` (`CurrentInstitute` with effective and paused
  permissions), `InstituteAuthority::recheck` inside writers (shared locks on
  institute, feature states, own membership and own grants) and `/me`.
  `CurrentInstitute::authorize` refuses a paused permission with 403
  `institute.feature_disabled` instead of `auth.forbidden`.
- **Features**: `institute_feature_states` (one row per changed feature,
  `version` pinned by the Global Admin page; a missing row is the default with
  version 0). Applicant Actions call `InstituteFeatures::require` in their own
  transaction; withdrawal, declining, revoking own links and first student
  passwords are never gated. The directory filters by `purpose`.
- **Delegation**: `membership_permission_grants` (revocation keeps history;
  stored generated `active_permission_id` unique per membership).
  `UpdateMemberPermissions` locks the institute, feature states, both
  memberships (ascending id) and the target's grants, re-checks the actor,
  compares the grant `revision`, then applies only the listed changes. Only
  active Instructors of the institute, never the actor, and only the option A
  permissions within the granter's own effective set.
- **Restricted review**: `InstructorApplicationPresenter::forReviewer` returns a
  restricted resource to reviewers without `…decide` (masked identities, no
  internal notes, account status, membership or history actors).
- **Vue**: Global Admin institute page `InstituteFeaturesCard`; Institute Admin
  members list "Permissions" link and `InstituteMemberPermissionsPage`;
  `useInstituteNav` shows each institute page only with its permission; the
  instructor workspace lists delegated tools and explains paused ones; paused
  notices on applicant and invitation pages.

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

**Concurrency.** Lock order for every writer: users (ascending id) →
institute_applications → institute_application_documents → institutes →
instructor_applications → student_applications → institute_memberships →
guardian_student_links → account_role_assignments.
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

## Student and guardian onboarding (Phase 1D-C)

V1 students are enrolled by a guardian or created by their institute; direct
child self-registration and independent learners are deferred. Only the
child's display name and the guardian's relationship are collected; class,
roll and assignments belong to Phase 2.

**Guardian identity.** Guardian is an account role
(`account_role_assignments`: one active assignment per user and role,
revocation keeps history). It never grants a child: every child request
(`GET /guardian/children/{student}`, `ResolveGuardianChild`) needs the
signed-in guardian's own verified link (else 404), the permission (else 403)
and a usable student membership (else 403 `guardian_link.inactive`), on every
request. An account gains the role when it registers as a guardian (phone
required), applies for a child, requests a link, accepts an invitation or is
created as a guardian; other roles are kept. The guardian panel works with no
child, so pending guardians follow their applications, requests and
invitations. A student account cannot act as a guardian
(`guardian.account_ineligible`).

**Enrolment applications** (`student_applications` + status history): child
name (with `student_name_key`, NFKC lower-case with collapsed spaces),
relationship, optional message and declaration; the instructor lifecycle
(pending_institute_approval ↔ more_information_required → approved, rejected,
withdrawn), at most 5 open per guardian. Each form sends a `submission_key`
(UUID): a repeat returns the same application (200, `Idempotent-Replayed:
true`; unique `(applicant_user_id, submission_key)`). Names are never unique:
reviewers see same-name applications and students as warnings.

**Atomic approval** (`ApproveStudentApplication`; locks the guardian, the
institute and the application; re-checks status, version, self-review and the
reviewer's permission): creates the student account **without a password**
(active, unverified, cannot sign in), a server-generated username (`s` + 7
characters from an unambiguous alphabet; unique index; 5 attempts, then 409),
an active membership (source `student_application`) with the Student role and
a verified, primary guardian link (origin `student_application`, linked by the
guardian, verified by the reviewer). The guardian's account never changes.

**First password** (`SetStudentFirstPassword`): only the applying guardian,
confirming their own current password, while their link is verified, the
membership usable, the application approved and the child's password still
null and never changed — checked on the locked child row, else 409
`student_account.password_unavailable`. It never replaces a password.
Recovery of a forgotten chosen password is deferred; sign-in guidance says so.

**Guardian links** (`guardian_student_links`; rows are never deleted): origin
`guardian_request`, `student_application` or `institute_admin`; status
`pending_verification`, `pending_guardian_acceptance`, `verified`, `rejected`,
`declined`, `withdrawn` or `revoked`; `is_primary`, `linked_by_user_id`,
`verified_by_user_id`, `verified_at` (link verification, separate from
identity verification), `guardian_accepted_at`, decision and revocation
columns, visible reason and internal note. Stored generated columns with
unique indexes allow one live link per guardian and child, one unresolved
request per guardian, institute and username, and one verified primary per
child; CHECK constraints restrict status, origin and relationship and require
a child or a requested username.

- **Requests**: institute, student username and relationship; the answer is
  identical whether or not the username exists (202). The username is resolved
  only when an Institute Admin verifies it (an active Student member of that
  institute) or rejects it with a visible reason. 5 open requests per guardian.
- **Verification** allows at most 4 verified guardians per child; the child's
  user row is locked, serialising every link change for that child. The first
  verified guardian is primary; when a primary is revoked the earliest
  remaining verified guardian is promoted; an Institute Admin may make another
  verified guardian primary.
- **Revocation** by the guardian (the response carries
  `remaining_verified_guardians`; the panel warns the last guardian) or by an
  Institute Admin with a reason; the child's account and membership are never
  changed.
- **Invitations**: an existing account added by an Institute Admin gets a
  `pending_guardian_acceptance` link showing only the institute and
  relationship. Accepting re-checks the institute, the child's membership,
  both accounts and the guardian limit; declined invitations stay as history.

**Institute-managed accounts** (`CreateStudentAccount`, `AddStudentGuardian`;
admin's current password; one transaction): a student with a generated
username and a 16-character temporary password (72 hours, forced change),
optionally with a guardian. Guardian identifiers matching no account create a
guardian account (temporary password, Guardian role, verified link); all
identifiers belonging to one existing account create an invitation and change
nothing on that account; any other combination (new and existing, or two
accounts) is refused with 422 on `guardian.phone` and creates nothing; the
admin's own account is refused. Passwords are returned once (`no-store`).

**Student reissue** (`ReissueStudentTemporaryPassword`, separate permission,
current password): only an active student that never changed its (temporary,
not null) password, whose only membership is this institute's admin-created
membership with the Student role alone, and that has no applications, platform
or account role assignments or guardian links as a guardian. Multi-role
accounts never qualify.

**Panels.** Guardian: `/guardian` (children from verified links, invitations,
applications, link requests), enrolment detail with the first-password form,
link request and child page (credentials state, institute, link, remove link).
Student: `/student/{institute}` (institute, own profile and username,
membership, verified guardians by name and relationship). Institute Admin:
student applications and review, guardian links, add a student, add a guardian
from the members list. Since Phase 2 the Student and child pages also show the
student's real class, section, roll and subjects; nothing is simulated.

## Academic structure and assignments (Phase 2)

**Catalog.** `academic_levels` and `subjects` are platform data with
`academic_level_subjects` recording which subject is offered at which level.
Institutes choose from the catalog and cannot invent levels (D-120). Phase 2
inserts NCTB Class 3 with Bangla, English and Mathematics as compulsory.

**Structure.** An institute runs one `academic_session` at a time. A session
holds `session_classes` (one per level), each with `class_sections` and
`class_subjects`. A session is `draft`, `active` or `closed`; a generated
`active_institute_id` with a unique index lets the database, not the
application, enforce "one active session per institute" (D-110).

**Preparing the next session.** Everything can be prepared in a draft session
(D-107). Enrolments and assignments created there are `planned`: they reserve a
roll number and a subject slot, but grant nothing. An instructor assigned in a
draft session sees no roster until the session is activated.

**One current enrolment.** `student_enrollments` carries three stored generated
columns, each with a unique index: `current_student_user_id` (one *current*
enrolment per student across VTH), `live_student_user_id` (one live enrolment
per student per session) and `live_roll_number` (one live roll per section).
A planned enrolment therefore does not consume the current slot, which is what
lets a student be enrolled now and planned for next year at the same time
(D-102). Roll numbers are optional, normalized and kept as strings so leading
zeros survive (D-103).

**Activation.** `ActivateAcademicSession` locks the session, then revalidates
every planned enrolment and assignment: the student or instructor must still be
an active member, and the student must not be currently enrolled anywhere. If
anything fails, nothing changes and the API answers 422
`academic_session.activation_conflicts` with up to 50 actionable entries and
the total count (D-111). A conflict is reported, never resolved by ending
another institute's enrolment, and the other institute is never named.

**Closure.** Closing a session completes its active enrolments, cancels its
planned ones and ends its live assignments. Closed sessions and ended records
are immutable; later writes are refused with `academic_session.closed` or
`…invalid_transition` (D-112).

**Integrity in the database.** MySQL 8.4 requires a composite foreign key to
reference a full unique key, which is used deliberately: a section's key chains
to its class, session and institute, an assignment's section and class-subject
must belong to the same session class, and enrolment and assignment rows carry
a foreign key to `institute_memberships (id, institute_id, user_id)` proving
the membership belongs to the recorded institute *and* user (D-109, D-114).
Cross-institute and cross-class rows are rejected by the schema itself, which
`AcademicSchemaTest` proves.

**History.** `student_enrollment_events` is append-only and records every
creation, roll change, activation, move, ending and cancellation with the
previous and new value, the actor and the time (D-116). A detail response
carries the latest 10 entries and the total; the full history is a separate
paginated endpoint.

**Instructor access.** `MyClassesController` re-resolves the assignment on every
request against the active user, membership, institute, feature, session and
assignment status, so a roster closes the moment an assignment ends (D-118).
Rosters carry name, roll and status only. No other endpoint exposes students
an instructor is not assigned to.

**Concurrency.** Session activation and closure serialize against enrolment and
assignment writes through the session row, following the extended lock order
(D-119). Every write pins the record's `version`; a stale version answers 409
`resource.conflict`. Roll races are settled by the unique index and reported as
`enrollment.roll_taken`. `AcademicConcurrencyTest` proves these on a second
connection with a one-second lock timeout.

## Curriculum and content (Phase 3)

Curriculum and lessons are **platform data**, written only by platform
content staff and read by institutes as published material (D-122). Students
and guardians get lessons in Phase 4. Decisions D-121…D-148.

**Content staff (IdentityAccess).** Two platform roles, `content_author` and
`content_reviewer`; one account may hold both (D-123). A Global Admin creates
each staff account with a required email and a 16-character temporary
password (72 hours, shown once with `no-store`) and never elevates an existing
account (D-124). Role changes are pinned to a SHA-256 `revision` of the
target's content-role rows and apply only to content-staff accounts; a grant
also needs an active account with no institute-side record (membership,
application, account role or guardian link, in any status). Those records are
read with locking reads under the target's `users` lock, so an institute
writer that committed while the grant waited is seen. Every other target gets
the identical 422 `platform_role.target_ineligible`. Removing the last active
content role ends the account's sessions and tokens. Global Admins keep
read-only oversight (`platform.curriculum.view`, `platform.content.view`) and
no authoring or review permission.

**`PlatformAuthority::recheck`.** Every Phase 3 platform writer re-reads,
inside its transaction, the actor's `users` row and active platform role
assignments with shared locks and re-evaluates the permission (D-125), so a
suspension or revocation committed earlier is seen and one committed later
waits.

**Curriculum (Curriculum module).** One curriculum per catalog offering
(`academic_level_subjects`), with versions `draft → in_review → published →
superseded`, or `discarded` (D-127). One open and one current version per
curriculum are enforced by generated unique columns. A version holds the
textbook edition, the section term (`chapter`, `unit`, `lesson`) and title,
chapters, topics, structured textbook exercises (page and label, D-130),
version concepts with their role and names, topic–concept links (at most one
introducing topic per concept, D-129) and an acyclic prerequisite graph. The
concept registry `learning_concepts` holds only an immutable key per subject
(D-128); Phase 4 mastery keys on its id. A new draft copies the current
version and keeps each chapter, topic and exercise `lineage_id`.

**Lessons (Content module).** A content item is a `lesson` or `refresher`
anchored to a `topic` or to `concept`s (D-134). All five variants (`primary`,
`simpler_words`, `drawing`, `real_life`, `small_steps`) live in one version and
are reviewed together; "explain it again" follows that fixed order. Blocks
are one of seven structured types with per-type schemas
(`Content\Blocks\BlockSchema`); all text is plain text (never HTML or
markdown) and is cleaned by `App\Support\Text\PlainText` before it is stored
and, in Form Requests, before it is validated (`CleansPlainTextInput`), so a
length rule counts what is stored. Versions follow `draft → in_review →
published → superseded`, `published → withdrawn` (emergency takedown, reason
required), or `discarded`.

**Whole-document saves (D-131).** The outline and the lesson are each saved
with one PUT pinned to `version`. The server applies a diff keyed by stable
row ids: kept rows are updated in place, new rows inserted with a
server-issued `lineage_id`, missing rows deleted. A structural pre-check
refuses oversized or too deeply nested documents at their path before any
validation rule is built, and `LimitRequestBody` refuses bodies above 4 MiB
with 413.

**Review (D-132, D-133).** Only a version's author edits, submits or discards
it as owner; nobody requests changes on or publishes a version they wrote
(Actions and database CHECKs on versions and events). Submit stores the
canonical document SHA-256 (`CanonicalJson`) and freezes the version; publish
recomputes it and refuses a changed document with 409. Problems (what keeps a
draft from being submitted) are listed on every draft read and re-run at
submit and publish. Review messages and reasons live in the event tables,
visible to all content staff, and never enter the audit log (D-145).

**Pinning and placement (D-136).** A lesson pins the curriculum's current
published version. Every draft save and new version re-pins it: the topic and
exercise by lineage, concepts by `learning_concept_id`; a topic whose lineage
is gone answers 422 `content_version.anchor_unavailable`. Submit and publish
require the pin to be current (`curriculum_outdated`). A published lesson
pinned to an older version stays placed under the current topic of the same
lineage, or the same concept, until that lineage or concept is gone
(`LessonPlacement`). The staff coverage view lists, per topic and concept of
the current version, the lessons placed or open for it with the variants they
fill (D-140).

**Language (D-137).** Translations live in `(parent_id, locale)` tables.
Bangla is required at submit and is the fallback; English is all-or-nothing
per version, including English narration for every audio block. Delivery uses
the request language only when the version is complete in it. The lesson and
the curriculum tree resolve their language independently; author text carries
that language as `lang`, interface labels keep the interface language.

**Media (D-138).** A shared private library (`media_assets`). PNG and JPEG
images (≤ 5 MB, ≤ 4096 px a side, ≤ 16,777,216 px) are decoded with GD and
re-encoded to WebP (lossless for PNG, quality 82 for JPEG), longest side ≤ 1600
px, all metadata dropped and originals not kept. MP3 audio keeps only its chain
of valid MPEG frames. Uploads follow the three steps of D-055 (reserve,
write outside the transaction, finalise); reservations are serialised by a
named lock (`vth_content_media_quota:<database>`), so the library total
(`vth.content.media.max_total_bytes`) cannot be exceeded by concurrent
uploads. Streams are authorised on every request (`private, no-cache`, ETag =
SHA-256, single Range) and have no public or signed URL. `vth:content-media:clean`
(hourly) removes stale reservations and old unreferenced files; stored media
are never removed in Phase 3.

**Institute library (D-139).** Feature `content_library` (on by default): the
Institute Admin reads the class subjects of the institute's draft and active
sessions (`institute.content_library.view`), an instructor only their own
active assignments in the active session, re-resolved on every request
through `Academic\Support\InstructorClassScope` (`institute.assigned_content.view`).
Both also need `academics`. Only the current published curriculum version and
placed published lessons are shown; lesson media resolve through the
placement, so draft media are never reachable. List endpoints batch their
per-lesson reads (titles, variants) so the number of queries does not grow with
the number of placed lessons.

**Route names.** Phase 3 routes are named `api.v1.<area>.<resource>.<action>`
(for example `api.v1.admin.content-versions.publish`,
`api.v1.institutes.content-library.lessons.show`); earlier modules keep their
existing names.

**Lock order (D-141, extending D-119).**

```
users (ascending id) → platform_role_assignments (ascending id)
   ─┬─ institute chain (D-119): institute_applications → … → account_role_assignments
    └─ content chain: curricula → curriculum_versions → curriculum_chapters → curriculum_topics
                      → curriculum_exercises → learning_concepts → curriculum_version_concepts
                      → curriculum_topic_concepts → curriculum_concept_prerequisites → contents
                      → content_versions → content_blocks → content_block_translations → media_assets
```

No writer takes locks in both chains after `users` and
`platform_role_assignments`; library reads take no locks. Curriculum drafts
and publishes lock the `curricula` row FOR UPDATE; lesson writers lock it
shared, then `contents` (new version, publish) and the version FOR UPDATE, then
referenced media shared. Content-staff role changes lock the actor (shared) and
the target (FOR UPDATE) `users` rows in ascending id order.

**Locking reads after a lock wait.** Writers run at MySQL's default REPEATABLE
READ, and the authority re-check's plain read fixes the transaction's
snapshot before the writer waits for its other locks. Any row another
transaction may have committed while the writer waited is therefore read with
a locking read (`sharedLock()` / `lockForUpdate()`), which returns the latest
committed row: the current curriculum version in every lesson writer
(`AnchorMapper::current(…, lock: true)`, `ContentProblems` with
`lockCurrent`), the open-version check, source and next `version_number` of a
new lesson version, the registry re-select after `INSERT IGNORE`, and the
institute-side records of a content-staff grant. The concurrency tests commit
the competing change on a second connection right after the writer's
snapshot to prove each of these.

**Runtime requirements (deployment; no local setting is changed).**

- `memory_limit` ≥ 256M for `POST /api/v1/admin/media`: decoding the largest
  accepted image needs one 64 MiB truecolour copy plus the scaled copy; PHP's
  default 128M ends such an upload with a 500.
- A web-server request-body cap: at most 8 MB on `/api/v1/admin/media` and
  4.5 MB on the two document PUT routes (`…/curriculum-versions/{id}/document`,
  `…/content-versions/{id}/document`). `LimitRequestBody` checks
  `Content-Length`, but PHP has already read the body by then.
- One `VTH_CONTENT_MEDIA_ROOT` per environment, never shared between
  environments or with another disk (the default is
  `storage/app/private/content-media`). The cleanup only ever touches
  `{image|audio|lottie}/{ULID}` paths (Lottie since Phase 4), but a shared
  root would mix two databases' media.
- The scheduler must run (`vth:content-media:clean` is hourly).
- Malware scanning (`scan_status = not_scanned`) is required before production.

## Learning, gamified slides and rewards (Phase 4)

Students learn their own class's placed lessons as slides that play, answer
short game-like check questions graded on the server, build mastery from
append-only evidence, get a next-day refresher, can walk back to an earlier
foundation, and earn stars, badges and a day streak. Everything is rule-based
(no AI, D-184). Decisions D-149…D-198; D-177…D-184 are owner decisions, the
rest provisional. Content changes live in the `Content` module; everything
about learners lives in the new `Learning` module, whose rules
(`App\Modules\Learning\Support`) are pure classes unit-tested over datasets.

**Feature and access.** New feature `learning`, **off by default** (D-156):
nothing about a child is collected until a Global Admin enables it for an
institute, which is not allowed on `vth_platform` before the owner records the
pilot (Q3) and retention (Q9) decisions (D-149). It gates one permission,
`institute.learning.use` (Student baseline and ceiling; not core, not
delegable); catalog 7 roles, 49 permissions, 53 links. Rewards need no
permission of their own. Learner routes (`/institutes/{institute}/learning…`)
run `auth:sanctum`, `account.active`, `account.locale`, `password.current`,
`institute.member`, the `institute:read` / `institute:write` ability and a
per-student limiter (`learning-reads`, `learning-writes` per minute and per
day). Every Form Request authorises `institute.learning.use` (403, or 403
`institute.feature_disabled` + `feature: learning` while paused), and every
writer re-checks it inside its transaction.

**Scope (D-158).** `LearnerScope` re-resolves on every request: the signed-in
student's own **current** enrolment at the path institute, the active class
subjects of its class, the current published curriculum version and the
lessons placed under it (the Phase 3 `LibraryScope` and `LessonPlacement`).
Runs and walks are reachable only within that enrolment's session class;
anything else answers 404. No client-supplied student, institute, enrolment,
content version or row id is ever read (rule 10); the Form Requests prohibit
them.

**Runs.** A run is one pass through a lesson (`lesson`), a next-day refresher
(`review`) or a foundation probe (`probe`). It pins the enrolment, class
subject, curriculum, curriculum version, content and content version, which
four additive composite uniques on existing tables let the database prove
(D-168). One open run per student and target is a generated-column unique. A
superseded version keeps serving its open runs; a run becomes **unusable**
(409 `learning_run.unavailable` + `reason`) when its version is withdrawn
(a `superseded` version can now be withdrawn too, D-159), the enrolment's
class changes, the class subject is archived, its walk ended or went stale,
its content is unplaced, or it has been idle for 24 hours. Starting the same
target again expires it. Every write carries a lower-case UUID `request_key`
(`start_key` on the stored run); repeats are replayed with
`Idempotent-Replayed: true`, a key reused for something else answers 422
`learning.key_reused`, and the player disables its write buttons while a
request is pending.

**Explaining and "I didn't understand" (D-160, D-192).** A run delivers only
the variants the child has been shown, each as a slide deck. "I didn't
understand" moves through the non-empty variants in the fixed D-134 order,
cycling through the alternatives, and records an append-only confusion (never
mastery). After a wrong answer in a `full` run the feedback card offers
"আরও সহজ করে বুঝি", which shows the next, simpler deck while the round stays
open; a failed first round re-explains automatically. Once every variant was
shown and the child asked at least once per alternative, a foundation offer or
"ask a grown-up" appears **beside** the button, never instead of it.

**Check questions and mini-games (D-150…D-153, D-191).** Questions are part
of the lesson version: saved by the whole-document PUT (`check_questions`,
absent = unchanged), reviewed four-eyes, hashed and immutable once published.
Each assesses one concept of its own lesson (FK-proven). Five types, all
answered by taps, keys or a typed whole number, never by dragging or free
text: `choice` (tap the right answer), `number` (Bengali digits accepted),
`match` (3–4 pairs), `order` (3–5 items) and `blank` (one gap, 2–4 word
tiles). A lesson has 0 or 2–8 questions, a refresher 0–3. The document hash
adds `check_questions` and `slides` only when non-empty and keeps
`vth.content.v1`, so every Phase 3 hash is unchanged (pinned SHA test).

**Rounds and grading without leaks (D-154, D-155, D-161).** "Got it? Then show
me" opens a round of up to 3 questions (probes 2), drawn by a fixed ranking
that puts last any question waiting in another open run, then questions
already drawn in this run, revealed to this child, answered today or answered
recently. Grading is server-side and all-or-nothing, one boolean per
question. Options, order items and right-hand pair texts are shown in a
hashed per-question order (`OptionOrder`, `ItemOrder`; an order is never shown
already solved) under keys 1–n; option and item row ids, lineages and
positions never reach a learner or guardian. After an answer the child sees
only right or not-yet and the chosen option's feedback or the question's hint,
never the right answer. Correct answers and explanations appear only in the
end-of-run review of a completed `lesson` or `review` run, only on the
Asia/Dhaka date the run ended, and never for a question whose lineage waits
unanswered in another open, usable run of the child (`review_withheld`);
probe runs never reveal. A withdrawn version's texts and answers are never
sent again (`content_withdrawn: true`). Learner delivery reuses the Phase 3
`DeliveryPresenter` (D-147) and sends `document_sha256: null`, because the
document hash commits to answer keys.

**Mastery (D-162) and thresholds (D-169).** Mastery is per student ×
`learning_concepts.id`, so it survives new textbook editions. Each round writes
at most one append-only `learning_concept_evidence` row per concept, counting
only **evidence** answers: the first answer of a question lineage on that
Asia/Dhaka date, not repeated inside the run, and not answered or revealed
elsewhere while it waited (D-155). A concept passes a round when
`3 × correct ≥ 2 × answered`. A pass makes it `provisional`; `mastered` needs
another pass on a **later** local date; two consecutive failed evidence rounds
make it `struggling`; a fail from `mastered` returns it to `provisional`.
`learning_concept_mastery` is a projection that equals `MasteryMachine::fold`
of the evidence (replay tests). Thresholds live in `config/vth.php` and are
pinned by `LearningConfigTest` and `SlideConfigTest`:

| Setting (`vth.learning`) | Default |
| --- | --- |
| `round_size`, `probe_size` | 3, 2 |
| `lesson_max_rounds`, `refresher_max_rounds` | 2, 1 |
| `pass_numerator` / `pass_denominator` | 2 / 3 |
| `struggle_after_failed_rounds` | 2 |
| `review_delay_days` | 1 |
| `run_idle_hours` | 24 |
| `read_min_seconds` (cap of a question-less lesson's minimum reading time) | 60 |
| `remediation_max_depth`, `remediation_max_probes`, `remediation_learn_attempts` | 3, 8, 2 |
| `rewards` (stars) | correct answer 1, lesson finished 3, refresher passed 2, concept mastered 5, foundation fixed 3 |
| `streak_rest_weekdays` | `[5]` (Friday) |
| `writes_per_minute`, `writes_per_day`, `reads_per_minute` | 120, 3000, 240 (env overrides) |
| `timezone` | `Asia/Dhaka` |

Values held by a CHECK (rounds 1–2, round size ≤ 5, star amounts 1–20, and
the question, slide and Lottie bounds) can go beyond their bound only with a
fix-forward CHECK migration.

**Refreshers (D-163).** Every concept with evidence that is not mastered is
due on the day after its latest evidence, computed on read (no scheduler, no
table), and listed only while review material exists under the current
curriculum version. A refresher run uses a placed refresher with questions for
the concept, otherwise the concept's questions from a placed lesson (a
`check_only` run whose wrong-answer card links back to that lesson). Overdue
refreshers are never shown as late.

**Foundation walk (D-164).** For a `struggling` concept whose current-version
prerequisites include one that is not mastered and has probe material, the
child is **offered** a walk and starts it. `RemediationWalker` runs a
deterministic depth-first walk over the pinned version's prerequisites
(depth ≤ 3, ≤ 8 probes): mastered or material-less prerequisites are skipped,
a failed 2-question probe descends, a weak concept is taught with its lesson
(≤ 2 attempts), and the walk climbs back to relearn the root. Every decision
is an append-only `learning_remediation_steps` row and the stored pointer is
a pure replay of them. A walk changes no mastery state; the root is confirmed
by its next-day refresher. One active walk per student and subject; a walk
left behind in an earlier class or under an older curriculum version is ended
by the next start, and a stale walk is ended and **committed** before a write
is refused. A cooldown blocks a new walk for the same root until newer failed
evidence exists.

**Slide decks and the player (D-178…D-190, D-198).** Every explanation
variant is played as a deck. A variant with blocks is a **generated** deck
(`SlideDeck::fromBlocks`, computed at delivery: a heading starts a slide, an
audio block becomes its narration, at most 3 content blocks and one picture
per slide, hold `min(60, max(6, 5 + ⌈chars ÷ 6⌉ + 4 × images))` s); a variant
with `content_slides` rows is a **pre-made** deck (picture or Lottie slides
with per-language visual, alt text, caption and narration with its
transcript). A variant never mixes both (D-185). Pre-made slides are rows of
the version, reviewed and hashed with it; reviewers play every deck in the
preview's "play as slides" mode before publishing. `.lottie` archives and PDFs
are opened only in the author's browser: a small built-in ZIP reader extracts
the animation, and pdf.js renders each PDF page (≤ 20 MB, ≤ 30 pages per
import, 15 s per page, no scripting, XFA or annotation layers, encrypted files
refused) to a 1280 px JPEG uploaded through the Phase 3 image pipeline; the
server never parses a PDF or a ZIP (D-189).
PowerPoint files (O-10; since O-16 the Studio's only PowerPoint path is the
one-button scene importer below, and the picture-per-slide importer
`PptxDeckImporter` is gone) are converted in the author's browser too
(`pptxDeck.ts`, `pptxPackage.ts`, shared with the scene converter): ≤ 30 MB, opened
with the renderer's `RECOMMENDED_ZIP_LIMITS` and lazy media, at most the
deck's room (≤ 30 slides per variant) per import, 20 s per slide; hidden
slides are left out and a legacy binary `.ppt` (or a password-protected
presentation, also an OLE file) is refused with "save as .pptx". Before
the model is built every `TargetMode="External"` relationship is removed
(hyperlinks, pictures and media linked from the internet), no navigation
callback is given and the PDF.js fallback is off; each drawn slide is
sanitised (links unwrapped, media, frames, forms and scripts removed, only
`blob:`/`data:image` and `#fragment` URLs kept), placed in a closed shadow
root of an off-screen, inert host and rasterised by html-to-image (an SVG
image, where nothing runs or loads) to a PNG whose longer side is 1600 px
(a JPEG when the PNG would pass 5 MB). Unicode Bangla typefaces a deck
names without embedding (Nikosh, Kalpurush, SolaimanLipi, Siyam Rupali,
Vrinda, Nirmala UI, …) are drawn with the self-hosted Hind Siliguri, and
every font list ends with a Bangla-only Hind Siliguri face. The package
reader (no package: the built-in ZIP reader and `DOMParser`) reads each
slide's speaker notes (the notes page's body placeholder only), which
pre-fill the slide's Bangla caption (≤ 250 characters, editable; a
transcript needs a narration recording, so notes never go there), and
flags text or notes in a legacy Bijoy font (SutonnyMJ, any *MJ font,
Bijoy) with a warning before anything is uploaded. The importer states
that PowerPoint animations, transitions and recorded narration are not
carried over (narration = an MP3 per slide, movement = Lottie). (That is the
O-10 picture importer; the O-16 scene importer below carries the supported
animations and says the rest in words, never reads speaker notes into a
description, and flags Bijoy text with the `legacy_font` note.) Because the
renderer copies colour values into CSS gradients as written and draws each
slide attached to the page's body (to measure text) before the sanitiser
runs, every colour in every XML part is normalised first (six hex digits,
or a plain colour name). Pictures reach html-to-image as `data:` URLs read
per slide, so its never-emptied module cache keeps nothing. Opening stops
at its next step when the author stops or leaves the page; a slide list
longer than 2000 or naming a slide twice is refused, and reading slides
gives the page back every 16 ms. Every shell page carries a
Content-Security-Policy with fetch directives only (`img-src`,
`media-src`, `font-src` and `connect-src`: `'self' blob: data:`, plus a
configured asset origin or the running Vite dev server) and
`Referrer-Policy: same-origin`, so a URL smuggled past the importers is
still never requested; scripts and styles are not restricted by it. Media
and document downloads keep `default-src 'none'; sandbox`.
**Interactive PowerPoint decks (O-16, D-236…D-250; `docs/interactive-slides.md`).**
Since 2026-11-03 the Studio offers one button for a `.pptx`, and the file
becomes a *scene* instead of one picture per slide. The author's browser
(`components/authoring/slides/scene/`, reaching `pptxDeck.ts` and the renderer
only through `import()`) draws, per slide, one base picture of everything
always visible and one transparent picture per shape PowerPoint animates or
hides, reads the slide XML for links (shape and text-run slide jumps,
`hlinkshowjump` variants), click-triggered show/hide steps with their delays
and looping emphasis effects (scale, fade, rotate), and builds a plain JSON
scene (`components/slides/scene/types.ts` is the contract; ≤ 40 slides, 12
layers / 24 hotspots / 24 animations per slide, ≤ 150 distinct pictures, ≤
200 KiB). Identical pictures are made once (SHA-256) and each goes up once
through the Phase 3 image pipeline. What the converter cannot carry over is
listed for the author in plain words (never guessed); the server never opens
the `.pptx` and nothing from the file runs on a child's device. The server
stores the scene in the nullable JSON column
`content_slide_translations.scene` of a slide of the new type `scene` (a
variant holding a scene holds only that row and counts as one slide), after
`SceneValidator` has checked it against a closed allow-list (unknown keys,
URLs, HTML and out-of-range numbers are refused; every picture must be an
image the author may use). The scene joins the content hash only when present
and its pictures join the version's media closure (learner media
authorisation, submit and publish locks, library scope, withdrawal). Delivery,
preview and both library endpoints carry `{kind: 'scene', alt, scene}` with a
media map. The student player (`components/slides/scene/`: `SceneSlide`,
`SceneBoard`, `useSceneRuntime`, `sceneEffects`, `sceneGuard`) is a plain
interpreter: hotspots are real buttons, steps and animations follow the data
(Web Animations, no `innerHTML`, no URLs from the scene), reduced motion and
pause stop animations, nothing is sent to the server and nothing is earned
(mastery still comes from the server-graded check questions). Motion safety
(D-244, D-248): no picture of a slide flashes or shakes more than 3 times a
second however its effects, delays, repeats and steps are combined; the
server (`SceneMotion`, called by `SceneValidator`) refuses a scene that does
(`flash_rate`, `shake_rate`, `steps_dense`), the player's guard does not play
what fails the same check and the converter never emits it, all three
following `tests/Fixtures/scene/motion-cases.json`. A tap beside a small
button goes to the nearest real button in its 44 px reach and the converter's
whole-slide "next" button only gets a tap with no button in reach; for 350 ms
after a jump, or after an uncached picture arrives, a pointer tap on a button that jumps is
ignored (D-243, D-247); a calm placeholder shows while the picture is on its
way, a picture lost or silent for 10 s shows a sentence with Try again, and
pointer taps are ignored until it is there (D-249); the end card ignores a
pointer for 600 ms after a scene hands over to it (D-250).
`SlidePlayer` is shared by the
learner run and the Studio preview; the library shows pre-made decks as a
static deck. Before the first deck the child picks "নিজে নিজে চলুক"
(autoplay: a slide advances when its hold time has passed, its narration
has ended and a non-looping Lottie that plays, or is wanted and still
loading, has ended, then 800 ms later, stopping at the end card; a Lottie
file that has not arrived `LOTTIE_LOAD_WAIT_MS` = 10 s after the hold stops
holding the slide, and Pause keeps what is left of that wait; D-190 as
amended on 2026-10-07) or "আমি নিজে এগোব"
(manual); the choice lives in memory for the run. Pause/play, previous, next
and "I didn't understand" are always there; a hidden page pauses; a narrated
slide shows its whole transcript until captions are hidden; under
`prefers-reduced-motion` a Lottie shows its still frame until the child
presses play. Only the next slide is looked ahead, only in autoplay and never
under Save-Data. **Nothing about playback is sent to the server.**

**Lottie validation (D-188).** Lottie is a new private media kind `lottie`
(`application/json` at `lottie/{id}`, streamed like every medium, `.json`
uploads only). `Content\Media\LottieValidator` is pure and refuses, with one
of 22 reasons (`lang/{bn,en}/media.php` `lottie.*`): files over 1 MiB, JSON
deeper than 48 or with more than 200 000 values, frame rates outside 1–60,
more than 60 seconds, sides outside 16–2048 px, 3D, image, text, audio,
video, camera or other non-shape layers, more than 150 layer definitions or
300 rendered instances, **expressions**, effects, layer styles and repeaters,
image or font assets, any URL, data URI or escape in any string, strings under
unknown keys, colours other than `#rrggbb`, duplicate asset ids, dangling or
cyclic precompositions and parenting, time remapping, and anything that
flashes more than three times a second by a conservative rule (WCAG 2.3.1).
It normalises the JSON (drops `meta`, `props` and the DOM hooks `ln`, `cl`,
`tg` everywhere), stores the normalised bytes and records `width`, `height`
and `duration_ms`. Every save and publish re-validates the stored bytes of
referenced Lottie media (`StoredLottieCheck`), and
`php artisan vth:content-media:check-lottie` (report-only, not scheduled) lists
stored Lottie media that fail the current rules. The player uses only
`lottie_light` (no expression engine) with the SVG renderer and parsed
`animationData`, never a path, so lottie-web makes no request of its own; one
animation is live at a time.

**Rewards (D-193…D-196).** Stars are an append-only ledger
(`learning_star_events`, unique per student, reason and reference, written in
the transaction that earns them): +1 for a correct **evidence** answer, once
per question lineage ever; +3 the first time a lesson is finished; +2 for a
refresher passed on evidence (once per concept and day); +5 the first time a
concept is mastered; +3 when a walk fixes a foundation (once per root). The
total is a sum, never stored. Eleven badges (`first_lesson`, `lessons_5`,
`lessons_20`, `first_mastered`, `mastered_10`, `refreshers_5`,
`foundation_fixed`, `streak_3`, `streak_7`, `streak_30`, and `topic_mastered`
per topic lineage, named by the topic's reviewed title) are awarded once each
(`learning_badge_awards`). A study day is an Asia/Dhaka date with an answer or
a completed run; the streak counts unbroken study days, a Friday without study
neither breaks nor extends it, it is computed on read, and a broken streak is
never announced as lost. Celebrations are client-side, never sad, and still
under reduced motion. Nothing is ever ranked or compared.

**Privacy.**

- **Per-student scoping.** Every learner row belongs to one student, and
  every learner writer serialises on that student's `learning_profiles` row.
  Learner tables hold ids, enums, option ids, small integers, short position
  lists (`2,3,1`), dates and timestamps: no free text from children, no IP,
  user agent, device or location, and no playback data (D-166). Learner
  actions, stars and badges never enter `audit_logs`. Learner and guardian
  JSON answers `Cache-Control: no-store, private` and `Pragma: no-cache`, and
  no learner data goes into Pinia or browser storage.
- **Guardian scope (D-157, D-196).** A verified guardian sees one icon-led card
  on the child's page (`GET /guardian/children/{student}/learning`, the D-104
  path, not feature-gated; it says `paused` instead): days active this week,
  lessons finished, at most 3 "doing well" and 3 "needs a little help"
  concept names, refreshers waiting, and this week's stars and badges.
  Every figure comes from data recorded **at the link's institute**; concept
  states are folded from that institute's evidence, never read from the
  child's global projection, and a badge is shown only when every fact behind
  it was recorded there. No answers, scores, percentages, rankings or other
  institutes.
- **No staff access until Phase 5 (D-165).** Instructors and Institute Admins
  get 403 on every learner route, Global Admins and content staff 404; no
  staff page shows learner data. Phase 5 read models will scope by
  `learning_runs.class_subject_id` and the instructor's active assignment and
  will fold evidence by institute, never read `learning_concept_mastery`.
- **No leaderboard (D-181).** No endpoint returns another child's records or
  rewards, and nothing compares children; the tone test refuses ranking
  words.
- Mastery, stars, badges and streaks belong to the child across institutes;
  the erasure order fixed children-first here (`learning_badge_awards` …
  `learning_profiles`) is used by the O-12 erasure built in Phase 5
  (`app/Modules/Learning/Erasure/`, `vth:learning:erase-departed`).

**Frontend.** Seven lazy learner pages under `/student/{institute}/learn…`
(`router/areas/learning.ts`, metaKey `studentPanel`): home, subject (with the
curriculum tree and textbook page search), lesson launcher, run player,
walk, progress and the child's own stars-and-badges page. `LessonPlayer`
drives the stages (explaining, checking, completed, expired, withdrawn); the
games are native radio groups and buttons with legends and live
announcements, never drag-only. The student workspace links to learning, and
the guardian's child page gains `ChildLearningCard`. Pages under
`pages/student`, `pages/guardian`, `components/learning` and
`components/slides` may not import Studio code (source scan).

**Lock order (D-167, extending D-141 and D-119).**

```
learning_profiles (the student's own row: the FIRST lock of every learner transaction)
users → platform_role_assignments
  ─┬─ institute chain (D-119) … → student_enrollments → …
   │     └─ learner chain: learning_remediations → learning_runs → learning_run_questions
   │           → learning_responses → learning_confusions → learning_concept_evidence
   │           → learning_concept_mastery (ascending concept id) → learning_remediation_steps
   │           → learning_star_events → learning_badge_awards
   └─ content chain (D-141) … → content_blocks → content_block_translations
         → content_check_questions → … → content_check_items → … → content_slides
         → content_slide_translations → media_assets
      learner writers: SHARED locks only, after their learner rows —
      curricula → curriculum_versions → contents → content_versions (right before a run or walk insert)
```

Every learner writer: `LearnerLocks::ensureProfile()` before the transaction,
then the profile FOR UPDATE as the first statement, one strictly increasing
`$now` (`max(now, profile.updated_at + 1 µs)`, written back), the
`InstituteAuthority` re-check, the current enrolment with a shared lock, its
own learner rows with plain reads (exact, because only this student's writers
touch them and they hold the profile lock), the run or walk FOR UPDATE by
primary key, and the four content parents shared before a run or walk insert.
No locking read that can miss a row is used, so no gap lock can deadlock two
students. Content and curriculum writers take no learner or institute-chain
lock, so learner writers and content writers can meet only in the content
chain, in chain order, with the learner asking only for shared locks. A
withdrawal or curriculum publish committed during an in-flight learner write
is seen by the student's next request (an accepted, tested window).
`LearningConcurrencyTest` proves each case on a second connection.

**Runtime notes.** `application/json` responses (including Lottie data) should
be compressed by the web server; `uploads_per_hour` for content media rose
from 60 to 300 because a PDF deck uploads one picture per page, and to 600
with O-16 (D-242) because an interactive PowerPoint deck uploads a base picture
and the layer pictures of every slide (up to 150 distinct pictures).

## Assessment and analytics (Phase 5)

The platform remembers the kind of mistake a child keeps making, offers five
minutes of targeted practice for it, lets the assigned teacher see who is
stuck and where and run class checks on phones or on paper, gives Institute
Admins suppressed aggregates and tells families about the week. Everything is
rule-based (no AI, D-184) and computed from authored, reviewed content.
Decisions D-199…D-235 (provisional); the owner answers O-11…O-14 bind
(`decisions.md`). Two new modules: **Assessment** (writes the class-check
tables) and **Analytics** (read-only; writes only audit rows).

**Features and access (D-211, O-11).** Two features, **off by default**:
`class_insights` gates `institute.class_insights.view` (Instructor) and
`institute.learning_overview.view` (Institute Admin); `assessments` gates
`institute.assessments.manage` (Instructor), `institute.assessments.oversee`
(Institute Admin) and `institute.assessments.take` (Student). None is core or
delegable; teacher and admin routes also need `academics`. Practice is part of
`learning`. Catalog: 7 roles, 54 permissions, 58 links. A Global Admin enables
the features for the one pilot institute (O-11). `/me` lists, beside
`disabled_features` and `paused_permissions`, the `never_enabled_features` of
each institute context (off by default and never switched on there), and the
institute's own feature list carries `never_enabled`: pages announce a
"paused" feature only when it was on before, so a default-off feature that was
never rolled out at an institute raises no warning. The account page names the
paused feature of a refused page from the page's own permission
(`FEATURE_PERMISSIONS` in `resources/js/api/features.ts`, pinned to
`FeatureKey::permissions()` by `FeaturePermissionParityTest`).

**Misconception catalogue (Curriculum, D-201).** A per-subject registry
`learning_misconceptions` of immutable keys; each curriculum version declares
misconceptions under its concepts (`curriculum_version_misconceptions`, at
most 6 per concept and 150 per version) with reviewed texts
(`curriculum_misconception_translations`: `title` and `teacher_tip` for
staff, `learner_title` worded as a skill to practise for the child and the
guardian, `guardian_tip` for home). Saved by the outline PUT, copied to new
drafts, part of problems, four-eyes review, the frozen hash (only when
non-empty) and publish; immutable once published.

**Links, kinds and placement (Content, D-202, D-203).** Authors link a wrong
option or word tile of a `choice` or `blank` question, or up to three wrong
numbers of a `number` question, to a misconception of the version's pinned
catalogue (`content_check_misconception_links`; FKs prove the option is wrong
and the misconception is declared there). New content kinds: `practice` (a
short remedy explanation and 3–8 questions for one fixed target,
`content_practice_targets`) and `question_set` (1–20 questions, no
explanation, the teacher's bank). `LessonPlacement` takes an explicit
`$kinds` (default `['lesson', 'refresher']`), so the learner tree, library,
progress, probes and rewards never see a practice or question set, and bank
questions never reach a learner outside an assessment.

**Observations and recurrence (Learning, D-204, D-205).** `AnswerQuestion`
writes append-only `learning_misconception_observations` inside the learner
transaction for **evidence** answers only: one `hit` for the link a wrong
answer matches, one `clean` per misconception linked on a correctly answered
question. Never from assessments, paper marks, staff input or confusion taps
(D-210). The pure `MisconceptionTracker` decides, within 28 Asia/Dhaka days,
`recurring` (hits on ≥ 2 dates and ≥ 2 question lineages), `fading` (then
≥ 3 clean answers on ≥ 2 dates) or `seen`; thresholds live in
`vth.misconceptions` (`Phase5ConfigTest`).

**Targeted practice (D-206).** For each `recurring` misconception with placed
practice material the child gets an offer (learn home, subject page, next
step), never forced. A practice run is a Phase 4 run of kind `practice` in
mode `full` with one round of up to 5 questions (linked ones first),
`focus_misconception_id` FK-proven; grading, evidence, answer stars and the
same-day review are Phase 4's. At most one practice per misconception and
three per Asia/Dhaka date; an open usable practice run is resumed.

**Class checks (Assessment, D-207…D-210, D-225…D-227).** The assigned
teacher builds a check from the bank (`in_app` or `paper`, 3–20 items, window
of at most 14 days, `draft → published → closed` or `cancelled`; phase
`upcoming`/`open`/`ended` computed on read, nothing scheduled). In-app: one
attempt per child of the section, one confirmed answer per item, options
shuffled per attempt, **no correctness, answer or feedback ever sent to the
child**; after the end the child sees "N of M right" only while at least 3
items are not voided. Paper: printed question paper and separate answer key
(browser print, no child data), then per-child mark entry on one phone (letter
A–D, a number, "no answer", or absent), saved whole with a pinned `version`,
graded on the server, audited with counts only. Results per question, per
letter with the misconception behind each wrong letter, and per child in roll
order. **Assessments never write learner state** (no evidence, mastery,
observations, stars or streak days) and no teacher transaction locks a
`learning_profiles` row.

**Read models (Analytics, D-212…D-219, D-235).** Computed on read, lock-free,
with a fixed number of queries (`Phase5QueryCountTest`); no projection table,
cache or scheduler. Teacher class insights (T1) and the per-child page (T2):
concept states folded from evidence of runs at the institute in the
assignment's class subject (never `learning_concept_mastery`), recurring
mistakes with names and a teacher tip, mistakes shown in class tests, study
days, and stuck spots (aggregate, only where at least
`vth.analytics.stuck_spot_min_students` children tapped; the payload carries
that minimum). Only learning recorded since `class_insights` was switched on
at the institute is folded (`data_since`, D-235). Institute Admin overview
(O1) and check oversight (O2): aggregates of the active session with
`CountBand` suppression (`SmallCount::band`, `vth.analytics.min_group_size`
5, floor 3; a count or its complement of 1…min−1 is hidden; both payloads
carry the threshold their legend names). Guardian weekly summary (G1):
Saturday–Friday weeks, this week and three before, facts only (the client
builds the sentences), `paused` only for a feature switched off after being
on, `learning_started` false where learning was never switched on (one
neutral note instead of a week of "did not study" days), and a staff-insights
notice while `class_insights` is on.

**Privacy rules.** Every list of children is in the Phase 2 roster order
(`RosterOrder`); no endpoint accepts `sort` or `order` (every GET has an
allow-list of query keys) and no response ranks, averages or compares
children (D-213, D-181). Staff responses and paths name a child by the
**current enrolment id**, never the user id. Teacher access is re-resolved
per request from the active assignment, never from an assignment an
Institute Admin made for themselves (D-234). The child-level staff endpoints
(T1, T2, T12–T15) serve **signed-in browser sessions only**: a personal access
token gets 403 (`ChildDataChannel`, D-233). Every child-level staff read or
write writes one audit row first, fail-closed, naming the enrolment ids it
showed (D-217). No staff free-text field about children exists (D-224);
children and guardians see only the reviewed `learner_title` and
`guardian_tip` (D-228). Phase 5 JSON is `PrivateJson` (`Cache-Control:
no-store, private`).

**Lock order (D-221, extending D-167, D-141 and D-119).**

```
learning_profiles (the child's own row: FIRST lock of every learner transaction; never taken by a teacher)
users → platform_role_assignments
  ─┬─ institute chain (D-119) … → student_enrollments → instructor_assignments
   │     → assessments → assessment_items → assessment_paper_sheets → assessment_paper_marks
   │     → guardian_student_links → account_role_assignments
   │     └─ learner chain, branching from assessments (S, attempt writers only):
   │           assessment_attempts → assessment_answers → learning_remediations → learning_runs
   │           → learning_run_questions → learning_responses → learning_misconception_observations
   │           → learning_confusions → learning_concept_evidence → learning_concept_mastery (asc concept)
   │           → learning_remediation_steps → learning_star_events → learning_badge_awards
   └─ content chain (D-141) … → curriculum_concept_prerequisites → learning_misconceptions
         → curriculum_version_misconceptions → curriculum_misconception_translations → contents
         → content_versions → … → content_check_items → … → content_check_misconception_links
         → content_practice_targets → content_slides → content_slide_translations → media_assets
      learner and teacher assessment writers: SHARED locks only, in chain order, after all their other locks —
      curricula → the current curriculum_versions row → (T8, T9) contents → content_versions
```

Teacher writers (`AssessmentLocks::write`) hold only shared institute-chain
locks, X on the assessment and its items, sheets and marks, then shared
content-chain locks; rows another transaction may have committed during a
lock wait are read with locking reads. Attempt writers run under
`LearnerLocks::write(…, InstituteAssessmentsTake)`: profile X, enrolment S,
assessment S by primary key, then their own attempt and answer rows. The O-12
erasure follows the same order (learner batches: profile X → membership S →
enrolments S; paper batches: membership S → enrolments S → assessments S →
sheets X). Unique races of teacher writers go through
`AssessmentIdempotency` (a create-key race re-runs once and replays; a first
paper-sheet race answers 409 with the committed `version`).
`Phase5ConcurrencyTest` proves each race. The full order and the reasoning
are in `decisions.md` ("Phase 5 lock order").

**Retention (O-12, Learning `Erasure/`).** `vth:learning:erase-departed`
erases a child's learning and assessment history at an institute 12 months
after the child left it (`LearnerDeparture`: no live enrolment there; the
later of the last enrolment end and a revoked membership's end; an active
membership with no live enrolment counts as left, because V1 never revokes a
student membership). `EraseInstituteHistory` deletes children-first in short
batches (`vth.retention.erasure_batch_size`, 500) under the lock order above,
rebuilds the mastery projection from the evidence that remains, removes the
`learning_profiles` row when nothing is left, and writes one counts-only
`learning.history_erased` audit row; a failed re-check stops it
(`interrupted`). It is scheduled daily with no code-level gate; the owner's
approval of a `--dry-run` before the scheduler runs on `vth_platform` is the
gate (`database-safety.md` → Learner-data retention; rules R1–R11 in
`decisions.md`). `LearnerRetentionTest` covers it.

**Frontend.** New route areas `teaching.ts` (teacher insights, practice
sheet, checks, builder, print, results, paper marks), `oversight.ts`
(Institute Admin overview and check oversight) and `assessments.ts` (the
student's checks and `AttemptPlayer`), plus the practice launcher in
`learning.ts` and the catalogue page in `curriculum.ts`. Charts are accessible
HTML tables and CSS bars with the number in text (no chart package); print
pages use `print.css`. New i18n namespaces `insights` and `assessments`
(staff, আপনি); child copy stays in `learning` (তুমি), guardian copy in
`guardians`. No child data is kept in browser storage. A table whose every
column matters on a phone (the misconception catalogue, the teacher's and
the Institute Admin's check lists, the paper-marks roster) carries
`.data-table--cards` (`panel.css`): at 640 px and below each row becomes a
stacked card, each cell naming its column through `data-label` (drawn with
an empty alternative text, so assistive tech reads the real header), instead
of scrolling sideways. Other tables keep the Phase 1E scroll region.

**Tests.** Pest: `tests/Feature/Phase5` (schema, routes, authorization
matrix, privacy and query allow-lists, audit, concurrency, query counts,
features), `tests/Feature/Analytics`, the Assessment, Learning, Content and
Curriculum feature tests, and `Phase5ConfigTest`. Vitest covers the pages,
components and tone tests. Playwright: `tests/e2e/panels/mistakes-1-studio`,
`mistakes-2-practice` and `mistakes-3-classroom` (Class 3 Bangla, a fresh
institute per file, multi-day history from the guarded
`vth:testing:learning-history`; `--grep "Phase 5 mistakes"`, 19 steps plus
setup), which write 39 views at 1440 and 375 px (01–08 Studio, 09–15
practice and the guardian week, 16–39 class checks and insights) to
`storage/playwright/screenshots/phase-5/` (gitignored).

## Help (user manual)

An in-app user guide with screenshots (owner request 2026-10-08, standalone;
not a phase). Public pages in the `PublicLayout`, readable signed in or out,
`noindex`:

- `/help` (route `help`): pick a role. `/help/:role` (route `help-role`) for
  `start`, `guardian`, `student`, `instructor`, `institute-admin`, `content`
  and `global-admin`; any other role is the 404 page (client and server:
  `routes/web.php` `help` and `help.role`, metadata key `help` in
  `meta.json`, `lang/*/web.php` and `SpaShell::PAGES`).
- Links in: the sign-in pages' "সহায়তা নিন" (`AuthLayout`) and a "সাহায্য"
  link in the panel header (`PanelLayout`, an icon under 640 px). The homepage
  is unchanged.
- Shell text: the eager namespace `locales/{bn,en}/help.json`. Guide text:
  one JSON file per role and language in `resources/js/i18n/help/<lang>/`,
  loaded lazily by `resources/js/help/content.ts` (one chunk each; none in the
  entry bundle), Bangla fallback. Plain text only, rendered as text (no
  `v-html`); the schema is `resources/js/help/types.ts` and
  `validate.ts`, and `__tests__/guides.spec.ts` checks every guide, the bn/en
  outline (same sections and screenshots in the same places) and every
  screenshot file.
- Screenshots: `public/help-shots/<lang>/<id>.webp` (1280 px) and
  `<id>.phone.webp` (390 px, shown at 600 px and below), listed in
  `resources/js/help/shots.json`. Never under `public/help`: a real folder
  there is served by the web server instead of the `/help` route. 53 ids per
  language, 23 with a phone capture (every start, guardian and student
  screenshot, and `instructor-paper-marks`), 152 files, about 5.5 MB, each
  under 120 KB.
- Capture: `npm run help:screenshots` (needs `npm run build` first, and
  `npm run build` again afterwards: the manifest's image sizes are bundled
  into the Help page, so the e2e Help tests fail on a build older than the
  capture) runs the
  Playwright project `manual` (`tests/e2e/manual`, skipped unless
  `VTH_HELP_SHOTS=1`). It builds an example world through the API on
  `vth_platform_test` only, with invented names and no test codes, hides
  passwords and writes the files and the manifest. Every mobile number on
  screen (Latin or Bangla digits, with or without +880) is blanked to its
  operator (`017••••••••`) and every EIIN to `••••••`, and the capture fails
  if either still shows in the captured region; forms show the app's
  placeholder `017xxxxxxxx` or an `example.com` email, and the world's EIINs
  are invented (9xxxxx). A sign-in screen is captured as its form side
  only (the brand panel's points are not app features). Every screenshot of
  the start, guardian and student guides has a phone capture
  (`tests/e2e/manual/support/plan.ts`; each capture test checks it). Run it
  right after `php artisan test`, on a freshly migrated test database, so
  first drafts read "version 1" and the Global Admin's default list shows the
  example schools. A full run takes about 20 minutes.
- Tests: Vitest (`resources/js/help`, `pages/help`, `components/help`; also
  every “quoted” label of a guide is still interface text of that language,
  `__tests__/quotes.spec.ts`, and every start, guardian and student
  screenshot has a phone capture) and
  Playwright `tests/e2e/interactions/help.spec.ts` (every guide in both
  languages: headings, "On this page" links, every screenshot loads, axe,
  no overflow at 375 px, phone captures on phones; the links in; the server
  routes and the 404).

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
password reissue. Phase 1D-C adds account role assignment, guardian
registration, student application events, student account creation, first
password set, guardian link requests, invitations, acceptance, decline,
withdrawal, verification, rejection, revocation and primary changes, and
student temporary password reissue (identifiers only; never names, notes,
reasons or passwords).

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
`vth:institute-documents:clean` (hourly) and, since Phase 3,
`vth:content-media:clean` (hourly), each without overlapping. Phase 4
schedules nothing: refreshers and streaks are computed on read, and
`vth:content-media:check-lottie` is a report-only command run by hand.
Phase 5 schedules nothing of its own either: assessment phases, insights and
the guardian week are computed on read (D-218, D-225).
Owner decision O-12 adds `vth:learning:erase-departed` (daily, without
overlapping): a child's learning and assessment history at an institute is
erased one year after the child left it, children-first, in short batches,
with one counts-only audit row per erasure (`--dry-run` counts and writes
nothing; see `docs/database-safety.md` → Learner-data retention). Erasure is
disabled in code until the owner approves it (`VTH_LEARNER_ERASURE_ENABLED`,
default false; while off, runs erase and audit nothing and the dry run still
works). "Left" means no current or planned class enrolment at the institute
(owner decision O-15).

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
| User-manual screenshots (test database; writes `public/help-shots` and `resources/js/help/shots.json`) | Playwright | `npm run help:screenshots` |
| Browser: institute, instructor, guardian and student onboarding and panels, academic structure, curriculum and content, check questions, slide decks, learning, mistakes, practice, class checks and insights (test database) | Playwright + axe | `npm run test:e2e -- --project=panels` (one phase: add `--grep "Phase 2 academic"`, `"Phase 3 curriculum"`, `"Phase 4 "` or `"Phase 5 mistakes"`) |

Browser tests need the Chromium headless shell once: `npm run test:e2e:install`.
They start a read-only server for the design reference (the in-repo copy
`tests/e2e/parity/reference/` of `D:\VTH-Frontend`, with the owner-approved
wording) and `php artisan serve`
with `APP_ENV=testing`, the test database, a high registration rate limit and
documents stored under `storage/playwright/institute-documents`.

The full-stack specs write review screenshots (each view at 1440 and 375 px,
with `index.html` and `manifest.json`) to
`storage/playwright/screenshots/phase-N/` (gitignored); the first spec of a
phase empties its folder, so run a phase's specs together: Phase 2 22 views, Phase 3 29, Phase 4 38 (checks 01–03,
decks 04–15 including the PowerPoint import and the student playing the PowerPoint, picture, animation and PDF
decks, learner flow 16–38) and Phase 5 39.

Database-backed tests are opt-in per file and restricted to `vth_platform_test`
(see `database-safety.md`). Lock-contention tests hold row locks from a second
connection on committed test data (`CommittedTestData`). The full homepage parity matrix is kept for major
public UI changes and release candidates; routine phases run the four-state
homepage smoke check (1440 light, 760 light, 375 light, 375 dark).
