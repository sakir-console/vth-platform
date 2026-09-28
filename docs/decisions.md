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

## Phase 1D-A — Global Admin, institute registration and approval

| ID | Decision | Reason |
| --- | --- | --- |
| D-046 | `pending_verification` is not stored; in V1 it is the synchronous submission check (fields, contact and EIIN format, documents). Supersedes the "contact verified" wording of O-7 | No ownership verification exists in V1 (D-032); a stored state nothing leaves would mislead |
| D-047 | EIIN optional; digits-only string with leading zeros, no fixed length, format check only, never official verification; DPE School Code deferred | Many primary schools have no EIIN; no authoritative published format was confirmed (owner decision) |
| D-048 | Registered institutes have unique EIINs (including soft-deleted); one open application per applicant and EIIN via generated `open_eiin`; different applicants may apply for one EIIN | Database-enforced uniqueness without letting one applicant block a real school |
| D-049 | Institute contact phone and email are separate from sign-in identifiers; landlines accepted | Owner decision; the login mobile validator would exclude institute landlines |
| D-050 | Custom access catalog (`roles`, `permissions`, `role_permissions`, `platform_role_assignments`, `institute_membership_roles`) inserted by a data migration and mirrored by enums; no `Gate::before` | Explicit, scoped permissions; compatible with future feature limits and delegation |
| D-051 | Institute context is part of the API path and re-authorised from the user's own membership on every request; no server-stored context | Identical for sessions and tokens; switching context cannot grant access |
| D-052 | Platform APIs accept sessions and bearer tokens; tokens request extra abilities; platform abilities only for accounts with a platform role at issue; abilities never grow | Flutter compatibility with least privilege (owner decision) |
| D-053 | `institutes.source_application_id` (unique) references the application; applications do not reference institutes | One-way foreign key, no circular dependency, one institute per application |
| D-054 | Documented lock order and `ConcurrentTransaction` (3 attempts, then 409 `resource.conflict`) | Deadlock-safe concurrent writes with bounded retries |
| D-055 | Three-step document upload (reserve under lock, write, finalise under lock); reservations count toward limits; submission, withdrawal and deletion wait for uploads; scheduled cleanup | Database and filesystem writes cannot share a transaction |
| D-056 | Local-disk serving disabled; private `institute_documents` disk without URL; authorised streamed downloads with hardening headers; no signed links | Laravel's signed `storage/{path}` routes needed no authentication (resolves the Phase 1A open item) |
| D-057 | `audit_logs` append-only without foreign keys; allow-listed properties | Records outlive subjects; no credentials, contents, notes or contact details |
| D-058 | Global Admin bootstrap: console only, interactive terminal, first admin only, never elevates, reissue only for unused temporary passwords, production confirmation | Safe repeated execution without exposing or resetting credentials |
| D-059 | `membership_status_histories` not created; membership changes are audited | No suspension flow exists yet |
| D-060 | "Register your institute" link on `/staff/login` using existing note styles | Owner decision |
| D-061 | Scheduled token pruning, login-history pruning and document cleanup; OS scheduler configured by the operator | Maintenance without changing machine settings |
| D-062 | `GET /api/v1/me` always answers 200 | JsonResource answers 201 when the user row was created earlier in the same request lifecycle |

## Phase 1D-B — Instructor accounts, approval and panel

