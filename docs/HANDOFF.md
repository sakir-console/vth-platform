# Handoff

Short orientation for the next session. Details live in the linked documents;
this file does not repeat them. It contains no secrets.

## Project

- Project: `D:\VTH-Platform` — Laravel 13 REST API + Vue 3 (TypeScript) SPA.
- Read-only design reference: `D:\VTH-Frontend` (never modify; 19 files).
- Agent rules: [`CLAUDE.md`](../CLAUDE.md) (identical to `AGENTS.md`).

## Status

- Accepted: Phase 1A (foundation), 1B (design migration), 1C (password
  authentication) and 1D-A (Global Admin, institute registration, review,
  approval, Global Admin and Institute Admin panels).
- **Phase 1D-B Gate 2 implemented** (instructor self-registration and
  applications, Institute Admin review and approval, admin-created instructor
  accounts with one-time temporary passwords and guarded reissue, instructor
  panel, multi-institute and multi-role `/me`). The three Phase 1D-B
  migrations ran on `vth_platform` after owner approval and backup (verified).
  **Not yet accepted: waiting for the owner's manual testing.** Do not start
  Phase 1D-C.
- Git: branch `main`. Phase 1D-B commits: `d3dfe74` (API), `5665e1e` (pages),
  `dbdbfa6` (tests), `fab4a5d` (docs), `20850a2` (handoff), then the commit
  recording the migration. Working tree clean after that commit.
- Git history must not be rewritten, squashed or amended.

## Governing decisions (preserve)

- V1 is password-only: no OTP, no SMS, no fake verification (D-032).
  `user_identities.verified_at` stays null; approvals never verify contacts or
  change account status.
- Keep the existing authentication (Phase 1C) and the access model: no role
  column, custom roles/permissions, no `Gate::before` bypass, path-based
  institute context re-authorised per request (and re-checked inside institute
  writers), token abilities only a ceiling and never widened, client
  `institute_id` never trusted.
- Phase 1D-B owner decisions (D-063…D-076): Instructor role is deny-by-default
  (workspace view only); directory lists active, set-up institutes (name or
  exact EIIN, no EIIN in results); contacts full only in the reviewer detail;
  72-hour temporary passwords; reissue is a separate permission with strict
  ownership conditions and the admin's own password; self-approval forbidden
  (sole-admin case deferred); designation and optional message, no documents;
  "Apply as an instructor" link on `/staff/login`.
- Keep the approved design and visual parity; Bangla default, English secondary.

## Documentation

- [`architecture.md`](architecture.md) — authentication, access control,
  institute registration and approval, instructor onboarding, documents,
  audit, bootstrap, schedule
- [`api-conventions.md`](api-conventions.md) — endpoints, abilities, error codes
- [`decisions.md`](decisions.md) — owner answers and decisions (D-001…D-076, open items)
- [`database-safety.md`](database-safety.md) — rules, migration protocol,
  Phase 1D-B migrations, fix-forward recovery, `CommittedTestData`
- [`localization.md`](localization.md), [`design-migration.md`](design-migration.md),
  [`english-copy-review.md`](english-copy-review.md)
- Master product specification: not in the repository; the owner's phase
  briefs govern.

## Database state

- `vth_platform`: all 19 migrations ran — Phase 1C (batch 1), Phase 1D-A
  (batch 2) and Phase 1D-B (batch 3: `instructor_applications`,
  `instructor_application_status_histories`, instructor access catalog), run
  after owner approval and backup and verified read-only (schema, catalog,
  existing data unchanged by content hash; see `database-safety.md`).
  Fix-forward only.
- The owner has real Global Admin and Institute Admin data from manual
  testing. **Do not assume the database is empty**; row counts are unknown.
  Never record or print credentials.
- `vth_platform_test`: all 19 migrations; test data only (Pest and Playwright).
- Never against `vth_platform`: `migrate:fresh`, `migrate:refresh`,
  `migrate:reset`, `migrate:rollback`, `db:wipe`, seeders, test-account
  commands. If a migration fails part-way, stop and propose a fix-forward repair.

## Latest automated results (end of Phase 1D-B Gate 2)

Pest 568 passed (includes real lock-contention tests) · Vitest 129 passed ·
type-check, Pint, Prettier, build clean · audits 0/0 · Playwright `panels` 11
(5 new instructor flows with axe), `auth` 8 + setup, `e2e` 56 passed ·
homepage four-state smoke 4 passed. Full parity matrix not run (no homepage
change).

## Open items

- Owner manual testing and acceptance of Phase 1D-B.
- Sole Institute Admin who also teaches cannot be approved (deferred).
- Membership suspension/reinstatement and Instructor role removal (later phase).
- Malware scanning of uploads before production (`scan_status = not_scanned`).
- Retention periods for submitted documents, audit records and IP addresses.
- Verify division/district list against BBS geocodes before production.
- Owner review of Bangla wording (registration, review, panels, instructor
  pages, API/auth).
- Operator must configure the scheduler (`php artisan schedule:run` every minute).
- Production PHP upload limits at least 6M / 8M.
- Some approved homepage marketing tokens are below 4.5:1 contrast (unchanged).
- PHP 8.3 is security-only; plan PHP 8.4 before production.

## Next

1. Owner manually tests self-registration, review, approval, admin-created
   accounts, reissue, the instructor panel and closed access, then decides on
   Phase 1D-B acceptance.
2. Do not start Phase 1D-C until the owner approves it. Student and Guardian
   onboarding, feature entitlements, delegation and Phase 2 assignments stay
   out of scope until then.

## Working rules

- Work only in the approved phase and gate; stop at each gate.
- Concise progress updates; report blockers and failed safety conditions.
- Targeted tests during implementation; complete suites once at the end;
  four-state homepage smoke instead of the full parity matrix.
- Inspect staged files before every commit; no secrets, logs, build output,
  screenshots, `vendor` or `node_modules`.
