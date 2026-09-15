# Decision Log

Short records of decisions that shape the platform. Newest phase last.

## Phase 1A — Foundation

| ID | Decision | Reason |
| --- | --- | --- |
| D-001 | Modular monolith in one Laravel application; modules created only when their phase starts | Clear domain boundaries without microservice overhead; no placeholder folders |
| D-002 | Laravel 13.10.1 skeleton created with `--no-scripts` | The skeleton's post-create scripts create a SQLite file and run migrations |
| D-003 | MySQL only; config fallbacks changed from `sqlite` to `mysql` | Migrations are the schema source of truth; no silent SQLite |
| D-004 | Pest 4.7.8 on PHP 8.3 (phpunit pinned to 12.5.33 by Pest) | Pest 5 requires PHP 8.4 |
| D-005 | Vite 8 and laravel-vite-plugin 3 as shipped by the Laravel 13 skeleton | laravel-vite-plugin 3 requires Vite 8; staying on the framework-supported default |
| D-006 | Vue Router 4.6.4, Pinia 3.0.4, Vitest 4.1.11, TypeScript 5.9.3 | Mature lines preferred over newest majors |
| D-007 | Typed `fetch` client instead of Axios | One less dependency; handles XSRF, locale, abort and error envelope |
| D-008 | No Tailwind; the approved VTH CSS design system is migrated in Phase 1B | Tailwind's reset would alter the approved design |
| D-009 | Temporary `file`/`sync` session, cache and queue drivers | No approved migrations yet; switch with the first migration in 1C |
| D-010 | `SetRequestLocale` registered globally, acting on `/api` only | Localizes 404/405 routing failures; web shell stays Bangla-first |
| D-011 | Stable dotted error codes (`ApiErrorCode`), localized messages | Clients branch on codes; messages can change per language |
| D-012 | CORS denies cross-origin browser access unless configured | SPA is same-origin; native apps do not need CORS |
| D-013 | Destructive database guard with three enforcement layers | Protect `vth_platform`; only `testing` + `*_test` may be refreshed |
| D-014 | Skeleton `CLAUDE.md`/`AGENTS.md` bootstrap text replaced | It instructed agents to install PHP 8.5 via a remote script and an agent package, contrary to project rules |

## Owner answers carried into later phases

| ID | Topic | Decision |
| --- | --- | --- |
| O-1 | English content | Drafted from approved Bangla in 1B; missing English falls back to Bangla; no placeholder text |
| O-2 | Visual regression | Playwright in 1B (no browser binaries downloaded in 1A) |
| O-3 | Newsletter | Fake success removed in 1B; form visible but disabled — "শীঘ্রই চালু হচ্ছে" / "Coming soon"; no backend in Phase 1 |
| O-4 | Fonts | Self-host Hind Siliguri WOFF2 in 1B if the licence permits; keep weights and fallbacks |
| O-5 | Staff login | Separate `/staff/login` in AuthLayout; small "Staff sign-in" link added to guardian login in 1C |
| O-6 | Test database | `vth_platform_test`, created by the owner before database-backed tests |
| O-7 | Institute lifecycle | draft → pending_verification (contact verified, fields complete, EIIN format valid) → pending_global_approval → approved / rejected / more_information_required |
| O-8 | Instructor permissions | Deny by default; Institute Admin assigns explicitly; Phase 2 adds assignment scoping |
| O-9 | Institute documents | PDF/JPG/JPEG/PNG, ≤ 5 MB each, ≤ 5 per application, private storage, randomized names, authorized access only, no public URLs |

## Standing decisions from the brief

- Custom permission system (no Spatie Permission): enabled institute feature ∩
  role baseline ∩ membership grant.
- ULIDs for domain tables.
- No fake "VTH Direct" institute; independent learners are out of the initial scope.
- No AI agents, LLM orchestration or AI dependencies; learning logic is rule-based.

## Phase 1B — Existing design migration