| ID | Decision | Reason |
| --- | --- | --- |
| D-063 | Instructor applications are institute-owned records (`instructor_applications` + status history), separate from the user-owned account; one open application per person and institute (generated `open_institute_id` + unique index), at most 3 open; no drafts and no documents | Account data stays with the person; database-enforced uniqueness; owner decision (designation and optional message only) |
| D-064 | Approval creates an active membership or adds the Instructor role to the applicant's existing active membership; a suspended or revoked membership is refused, never reactivated; the application references the membership (one way) | No reinstatement flow in 1D-B; no circular foreign key |
| D-065 | Instructor baseline is only `institute.instructor_workspace.view` (deny by default, O-8). Institute Admins gain view, request information, decide, `instructor_accounts.create` and a separate `instructor_credentials.reissue` | Least privilege; account creation is not reset authority (owner correction) |
| D-066 | `AssignInstituteRole` is the only writer of `institute_membership_roles` and refuses platform-scoped roles; the bootstrap command selects the Global Admin role by scope | Role scope enforced where roles are granted (owner correction) |
| D-067 | Institute writers re-check the actor's own membership and permission under a shared lock inside the transaction (`InstituteAuthority`) and re-check that the institute is active and set up; token abilities are only a ceiling | A revocation or suspension between request start and commit cannot be bypassed |
| D-068 | Public institute directory: active, setup-complete institutes only; search by name or exact normalised EIIN (leading zeros kept, no fixed length); results never include the EIIN, contact details or people; 60 requests/minute per IP | Owner decision and master specification; minimal public data |
| D-069 | Admin-created instructor accounts get a 16-character server-generated temporary password (unambiguous alphabet), 72-hour expiry and a forced change; it is returned once in a `no-store` response and shown once in a dialog; the record has origin `institute_admin`, status `approved` and no applicant declaration | Owner decisions; truthful records (owner correction) |
| D-070 | Creating or reissuing credentials requires the admin's current password in the same request (`ConfirmCurrentPassword`, 5 wrong attempts per 15 minutes) | Always-recent confirmation that works for sessions and tokens; Laravel's `password.confirm` is session-only |
| D-071 | Reissue only for an active account that never changed its password, whose single membership (this institute, admin-created, Instructor role only) and single instructor record came from this institute's admin workflow, with no institute application and no platform assignment (revoked included); evaluated on locked rows; revokes sessions and tokens | Never overwrite a chosen password or an account with ambiguous ownership (owner correction) |
| D-072 | Applicant contact details: full only in the reviewer detail, masked in reviewer lists, disclosed in the declaration | Owner decision |
| D-073 | `/me` institute contexts carry `roles`; the SPA offers one workspace link per institute and role; route meta `permission` gates navigation from `/me` permissions | Multiple institutes and roles; the API still authorises every request |
| D-074 | "Apply as an instructor" link on `/staff/login` using existing note styles | Owner decision |
| D-075 | Access, ownership and status fields in instructor request bodies are refused with 422 (`prohibited`), not silently ignored | Clients cannot mistake an ignored role or institute for a granted one |
| D-076 | `Tests\Support\CommittedTestData` (guarded like `RefreshDatabase`) empties data tables around lock-contention tests that use a second connection | Real concurrency tests against `vth_platform_test` only |

## Phase 1D-C — Student and guardian onboarding

| ID | Decision | Reason |
| --- | --- | --- |
| D-077 | V1 students are enrolled by a guardian or created by their institute; direct child self-registration and independent learners are deferred | Owner decision |
| D-078 | Guardian is an `account`-scope role in `account_role_assignments`, not an institute membership; the role grants no child — every child request needs the guardian's own verified link and a usable student membership; pending guardians reach their panel with no children; other roles are kept | Owner decision and correction A |
| D-079 | Only the child's display name and the relationship are collected; class, roll and assignments stay in Phase 2 | Owner decision |
| D-080 | Student usernames are generated by the server (`s` + 7 characters, unambiguous alphabet) under the existing unique identity index, with 5 attempts before 409 | Owner decision |
| D-081 | Approval creates the student without a password; the verified applying guardian sets the first password once, confirming their own password; the null and never-changed checks run on the locked child row; the endpoint never replaces a password | Owner decision |
| D-082 | `guardian_student_links` keeps every request, invitation and decision (no deletes) with origin, status, relationship, `is_primary`, `linked_by`, `verified_by`, `verified_at` (link verification, separate from identity verification); stored generated columns with unique indexes enforce one live link per guardian and child, one unresolved request per guardian, institute and username, and one verified primary per child; CHECK constraints | Owner correction B |
| D-083 | The first verified guardian is primary; revoking a primary promotes the earliest remaining verified guardian; Institute Admins can make another verified guardian primary; the child's user row is locked for every link change | Owner correction B; database-enforced single primary |
| D-084 | At most 4 verified guardians per child, 5 open student applications and 5 open link requests per guardian | Owner decision (link-request limit follows the application limit) |
| D-085 | Same names are never refused; reviewers see same-name applications and students as warnings; a client `submission_key` makes repeated submissions idempotent; link requests answer identically whether or not the username exists and are resolved only by the Institute Admin | Owner correction C; no student enumeration |
| D-086 | An existing account added as guardian gets an invitation it must accept; before acceptance it shows only the institute and relationship; acceptance re-checks the institute, the child's membership, both accounts and the guardian limit; declined and rejected links are kept | Owner correction D |
| D-087 | Institute-managed student and guardian creation runs in one transaction; guardian identifiers create a new account only when none exists, invite when all belong to one account, and otherwise are refused without creating anything | Owner correction E; never overwrite or attach silently |
| D-088 | Student temporary-password reissue is a separate permission with strict single-membership, Student-only, unused-account conditions and the admin's current password; multi-role accounts and passwordless children never qualify | Owner correction E |
| D-089 | A guardian may revoke their own link; the panel warns the last verified guardian; the child's account and membership are never revoked by it | Owner decision |
| D-090 | "Register as a guardian" link under the Guardian option on `/login` using existing note styles | Owner decision |
| D-091 | Recovery of a forgotten chosen password is deferred to a separate slice; learner and staff recovery guidance was rewritten to state what exists | Owner decision |
| D-092 | The `/guardian` page needs only a signed-in account (an invited account may not hold the Guardian role yet); navigation offers it for the Guardian role or pending guardian items | Invitations must be reachable before acceptance |

