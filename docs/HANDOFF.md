# Handoff

Short orientation for the next session. Details live in the linked documents;
this file does not repeat them. It contains no secrets.

## Project

- Project: `D:\VTH-Platform` — Laravel 13 REST API + Vue 3 (TypeScript) SPA.
- Read-only design reference: `D:\VTH-Frontend` (never modify; 19 files).
- Agent rules: [`CLAUDE.md`](../CLAUDE.md) (identical to `AGENTS.md`).

## Status

- Accepted: Phase 1A (foundation), 1B (design migration), 1C (password
  authentication) and **1D-A (Global Admin, institute registration, review,
  approval, Global Admin and Institute Admin panels)**. The owner tested both
  panels manually with no issues.
- Git: branch `main`; HEAD before this handoff commit is `c7f7b8e`
  (docs: record the Phase 1D-A migration of vth_platform); working tree clean.
  Phase 1D-A commits: `ffd4e23`, `0b59ccb`, `94338fa`, `0b835e3`, `22fb0d7`,
  `6d28509`, `c7f7b8e`.
- Git history must not be rewritten, squashed or amended.

## Governing decisions (preserve)

- V1 is password-only: no OTP, no SMS, no fake verification (D-032).
  `user_identities.verified_at` stays null; approvals never verify contacts or
  change account status.
- Keep the existing authentication (Phase 1C) and the Phase 1D-A access model:
  no role column, custom roles/permissions, no `Gate::before` bypass,
  path-based institute context re-authorised per request, token abilities
  never widened, client `institute_id` never trusted.
- Keep the approved design and visual parity; Bangla default, English secondary.

## Documentation

- [`architecture.md`](architecture.md) — authentication, access control,
  institute registration and approval, documents, audit, bootstrap, schedule
- [`api-conventions.md`](api-conventions.md) — endpoints, abilities, error codes
- [`decisions.md`](decisions.md) — owner answers and decisions (D-001…D-062, open items)
- [`database-safety.md`](database-safety.md) — rules, migration protocol, fix-forward recovery
- [`localization.md`](localization.md), [`design-migration.md`](design-migration.md),
  [`english-copy-review.md`](english-copy-review.md)
- Master product specification: not in the repository; the owner's phase
  briefs govern.

## Database state

- `vth_platform`: Phase 1C migrations (batch 1) and the 12 Phase 1D-A
  migrations (batch 2, run 2026-09-16 after approval and backup; verified).
  16 migrations in total. Fix-forward only.
- The owner has bootstrapped the Global Admin and created Institute Admin data
  through manual testing. **Do not assume the database is empty**; row counts
  are unknown. Never record or print credentials.
- `vth_platform_test`: test data only (Pest and Playwright).
- Never against `vth_platform`: `migrate:fresh`, `migrate:refresh`,
  `migrate:reset`, `migrate:rollback`, `db:wipe`, seeders, test-account
  commands. Every new migration needs approval with names, tables, SQL preview,
  risks and command. If a migration fails part-way, stop and propose a
  fix-forward repair.

## Latest automated results (end of Phase 1D-A)

Pest 451 passed · Vitest 119 passed · type-check, Pint, Prettier, build clean ·
audits 0/0 · Playwright `auth` 9, `panels` 5, `e2e` 56 passed · homepage
four-state smoke 4 passed. Full parity matrix not run (no homepage change).

## Open items

- Malware scanning of uploads before production (`scan_status = not_scanned`).
- Retention periods for submitted documents, audit records and IP addresses.
- Verify division/district list against BBS geocodes before production.
- Owner review of Bangla wording (registration, review, panels, API/auth).
- Operator must configure the scheduler (`php artisan schedule:run` every minute).
- Production PHP upload limits at least 6M / 8M.
- Some approved homepage marketing tokens are below 4.5:1 contrast (unchanged).
- PHP 8.3 is security-only; plan PHP 8.4 before production.

## Next: Phase 1D-B Gate 1 (not started)

Instructor registration, institute-managed instructor creation, approval and a
functional Instructor panel.

- **Gate 1 is planning only:** no file edits, no migrations, no database
  access, no implementation, no account creation. Inspect only relevant code,
  return a design proposal and stop for approval.
- Build on Phase 1D-A memberships, roles, permissions, audit and panels;
  instructor permissions are deny-by-default and granted by the Institute
  Admin within institute limits (O-8).
- Student and Guardian onboarding, feature entitlements and other later
  phases stay out of scope unless the owner approves them.

## Working rules

- Work only in the approved phase and gate; stop at each gate.
- Concise progress updates; report blockers and failed safety conditions.
- Targeted tests during implementation; complete suites once at the end;
  four-state homepage smoke instead of the full parity matrix.
- Inspect staged files before every commit; no secrets, logs, build output,
  screenshots, `vendor` or `node_modules`.
