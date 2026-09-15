# Handoff

Short orientation for the next session. Details live in the linked documents;
this file does not repeat them. It contains no secrets.

## Project

- Project: `D:\VTH-Platform` — Laravel 13 REST API + Vue 3 (TypeScript) SPA.
- Read-only design reference: `D:\VTH-Frontend` (never modify; 19 files).
- Agent rules: [`CLAUDE.md`](../CLAUDE.md) (identical to `AGENTS.md`).

## Status

- Accepted: Phase 1A (foundation), 1B (design migration), 1C (password
  authentication), 1D-A (Global Admin, institute registration and approval,
  both admin panels), 1D-B (instructor onboarding and panel) and **1D-C**
  (accepted by the owner after manual testing and the members-list correction
  below). Do not start the next phase until the owner approves it.
- **Phase 1D-C** (guardian registration and guardian-led
  enrolment, Institute Admin approval creating a passwordless student with a
  verified primary guardian link, one-time first password by the applying
  guardian, guardian link requests, invitations and decisions, institute-managed
  student and guardian accounts, strict student temporary-password reissue,
  guardian and student panels). The five Phase 1D-C migrations ran on
  `vth_platform` after owner approval and backup (batch 4, verified).
- Post-test correction (no migration): on the Institute Admin members list,
  active Student rows show "অভিভাবক যুক্ত করুন" / "Add guardian" without
  verified guardians and "আরেকজন অভিভাবক যুক্ত করুন" / "Add another guardian"
  with them, beside "যাচাই করা অভিভাবক: n" / "Verified guardians: n".
  `GET /institutes/{institute}/memberships` adds `verified_guardians` to
  Student rows (verified links of this institute only) solely for viewers
  holding `institute.guardian_links.view`; the link still needs
  `institute.guardian_accounts.create` and the add-guardian API re-checks
  everything.
- Members-list follow-up (no migration): the count is now a "অভিভাবক দেখুন (n)"
  / "View guardians (n)" button (shown whenever the server sends the count)
  opening an accessible modal (`StudentGuardiansDialog`: focus trap, Escape,
  focus return; loading, empty, error and retry states) with each verified
  guardian's name, relationship, primary badge and masked mobile number.
  Data comes from the new `GET /institutes/{institute}/memberships/{membership}/guardians`
  (`institute.guardian_links.view`; Student members of this institute only,
  else 404; verified links only; no notes or reasons; `no-store`). The
  existing guardian-links list was not reused because it returns internal
  notes and has no per-student filter.
- **Phase 1D-D Gate 2 (implemented, awaiting the migration checkpoint and
  owner acceptance)**: institute feature control (Global Admin) and Instructor
  permission delegation (Institute Admin), option A only. Effective
  permissions, feature gates, restricted review, concurrency and the Vue
  screens are in place; see `architecture.md` "Feature control and Instructor
  delegation" and D-093…D-101. The three migrations have **not** run on
  `vth_platform`.
- Git: branch `main`. Phase 1D-C commits: `0f46f32` (API), `d4b5d25` (tests),
  `4a6b1df` (error-code fix), `9c53327` (pages), `f284ce4` (page and browser
  tests), `68f1244` and `47831b4` (docs), `4c59d7f` (migration record),
  `f5cf720` and `3c01a20` (members-list follow-ups). Phase 1D-D: `2cff627`
  (effective permissions), `1661323` (feature control, applicant gates,
  delegation API), `0641b61` (Vue screens, `paused_permissions`, SHA-256
  revision), then the docs commit.
- Git history must not be rewritten, squashed or amended.

## Governing decisions (preserve)

- V1 is password-only: no OTP, no SMS, no fake verification (D-032).
  `user_identities.verified_at` stays null; approvals never verify contacts or
  change account status. Guardian link `verified_at` is link verification only.
- Keep the existing authentication (Phase 1C) and the access model: no role
  column, custom roles/permissions (scopes `platform`, `institute`,
  `account`), no `Gate::before` bypass, path-based institute context
  re-authorised per request (and re-checked inside institute writers), token
  abilities only a ceiling and never widened, client `institute_id` never trusted.