| ID | Decision | Reason |
| --- | --- | --- |
| D-015 | @playwright/test 1.62.1 with Chromium headless shell only, installed inside `node_modules` via `scripts/playwright.mjs` | 1.63.0 was 10 days old; no global browser installs |
| D-016 | playwright-core pinned to 1.62.1 at the top level | Dedupes the peer copy @axe-core/playwright would otherwise pull (1.63.0) |
| D-017 | @axe-core/playwright 4.13.0 | Owner decision D (accessibility testing) |
| D-018 | Hind Siliguri self-hosted from the exact Google Fonts v14 WOFF2 files the approved design loads | Identical rendering; SIL OFL 1.1 permits redistribution; no runtime dependency on Google |
| D-019 | Approved CSS split programmatically into per-component, non-scoped BEM files | Keeps rule text identical; scoped styles would change specificity |
| D-020 | Login classes renamed `.step*` → `.auth-step*`; shared `.icon-btn` with `--surface` variant | Route CSS persists after SPA navigation, so generic classes must not collide |
| D-021 | Language switch in the header tools and login top bar, excluded from parity screenshots only | Language selection is required; the approved design had no control |
| D-022 | Unavailable destinations rendered by `ComingSoonLink` (no `href`, `aria-disabled`, focusable) | Never navigates to `#` or jumps to the top; accessible disabled state |
| D-023 | Login visual fixtures: route registered only for local/testing, middleware 404 elsewhere, client route only with the server marker | Owner decision C; tested in a production-booted application |
| D-024 | Shell pages start no session; unknown public paths return a real 404 | No cookies on page loads; correct status for crawlers |
| D-025 | Images: GD-built WebP + fallback derivatives, originals kept unserved | Owner rule: optimise without altering originals |
| D-026 | Colour contrast is gated as "no new failures versus the approved design" | Several approved tokens are below 4.5:1; changing them is a design decision for the owner |
| D-027 | Commit boundaries grouped by dependency (assets, i18n, UI, home, auth + routes, tests, docs); accessibility fixes live inside the component commits | The fixes are part of each component's markup, not a separable change |
| D-028 | Parity harness pauses the page clock, waits for finite animations before each capture and injects the exclusion stylesheet | Flowing fake time, settling reveal transforms and an unreliable screenshot `style` option produced differences that were not in the design |
| D-029 | Parity projects launch Chromium with `--disable-lcd-text`; tolerance unchanged | LCD vs grayscale text anti-aliasing followed document origin and CSS packaging (same reference DOM differed by origin), not markup or styles |
| D-030 | Focus into panels revealed by a `visibility` transition retries each frame (`focusWhenReady`) | A single focus call right after opening is silently ignored while the panel is still hidden |
| D-031 | Impact-section photographs are masked in parity screenshots; their boxes are still compared | Lossy WebP derivatives (owner-required optimisation) cannot match browser-downscaled original JPEGs pixel for pixel; 99.8% of that section's difference was inside the photos |

## Phase 1C — Password-based identity and authentication

| ID | Decision | Reason |
| --- | --- | --- |
| D-032 | OTP and SMS excluded from V1; every account uses a password | Owner decision; no verified delivery provider exists |
| D-033 | Identity-first schema: `users` without a role column, `user_identities` (phone, email, username) with platform-wide uniqueness | Roles and memberships come from server records in Phase 1D; one person may hold several roles |
| D-034 | Normalised plain identifiers with binary collation, strict masking, log and limiter-key redaction; no blind-index encryption | Reliable uniqueness, admin lookup and key rotation; encryption would add risk without real protection for low-entropy phone numbers |
| D-035 | Account statuses `pending`, `active`, `suspended`, `inactive`; no permanent `locked` status | Lockout is temporary and cache-based so an attacker cannot lock accounts permanently |
| D-036 | Identity verification (`verified_at`) is independent of account approval | Institute approval does not prove phone or email ownership |
| D-037 | Password policy: 8+ characters, ≤ 72 UTF-8 bytes, no composition rules, local common-password list | Passphrases welcome; bcrypt truncates beyond 72 bytes; no external breach API in V1 |
| D-038 | Database sessions, file cache, sync queue; cache, queue and password-reset tables removed before the first migration | Sessions must be revocable; the other tables had no use |
| D-039 | Sanctum tokens keep a bigint id with `ulidMorphs` for the owner; 90-day expiry, 10 per user, `vth_` prefix | Package compatibility, bounded token sprawl and secret scanning |
| D-040 | Password change revokes all other sessions and tokens, keeping the current one | Most password changes follow a suspected compromise |
| D-041 | Student login usernames are platform-wide, contain a letter and are separate from institute roll numbers | Numeric roll numbers are academic data and must not create login ambiguity |
| D-042 | Guarded `vth:testing:auth-accounts` command for browser-test accounts instead of a seeder | Deterministic full-stack tests that can never touch `vth_platform` |
| D-043 | OTP-era login components, fixture route and login parity tests retired | Dead OTP code must not ship; the static design stays the visual reference |
| D-044 | Expected API outcomes (`ApiException`) are not logged, and prepared responses (`HttpResponseException`, e.g. throttles) pass through the error renderer | Wrong passwords are not errors; throttled sign-ins must answer 429, not 500 |
| D-045 | Routine phases run a four-state homepage visual smoke check; the full parity matrix is for major public UI changes and release candidates | Speed without losing regression coverage of the unchanged homepage |

## Open items recorded at the end of Phase 1A

| Item | Phase to resolve |
| --- | --- |
| Laravel 13 registers signed `storage/{path}` GET and PUT routes for the local disk (`serve` option). Review or disable before institute document uploads (O-9) | 1D |
| JSON responses escape every non-ASCII character as a six-character `\uXXXX` sequence, roughly doubling Bangla payload size; consider unescaped UTF-8 output for low-bandwidth users | Resolved in 1C (D-044, localization.md) |
| Bangla backend wording (API messages, validation, auth, passwords) drafted in 1A needs owner review | 1B review |
| Validation placeholders such as `:max` render Latin digits | Resolved in 1C (Bengali digits in Bangla messages) |
| `@vue/test-utils` 2.4.6 → `js-beautify` → deprecated `glob@10.5.0` (dev-only, 0 advisories); not auto-upgraded | Next dependency review |
| PHP 8.3 is in security-only support; plan PHP 8.4 before production | Before production |
| Browser verification in 1A ran `php artisan serve` as a background process and served the production build, because the desktop preview runner used the design reference project's launch configuration | 1B tooling |