## Phase 1D-D — Institute feature control and Instructor delegation

| ID | Decision | Reason |
| --- | --- | --- |
| D-093 | Effective institute permissions: per role, its defaults plus explicit grants within that role's delegation ceiling, intersected with the role's allowed ceiling; the union over roles is intersected with (core keys ∪ permissions of enabled features); active account, membership and institute, token abilities and resource policies still apply. "Core" only exempts a permission from feature gating and never grants it; a permission mapped to no feature and not core is dropped (fail closed). Role defaults (`roles.permissions`) and ceilings (`RoleKey::ceiling`) stay distinct | Owner correction 1 |
| D-094 | Instructors may be delegated only `institute.profile.view`, `institute.instructor_applications.view` and `institute.instructor_applications.request_information`; no student or guardian data, credentials, account creation, decisions, roster or delegation management. Self-review protection covers requesting information | Owner decision (option A) |
| D-095 | Features: `instructor_onboarding`, `student_onboarding`, `guardian_links`, each enabled by default for existing and new institutes. `FeatureKey::defaultEnabled` is an exhaustive match with no default arm, so a new feature needs an explicit default decision; a missing state row means the default with version 0 | Owner correction 3 |
| D-096 | Disabling a feature pauses the related staff operations (403 `institute.feature_disabled` with `feature`) and new applications, resubmissions, link requests and invitation acceptance (422, same code), checked inside the applicant Actions. Account access, own application status and withdrawal, declining and revoking own guardian links, existing student panels and verified guardian access continue; pending applications stay pending | Owner correction 3 |
| D-097 | Saved grants are kept while a feature is off and work again when it is re-enabled (the confirmation dialog says so). No per-member denies in this phase. Revoking an Instructor grant never removes access another role authorises | Owner correction 4 |
| D-098 | Delegation saves send `revision` (SHA-256 of the target's grant rows `[id, revoked_at]` ordered by id; empty set `4f53cda1…`) and `changes` (only the keys to change). The revision is compared after locking the target and actor memberships FOR UPDATE, so concurrent saves from an empty set cannot both apply; unlisted keys, including grants of a disabled feature, are never touched. Feature updates pin `version` under the institute row lock and a unique index settles concurrent first updates (409) | Owner correction 5 |
| D-099 | Lock order: users → institute_applications → documents → institutes → institute_feature_states → instructor_applications → student_applications → institute_memberships (ascending id) → membership_permission_grants → guardian_student_links → account_role_assignments; `InstituteAuthority::recheck` locks institute, feature states, own membership and own grants in that order | Owner correction 5 |
| D-100 | A reviewer without `…decide` receives a restricted instructor-application resource (masked identities, no account status, existing membership, internal notes or history actors; `restricted: true`) and may not send an internal note | Owner correction 2 |
| D-101 | `/me` institute contexts add `disabled_features` and `paused_permissions` (explanation only; `permissions` are already effective); Vue navigation and the instructor workspace follow the effective permissions | Paused operations are explained in the UI |

## Phase 2 — Academic structure and assignments

| ID | Decision | Reason |
| --- | --- | --- |
| D-102 | A student holds at most one **current** enrolment across VTH, enforced by a stored generated column and a unique index rather than by application code. A **planned** enrolment in a draft session does not consume that slot, so the next session can be prepared while the present one runs | Owner decision 1, correction A |
| D-103 | Roll numbers are optional. A supplied value is normalized (Bengali digits to ASCII, uppercased, trimmed), stored as a string so leading zeros survive, and must match `^[0-9A-Z][0-9A-Z-]{0,15}$`. It is unique among the live (planned and active) enrolments of a section, so a planned enrolment reserves its roll from the moment it is created | Owner decision 2, correction A |
| D-104 | `academics` is a feature key, enabled by default for existing and new institutes; it gates the seven institute academic permissions. Student and Guardian reads of their own records do not go through it, so a paused feature never hides a child's class from a parent | Owner decision 3 |
| D-105 | Cross-institute transfer is deferred. Ending an enrolment as `transferred_out` records the fact only: no user, membership or guardian link is moved, recreated or granted elsewhere, and no enrolment in another institute is ended | Owner decision 4 |
| D-106 | Instructor rosters carry student display name, roll number and enrolment status only. Teacher names on the Student and Guardian cards are deferred | Owner decision 5 |
| D-107 | Classes, sections, subjects, enrolments and assignments may be prepared inside a draft session. Prepared records are `planned` and grant nothing until activation: an instructor assigned in a draft session sees no roster and no student | Owner decision 6, correction A |
| D-108 | Class-teacher roles are deferred. Teaching is expressed as subject assignments: one instructor per subject of a section | Owner decision 7 |
| D-109 | `institute_memberships` gains a composite unique key `(id, institute_id, user_id)` so academic rows can carry a foreign key proving that a membership belongs to the recorded institute and user | Owner decision 8 |
| D-110 | Sessions default to 1 January – 31 December, accept any valid pair with `starts_on < ends_on`, and take a free-text name unique within the institute. One session is active per institute at a time, enforced by a generated `active_institute_id` unique index | Owner decision 9 |
| D-111 | Activation is atomic. Every planned enrolment and assignment is revalidated under locks and either all activate or none do. Conflicts answer 422 `academic_session.activation_conflicts` with at most 50 entries ({`type`, `id`, `code`}) plus the total count, so the list stays actionable; the session is not changed. A student enrolled elsewhere is reported, never resolved by ending another institute's enrolment, and the other institute is never named | Owner correction A |
| D-112 | Enrolment lifecycle: `planned` → `active` (activation) or `cancelled`; `active` → `moved`, `withdrawn`, `transferred_out` or `completed`. Closing a session completes its active enrolments, cancels its planned ones and ends its live assignments. Closed sessions, and ended or cancelled records, are immutable | Owner corrections A and D |
| D-113 | Ten new tables (not nine): `academic_levels`, `subjects`, `academic_level_subjects`, `academic_sessions`, `session_classes`, `class_sections`, `class_subjects`, `student_enrollments`, `student_enrollment_events`, `instructor_assignments` | Owner correction B |
| D-114 | Integrity is enforced by composite foreign keys, not by application checks: a membership must belong to the recorded student or instructor user, a section to its recorded class and session, and an assignment's section and class-subject to the same session class. Redundant scope columns exist only where a composite key consumes them, and every composite foreign key has an explicit parent index | Owner correction B |
| D-115 | The `institute_feature_states` feature CHECK is widened by a new migration, never by editing an applied one. The broader CHECK (including `academics`) is added before the narrower one is dropped, so the column is never unconstrained | Owner correction C |
| D-116 | Roll changes and moves preserve the previous value: `student_enrollment_events` is append-only and records `from_roll_number`/`to_roll_number` and `from_status`/`to_status` with actor and time. Returned histories are bounded (10 entries on a detail, with a total) and the full history is a paginated endpoint | Owner correction D |
| D-117 | Read and detail endpoints exist for every page (session, class, section, enrolment, roster, assignments) and classes, sections and subjects can be archived. Archiving is refused while any live enrolment or assignment uses the record | Owner correction D |
| D-118 | Every Instructor roster request rechecks the active user, membership, institute, feature, session and assignment, so access ends the moment an assignment ends. Students not assigned to the instructor are not reachable through any list or detail endpoint | Owner correction E |
| D-119 | Lock order extended to: users → institute_applications → documents → institutes → institute_feature_states → instructor_applications → student_applications → academic_sessions → session_classes → class_sections → class_subjects → institute_memberships (ascending id) → membership_permission_grants → student_enrollments → instructor_assignments → guardian_student_links → account_role_assignments. Session activation and closure serialize against enrolment and assignment writes through the session row | Owner correction E |
| D-120 | The academic catalog (NCTB levels and subjects) is platform data, not institute data. Phase 2 inserts Class 3 with Bangla, English and Mathematics as compulsory subjects; institutes choose from it and cannot invent levels | Curriculum alignment stays central |

## Phase 3 — Curriculum and content

Provisional owner decisions of the Phase 3 specification; the owner confirms
them at the end of the phase. Open questions are listed under the open items
below.

| ID | Decision | Reason |
| --- | --- | --- |
| D-121 | The owner's instruction of 2026-09-26 to continue with Phase 3 waives the Phase 2 acceptance precondition. Phase 3 stops for owner approval at its end, and its migrations run on `vth_platform` only at a separate checkpoint | Owner instruction |
| D-122 | Curriculum and content are platform data, written only by platform content staff. Institutes and instructors read published material only; students and guardians get it in Phase 4. Content written by institutes is deferred | Curriculum alignment stays central |
| D-123 | Two new platform roles, `content_author` and `content_reviewer`; one account may hold both. Global Admin gains `platform.content_staff.view` and `.manage` and read-only `platform.curriculum.view` and `platform.content.view`, and no authoring or review permission | Separation of duties |
| D-124 | Staff accounts are created, never elevated: a new account with the admin's current password, a required email and a 16-character temporary password (72 hours, forced change, returned once with `no-store`). Role changes apply only to content-staff accounts (hold or held a content role, never `global_admin`); a grant also needs an active account with no institute-side record in any status; removing the last active content role ends sessions and tokens. Every other target answers the identical 422 `platform_role.target_ineligible`; no self-assignment; a used email is refused on `email` | Staff accounts never mix with institute accounts |
| D-125 | Every Phase 3 platform writer calls `PlatformAuthority::recheck` inside its transaction: the actor's `users` row and active platform role assignments are read with shared locks and the permission is re-evaluated. Retrofitting Phase 1 platform writers is a separate open item | Revocation takes effect inside in-flight writes |
| D-126 | No new token abilities: `/admin/*` uses `platform:read` / `platform:write`; the library uses `institute:read` | Abilities stay a ceiling |
| D-127 | A curriculum is a catalog offering (composite key to `academic_level_subjects`) with versions carrying the textbook edition, section term (`chapter`, `unit`, `lesson`) and title. One open and one current version per curriculum (generated uniques); published versions are immutable; a new draft copies the current version and keeps `lineage_id` for chapters, topics and exercises | Stable identity across editions |
| D-128 | `learning_concepts` is a per-subject registry of immutable keys only. Names, role (`taught` or `foundation`) and `level_number` (1–12) belong to the version and are reviewed; the prerequisite graph is version-scoped, acyclic and immutable once published. Phase 4 mastery keys on `learning_concepts.id` | Mastery survives new editions |
| D-129 | Topics and concepts link many-to-many per version with relation `introduces` or `practises`. At most one topic introduces a concept (DB unique); every taught concept has one introducing topic and every topic links at least one concept (checked at submit) | A concept has one home |
| D-130 | Textbook exercises ("Page 28 · Problem 3") are structured, version-scoped rows (page number and normalised label, with a lineage). A lesson may anchor to one exercise of its topic | Search by page and problem |
| D-131 | The outline and the lesson are each saved as one document with PUT, pinned to `version`, applied as a diff keyed by stable row ids (no id churn). `lineage_id` is always issued by the server. Ordering and number uniqueness inside a draft are enforced by the document validator under the version lock; lineage uniques by the database | Simple clients, stable ids |
| D-132 | Four-eyes: only the author edits, submits or discards a version as owner; nobody requests changes on or publishes a version they wrote (Actions and DB CHECKs on versions and events). Withdrawal and discard need no second person | Review integrity |
| D-133 | Submit stores the canonical document SHA-256 and freezes the version; publish recomputes it and refuses a changed document with 409 `…document_changed`. The hash is the published document's content hash (Phase 4 cache key) | What was reviewed is what is published |
| D-134 | Contents are `lesson` or `refresher`, anchored to a `topic` or `concept`s. The five variants (`primary`, `simpler_words`, `drawing`, `real_life`, `small_steps`) live in one version and are reviewed together; "explain it again" follows that order. Refreshers are primary-only, ≤ 12 blocks, 1–5 minutes; `estimated_minutes` is optional (1–30) for lessons | Product model |
| D-135 | Seven structured block types (heading, paragraph, steps, example, image, audio, callout) with per-type schemas; unknown keys refused; plain text only, no HTML, markdown or `v-html`; per-variant submission rules | Safety and portability |
| D-136 | Content pins the current published curriculum version, resolved by the server. Every draft save re-pins (topic and exercise by lineage, concepts by id; a lost topic lineage → 422 `content_version.anchor_unavailable`). Submit and publish require the pin to be current. Published lessons on an older edition stay placed under the current topic of the same lineage, or the same concept, until it is gone | Lessons follow curriculum revisions |
| D-137 | Per-aggregate `(parent_id, locale)` translation tables. Bangla is required and the fallback; English is all-or-nothing per version, including English narration for every audio block; delivery uses the request locale only when the version is complete in it. The rendered lesson carries `lang` on its author text | Bangla first |
| D-138 | A shared private media library. Images: PNG or JPEG, ≤ 5 MB, ≤ 4096 px a side, ≤ 16,777,216 px, re-encoded by GD to WebP (lossless for PNG, quality 82 for JPEG), longest side ≤ 1600 px, metadata dropped, originals not kept. Audio: MP3 only, ≤ 4 MB, only valid MPEG frames kept. No SVG, GIF, WebP input or video. Alt text or `decorative` for every image, a transcript for every audio. Streams authorised on every request; no public or signed URL; no removal lifecycle in Phase 3 | Privacy and low bandwidth |
| D-139 | Feature `content_library`, enabled by default: `institute.content_library.view` (Institute Admin; draft and active sessions) and `institute.assigned_content.view` (Instructor; own active assignments, re-resolved per request). Neither is core or delegable; the library also requires `academics` | Institutes control access |
| D-140 | One read-only coverage endpoint gives staff a topic × variant view, shown on the curriculum page | Authoring overview |
| D-141 | Lock order extended with the content chain after `users` and `platform_role_assignments` (`architecture.md`). Rows another transaction may have committed while a writer waited are read with locking reads | Deadlock-free and current |
| D-142 | `Curriculum` never imports `Content` (architecture test); the only extension point is the tagged `Curriculum\Contracts\ReportsCurriculumUsage` | Module boundary |
| D-143 | Platform SPA routes carry `platformPermission` (any-of); `/admin` redirects to the first permitted page; the admin navigation is filtered; curriculum and content pages use the metaKey `contentPanel` | Staff land where they can work |
| D-144 | `i18n/index.ts` registers every `locales/<locale>/*.json` and `router/index.ts` every `router/areas/*.ts` by glob | New areas touch no shared file |
| D-145 | Audit records identifiers only (allow-list additions for Phase 3). Review messages and reasons live in the event tables, visible to content staff, never in the audit log | Minimal audit data |
| D-146 | No soft deletes: status carries the lifecycle; only rows inside an editable draft are hard-deleted, during a save. Discarded versions, all events and stored media are kept. All limits live in `config/vth.php` | Traceability |
| D-147 | Recorded for Phases 4 and 5: learner presenters never expose answers, feedback or scoring before a server-side check; learner delivery reuses the Phase 3 delivery presenter; mastery keys on `learning_concepts.id` and remediation walks the prerequisites of the student's class subject's current version | Forward compatibility |
| D-148 | Test data is always synthetic ("পরীক্ষামূলক অধ্যায় ৪ / Test chapter 4"); the Playwright flow is idempotent over the shared curriculum state of `vth_platform_test` and needs no reset | Rights and repeatability |

## Open items recorded at the end of Phase 1A

| Item | Phase to resolve |
| --- | --- |
| Laravel 13 registers signed `storage/{path}` GET and PUT routes for the local disk (`serve` option). Review or disable before institute document uploads (O-9) | Resolved in 1D-A (D-056) |
| Run the Phase 1D-A migrations on `vth_platform` | Done 2026-09-16 (owner checkpoint) |
| Run the Global Admin bootstrap on the real database | Done by the owner |
| Run the Phase 1D-B migrations on `vth_platform` | Done after owner approval and backup (batch 3, verified) |
| Run the Phase 1D-C migrations on `vth_platform` | Done after owner approval and backup (batch 4, verified) |
| Run the Phase 2 migrations on `vth_platform` | Done after owner approval and a fresh backup (batch 6, 13 migrations, verified read-only) |
| Run the 24 Phase 3 migrations on `vth_platform` | Pending the owner's migration checkpoint (`database-safety.md`) |
| Phase 3 owner questions: two content people needed before anything is published; Global Admin read-only studio access; mastery before Phase 5 questions; rights to NCTB textbook text and figures; English narration required for complete English; mid-year edition change; `content_library` default on; images re-encoded without originals; no audio duration check; temporary-password reissue for content staff; Phase 1 approval flows accepting accounts with platform roles; reviewers discarding other authors' versions; no emergency takedown for curriculum versions | Owner review at the end of Phase 3 |
| Retrofit `PlatformAuthority` into the Phase 1 platform writers | Separate hardening item (D-125) |
| Media removal lifecycle, de-duplication, malware scanning of media (`scan_status = not_scanned`) | Before production (scanning); later (the rest) |
| Unresolved intermittent `/account` horizontal overflow at 375px (1 run in 5, present before Phase 2) | Investigate before treating narrow widths as clean |
| Bulk import of students and rolls | Design only in Phase 2 (deferred) |
| Cross-institute transfer workflow, class-teacher roles, teacher names on Student and Guardian cards | Deferred (D-105, D-106, D-108) |
| Account recovery for forgotten chosen passwords | Separate slice (owner decision) |
| Sole Institute Admin who also teaches cannot be approved (self-approval forbidden) | Deferred (owner decision) |
| Membership suspension and reinstatement, removing the Instructor role, feature delegation | Deferred (later phase) |
| Malware scanning of uploaded documents | Before production |
| Retention period for submitted documents, audit records and IP addresses | Before production |
| Verify the division and district list against BBS geocodes | Before production |
| Owner review of Bangla wording for registration, review and panel text | Next review |
| JSON responses escape every non-ASCII character as a six-character `\uXXXX` sequence, roughly doubling Bangla payload size; consider unescaped UTF-8 output for low-bandwidth users | Resolved in 1C (D-044, localization.md) |
| Bangla backend wording (API messages, validation, auth, passwords) drafted in 1A needs owner review | 1B review |
| Validation placeholders such as `:max` render Latin digits | Resolved in 1C (Bengali digits in Bangla messages) |
| `@vue/test-utils` 2.4.6 → `js-beautify` → deprecated `glob@10.5.0` (dev-only, 0 advisories); not auto-upgraded | Next dependency review |
| PHP 8.3 is in security-only support; plan PHP 8.4 before production | Before production |
| Browser verification in 1A ran `php artisan serve` as a background process and served the production build, because the desktop preview runner used the design reference project's launch configuration | 1B tooling |