- Phase 1D-B owner decisions (D-063…D-076) remain in force.
- Phase 1D-C owner decisions (D-077…D-092): guardian-led or institute-managed
  student registration only; Guardian is an account role that never grants a
  child without an active verified link; child name and relationship only;
  server-generated usernames; applying guardian sets the first password once
  (never replaces); recovery of chosen passwords deferred; 4 verified
  guardians per child, 5 open applications per guardian; "Register as a
  guardian" under the Guardian option on `/login`; guardians may revoke their
  own link with a last-guardian warning.
- Phase 1D-D decisions (D-093…D-101): core means exempt from feature gating,
  never granted; role defaults and ceilings stay distinct; unmapped permissions
  fail closed; delegation option A only; the three features default on and new
  features need an explicit default; disabling pauses staff work and new
  applications but keeps account, withdrawal, student panels and verified
  guardian access; grants are kept and reactivate; no explicit denies; saves
  pin `version` / grant `revision` under a fixed lock order.
- Keep the approved design and visual parity; Bangla default, English secondary.

## Documentation

- [`architecture.md`](architecture.md) — authentication, access control,
  institute registration, instructor and student/guardian onboarding,
  documents, audit, bootstrap, schedule
- [`api-conventions.md`](api-conventions.md) — endpoints, abilities, error codes
- [`decisions.md`](decisions.md) — owner answers and decisions (D-001…D-101, open items)
- [`database-safety.md`](database-safety.md) — rules, migration protocol,
  Phase 1D-B, 1D-C and 1D-D migrations, fix-forward recovery, `CommittedTestData`
- [`localization.md`](localization.md), [`design-migration.md`](design-migration.md),
  [`english-copy-review.md`](english-copy-review.md)
- Master product specification: not in the repository; the owner's phase
  briefs govern.

## Database state

- `vth_platform`: all 24 migrations ran — Phase 1C (batch 1), 1D-A (batch 2),
  1D-B (batch 3) and 1D-C (batch 4: `account_role_assignments`,
  `student_applications`, `student_application_status_histories`,
  `guardian_student_links`, student/guardian access catalog), run after owner
  approval and backup and verified read-only (schema, CHECKs, generated
  unique indexes, catalog 5/26/26 with correct scopes, existing data unchanged
  by content hash; see `database-safety.md`). Fix-forward only.
- Phase 1D-D: 3 migrations **pending on `vth_platform`**
  (`2026_09_19_100001_create_institute_feature_states_table`,
  `…100002_create_membership_permission_grants_table`,
  `…100003_insert_feature_delegation_catalog`; catalog becomes 5/30/30).
  `migrate:status` and `migrate --pretend` were read only. Run only after the
  owner approves the migration checkpoint and takes a backup.
- The owner has real Global Admin, Institute Admin and instructor data from
  manual testing. **Do not assume the database is empty**; row counts are
  unknown. Never record or print credentials.
- `vth_platform_test`: test data only (Pest and Playwright). Pest's schema
  tests and Playwright's setup (`migrate` with `DB_DATABASE=vth_platform_test`)
  exercise all 27 migrations. Note: `migrate:status --env=testing` reports
  `vth_platform`, not the test database, so do not use it to check the test
  schema.
- Never against `vth_platform`: `migrate:fresh`, `migrate:refresh`,
  `migrate:reset`, `migrate:rollback`, `db:wipe`, seeders, test-account
  commands. If a migration fails part-way, stop and propose a fix-forward repair.

## Latest automated results (end of Phase 1D-D Gate 2)

Pest 719 passed (full suite; the first full run failed 1 of 719 because the
architecture rules forbid `sha1` in the grant revision; fixed with SHA-256,
then the delegation, feature-access, concurrency and architecture tests (22)
and the full suite passed) · Vitest 154 passed · type-check, Pint, Prettier
and `npm run build` clean · Playwright `panels` 21 + setup passed (includes the
new `feature-delegation.spec.ts`: delegation from the members list, restricted
delegated review, feature off pausing delegated access and the applicant
notice, feature on restoring it, axe on each new screen) · `e2e` 56 passed
(including `a11y › staff sign-in (light)`) · homepage four-state smoke 4 passed
(17 reference captures). Full parity matrix not run (no homepage change).
Audits not run (no dependency change). Logs were kept outside the repository
during the run; no failure traces were produced.

