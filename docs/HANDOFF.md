# Handoff

Short orientation for the next session. Details live in the linked documents;
this file does not repeat them. It contains no secrets.

## Project

- Project: `D:\VTH-Platform` — Laravel 13 REST API + Vue 3 (TypeScript) SPA.
- Read-only design reference: `D:\VTH-Frontend` (never modify; 19 files, none
  modified during Phase 1D-A).
- Agent rules: [`CLAUDE.md`](../CLAUDE.md) (identical to `AGENTS.md`).

## Status

- Accepted: Phase 1A (foundation), 1B (design migration), 1C (password
  authentication).
- **Phase 1D-A (Global Admin, institute registration and approval): Gate 2
  implemented and committed on `main`; awaiting owner review.**
- **Checkpoint 1 done (2026-09-16):** after the owner's approval and backup,
  `php artisan migrate` ran the 12 Phase 1D-A migrations on `vth_platform`
  (batch 2) without errors. Verified read-only afterwards: all 16 migrations
  ran; the 11 new tables exist; catalog = 2 roles, 9 permissions, 9 links and
  matches the code (no scope mismatches); both stored generated columns, the
  six unique indexes and 23 foreign keys present (`audit_logs` has none by
  design); no other rows in the new tables; 0 platform role assignments;
  routes, schedule and commands resolve; local-disk storage routes absent.
- **Checkpoint 2 not done:** the owner runs
  `php artisan vth:platform:bootstrap-global-admin` personally in an
  interactive terminal. The temporary password is shown only there and must
  never be pasted anywhere.
- Git history must not be rewritten, squashed or amended.

## V1 decisions that still govern

Password authentication only — no OTP, no SMS, no fake verification (D-032).
Identity `verified_at` stays null; approval never verifies phone or email and
never changes an account's status. Bangla is the default language.

## Phase 1D-A as implemented

Described in [`architecture.md`](architecture.md) (Access control, Institute
registration and approval, Documents, Audit, Global Admin bootstrap,
Scheduled maintenance), [`api-conventions.md`](api-conventions.md)
(endpoints, abilities, error codes) and [`decisions.md`](decisions.md)
(D-046…D-062).

| Area | Path |
| --- | --- |
| Access catalog, platform roles, `/me` access | `app/Modules/IdentityAccess/Access/`, `Models/{Role,Permission,PlatformRoleAssignment}.php` |
| Global Admin bootstrap | `app/Modules/IdentityAccess/Console/BootstrapGlobalAdmin.php` |
| Institute module | `app/Modules/Institute/` (Actions, Access, Documents, Http, Models, Policies, routes) |
| Audit, transactions | `app/Support/Audit/`, `app/Support/Database/ConcurrentTransaction.php` |
| Migrations | `database/migrations/2026_09_16_100001` … `100012` |
| Web panels | `resources/js/layouts/PanelLayout.vue`, `components/panel/`, `pages/{institutes,applications,admin,institute}/`, `api/institutes.ts`, `resources/css/panel/panel.css` |
| Schedule | `routes/console.php` |
| Tests | `tests/Feature/Institute/`, `tests/Feature/Console/`, `tests/Unit/Institute/`, `tests/e2e/panels/`, Vitest specs beside the code |

Key owner decisions applied: EIIN optional, digits-only format check with no
fixed length and no official verification; institute contacts separate from
sign-in identifiers (landlines accepted); platform APIs support sessions and
scoped bearer tokens (abilities never widened); uploads in progress count
toward the five-file limit and block submission, withdrawal and deletion;
one-way `institutes.source_application_id`; "Register your institute" on
`/staff/login`; path-based institute context.

## Database state

- `vth_platform`: Phase 1C migrations (batch 1) and Phase 1D-A migrations
  (batch 2). New tables are empty apart from the access catalog; no Global
  Admin, applications or institutes yet. Row counts of the Phase 1C tables are
  unknown. Fix-forward only.
- `vth_platform_test`: migrated with all Phase 1D-A migrations by Pest and the
  Playwright `auth-setup` project; contains test data only (including
  e2e-created applications and institutes).
- Never against `vth_platform`: `migrate:fresh`, `migrate:refresh`,
  `migrate:reset`, `migrate:rollback`, `db:wipe`, seeders. Never print or
  commit `.env` / credentials. If a real migration fails part-way, stop and
  propose a fix-forward repair; never drop a partially created table routinely.

## Latest results (end of Phase 1D-A Gate 2)

| Check | Result |
| --- | --- |
| Pest (unit, feature, architecture; database tests on `vth_platform_test`) | 451 passed |
| Vitest | 119 passed (18 files) |
| Type-check, Pint, Prettier, production build | clean |
| Composer / npm audit (report only) | 0 advisories / 0 vulnerabilities |
| Playwright `auth` (full stack) | 9 passed |
| Playwright `panels` (full-stack onboarding, both panels, axe) | 5 passed |
| Playwright `e2e` (interactions, routes, a11y) | 56 passed |
| Homepage visual smoke (1440 light, 760 light, 375 light, 375 dark) | 4 passed |

The full 230-state parity matrix was not run (no public homepage change).

## Open items

- Owner checkpoint 2 (Global Admin bootstrap) and manual acceptance testing.
- Malware scanning of uploaded documents before production (`scan_status`
  records `not_scanned`; reviewers are warned).
- Retention periods for submitted documents, audit records and IP addresses.
- Verify the division/district list against BBS geocodes before production.
- Owner review of Bangla wording for registration, review and panel text
  (and the earlier API/auth wording).
- The server scheduler (`php artisan schedule:run` every minute) must be set
  up by the operator; tooling does not change OS scheduling.
- Local PHP upload limits are 2G (`upload_max_filesize`, `post_max_size`);
  production needs at least 6M / 8M.
- Colour contrast of some approved homepage marketing tokens is below 4.5:1
  (unchanged; panel text meets 4.5:1 in both themes).
- PHP 8.3 is security-only; plan PHP 8.4 before production.
- Intermediate commits are not individually verified to build; HEAD is.

## Next phase

Not started and not approved. Instructor, Student and Guardian onboarding,
institute feature limits and instructor delegation remain out of scope until
the owner approves a new phase gate.

## Working rules for the next session

- Work only in the approved phase; stop at each gate for approval.
- Concise progress updates; report only blockers, failed safety conditions and
  major checkpoints.
- Targeted tests while developing; complete suites once at the end.
- Run the four-state homepage smoke check instead of the full parity matrix
  unless public homepage UI changes.
- Inspect staged files before every commit; no secrets, logs, build output,
  screenshots, browsers, `vendor` or `node_modules`.
