# Handoff

Short orientation for the next session. Details live in the linked documents;
this file does not repeat them. It contains no secrets.

## Project

- Project: `D:\VTH-Platform` — Laravel 13 REST API + Vue 3 (TypeScript) SPA.
- Read-only design reference: `D:\VTH-Frontend` (never modify; 19 files,
  hashes unchanged at the end of Phase 1C).
- Agent rules: [`CLAUDE.md`](../CLAUDE.md) (identical to `AGENTS.md`).

## Status

- Completed: Phase 1A (foundation), 1B (design migration), 1C (password
  authentication). Phase 1C was delivered and reported; **owner acceptance of
  1C is unknown** at the time of writing.
- Git HEAD before this handoff commit: `caa5ba9` (docs: document Phase 1C
  authentication), branch `main`, working tree clean. Phase 1C commits:
  `ba494d7`, `2bee5bc`, `849b2b1`, `52bf5d5`, `93a8733`, `caa5ba9`.
- Git history must not be rewritten, squashed or amended.

## V1 decision

Password authentication only. **No OTP, no SMS, no fake verification** in V1
(D-032 in [`decisions.md`](decisions.md)). Self-service password recovery is
deferred; recovery goes through the institute (temporary passwords, Phase 1D).

## Authentication as implemented

Described in [`architecture.md` → Authentication](architecture.md). Key paths:

| Area | Path |
| --- | --- |
| Module | `app/Modules/IdentityAccess/` (provider, `routes/api_v1.php`) |
| Credential check, limits, history | `Auth/AuthenticateUser.php`, `Auth/CredentialVerifier.php`, `Auth/LoginRateLimiter.php`, `Auth/RecordLoginAttempt.php` |
| Sessions, tokens, password, preferences | `Actions/StartWebSession.php`, `Actions/EndWebSession.php`, `Actions/IssueApiToken.php`, `Actions/ChangePassword.php`, `Actions/UpdatePreferences.php` |
| Enforcement | `Http/Middleware/EnsureAccountIsActive.php`, `EnsurePasswordIsCurrent.php`, `ApplyUserLocale.php` |
| Identifier normalisation and masking | `Identity/IdentifierNormalizer.php`, `Identity/NormalizedIdentifier.php` |
| Models and enums | `Models/User.php`, `Models/UserIdentity.php`, `Models/LoginHistory.php`, `Enums/` |
| Test-only accounts | `Console/CreateTestingAuthAccounts.php`, `tests/Fixtures/auth-test-accounts.json` |
| API errors | `app/Support/Api/` (codes, renderer, unescaped Unicode JSON) |
| Web | `resources/js/api/auth.ts`, `stores/auth.ts`, `router/guards.ts`, `components/auth/`, `pages/auth/`, `pages/account/` |

Endpoints (`/api/v1`): `auth/session` (POST, DELETE), `auth/tokens` (POST,
GET), `auth/tokens/current` and `auth/tokens/{token}` (DELETE), `me` (GET),
`me/password` (PUT), `me/preferences` (PATCH). Web routes: `/login`,
`/staff/login`, `/account`, `/account/password`.

## Database state

Rules: [`database-safety.md`](database-safety.md) (includes the preflight used).

- `vth_platform`: migrated once (batch 1) — `users`, `sessions`,
  `personal_access_tokens`, `user_identities`, `login_histories`, `migrations`.
  **Fix-forward only** from now on.
- Migrations: `0001_01_01_000000_create_users_table`,
  `2026_09_14_165948_create_personal_access_tokens_table`,
  `2026_09_15_000001_create_user_identities_table`,
  `2026_09_15_000002_create_login_histories_table`.
- `vth_platform_test`: used by Pest (`RefreshDatabase`, guard-checked) and
  Playwright (`auth-setup` project). Its current contents are test data only.
- Drivers: database sessions, file cache, sync queue. No cache, queue, job,
  password-reset, OTP, role or institute tables exist.
- Rows in `vth_platform`: **unknown** (no accounts were created by tooling;
  none are expected).

Never against `vth_platform`: `migrate:fresh`, `migrate:refresh`,
`migrate:reset`, `migrate:rollback`, `db:wipe`, seeders. Every new migration
needs the owner's approval with names, tables, risk and exact command. Never
print or commit `.env` / credentials.

## Latest results (end of Phase 1C)

| Check | Result |
| --- | --- |
| Pest (incl. database tests on `vth_platform_test`) | 286 passed |
| Vitest | 93 passed |
| Type-check, Pint, Prettier, production build | clean |
| Composer / npm audit | 0 advisories / 0 vulnerabilities |
| Playwright `auth` (full stack) | 9 passed |
| Playwright `e2e` (interactions, routes, a11y) | 56 passed |
| Homepage visual smoke (1440 light, 760 light, 375 light, 375 dark) | 4 passed |

Known issues and open items:

- Scheduled pruning (`model:prune` for login history, `sanctum:prune-expired`)
  exists but is not scheduled yet.
- Bangla wording for API, validation and sign-in text needs owner review.
- Colour contrast of some approved homepage marketing tokens is below 4.5:1
  (documented for a later design review; functional auth text is compliant).
- PHP 8.3 is security-only; plan PHP 8.4 before production.
- Laravel's local-disk signed `storage/{path}` routes must be reviewed before
  institute document uploads (open item in `decisions.md`).
- Intermediate Phase 1B/1C commits are not individually verified to build; HEAD
  is.

## Next phase: 1D-A (not started, needs approval)

Global Admin bootstrap and Institute registration → application → approval,
with two minimal functional panels (Global Admin, Institute Admin). Proposed
outline is in the Phase 1C completion report; start with a Gate 1 design and
migration proposal and stop for approval.

Keep these states **separate** (separate columns/tables, never inferred from
each other):

| State | Where |
| --- | --- |
| User account status | `users.status` (`pending`, `active`, `suspended`, `inactive`) |
| Institute application status | future `institute_applications` lifecycle (O-7 in `decisions.md`) |
| Institute membership status | future `institute_memberships` |
| Identity verification | `user_identities.verified_at` (stays null in V1) |

Rules carried forward: roles, memberships and permissions are resolved
server-side (no role column on users, never trust a client `institute_id`);
institute scope fails closed; cross-institute access answers "not found".

## Documents

- Architecture: [`architecture.md`](architecture.md)
- Decisions and owner answers (O-1…O-9, D-001…D-045): [`decisions.md`](decisions.md)
- Database safety: [`database-safety.md`](database-safety.md)
- API conventions: [`api-conventions.md`](api-conventions.md)
- Localization: [`localization.md`](localization.md)
- Design migration and parity method: [`design-migration.md`](design-migration.md)
- English copy review: [`english-copy-review.md`](english-copy-review.md)
- Master product specification (roles, account creation, institutes,
  curriculum, learning, assessments): **not stored in the repository — unknown
  location**; it was provided in the owner's phase briefs. Latest overriding
  decisions are summarised above and in `decisions.md`.

## Working rules for the next session

- Work only in the approved phase; stop at each gate for approval.
- Concise progress updates; report only blockers, failed safety conditions and
  major checkpoints.
- Targeted tests while developing; complete suites once at the end.
- Do not run the full homepage parity matrix unless public UI that it covers
  changes; use the four-state smoke check otherwise.
- Inspect staged files before every commit; no secrets, logs, build output,
  screenshots, browsers, `vendor` or `node_modules`.