### Earlier: end of Phase 1D-C Gate 2

Pest 669 passed (includes real lock-contention tests for invitations, first
passwords, primary guardians and duplicate requests) · Vitest 140 passed ·
type-check, Pint, Prettier, build clean · audits 0/0 · Playwright `panels`
17 + setup passed (7 new guardian/student flows with axe) · `e2e` 55 passed,
1 failed in the full run: `a11y › staff sign-in (light)`. Its error text and
trace were not preserved (the log kept only the summary and the next
Playwright run cleared `storage/playwright/results`), so the cause is
unknown. That full `e2e` run took 21.9 minutes, far longer than usual, which
points to machine load or timeouts rather than a rule violation, but this is
unproven. Not reproduced: the test alone (light, dark), the whole a11y spec in
original order (23 passed, 56 s) and the 11 sign-in/account a11y tests
repeated 5 times (55 passed) all passed with unchanged assertions. The only
Phase 1D-C change on `/staff/login` is the recovery text inside a closed
`<details>`, which axe does not evaluate. Treat as intermittent; if it
recurs, keep the trace. Homepage four-state smoke 4 passed. Full parity
matrix not run (no homepage change).

Members-list correction (targeted only): Pest 146 passed
(`StudentAccountTest` with the new authorised count test,
`InstructorCredentialReissueTest`, localization parity) · Vitest 21 passed
(new `member-guardians.spec.ts`, guardian and instructor page specs) ·
type-check, Pint and Prettier clean. The Playwright guardian spec's link name
was updated for the new label but not rerun.

View-guardians modal (targeted only): Pest 16 passed (new
`StudentGuardiansListTest`: verified-only, institute scope, primary first,
masked phone, no notes; 404 for other institutes and non-students; 403 without
`institute.guardian_links.view`, for instructors, students and narrower
tokens; plus `StudentAccountTest`) · Vitest 24 passed (`member-guardians.spec.ts`
button, loading, list, Escape, error/retry, empty) · type-check, Pint,
Prettier and `npm run build` clean · Playwright `panels` guardian spec 7 + setup
passed, now opening the modal as an Institute Admin (content, masked number,
no other student's guardian, axe, Escape and focus return; screenshot
reviewed).

## Open items

- Unexplained intermittent failure of `a11y › staff sign-in (light)` in one
  full `e2e` run (see results above); keep the trace if it recurs.
- Per-member explicit denies and delegation beyond option A are not
  implemented (owner decision for this phase).
- Account recovery for forgotten chosen passwords (separate slice).
- Sole Institute Admin who also teaches or applies as guardian at their own
  institute cannot be approved (self-review forbidden; deferred).
- Membership suspension/reinstatement, role removal (later phase).
- Malware scanning of uploads before production (`scan_status = not_scanned`).
- Retention periods for submitted documents, audit records and IP addresses.
- Verify division/district list against BBS geocodes before production.
- Owner review of Bangla wording (registration, review, panels, instructor,
  guardian and student pages, API/auth).
- Operator must configure the scheduler (`php artisan schedule:run` every minute).
- Production PHP upload limits at least 6M / 8M.
- Some approved homepage marketing tokens are below 4.5:1 contrast (unchanged).
- PHP 8.3 is security-only; plan PHP 8.4 before production.

## Next

1. Phase 1D-D migration checkpoint: the owner reviews the three migrations,
   catalog effects, SQL preview and risks, takes a backup and approves
   `php artisan migrate` on `vth_platform`; then verify read-only.
2. Owner manual testing and acceptance of Phase 1D-D. Academic and content
   work (Phase 2) stays out of scope until briefed.

## Working rules

- Work only in the approved phase and gate; stop at each gate.
- Concise progress updates; report blockers and failed safety conditions.
- Targeted tests during implementation; complete suites once at the end;
  four-state homepage smoke instead of the full parity matrix.
- Inspect staged files before every commit; no secrets, logs, build output,
  screenshots, `vendor` or `node_modules`.
