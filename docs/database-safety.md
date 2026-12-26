# Database Safety

Laravel migrations are the only source of truth for the MySQL schema. Tables
are never created or altered manually (for example in phpMyAdmin or HeidiSQL).

## Databases

| Purpose | Database | Notes |
| --- | --- | --- |
| Local development / production | `vth_platform` | Never wiped, reset or rolled back by tooling |
| Automated tests | `vth_platform_test` | The only database destructive test operations may touch |
| Application user | `vth_app` | Privileges limited to the two databases above |

The project owner creates the databases and the user and enters credentials
into `.env` (and optionally `.env.testing`). Both files are git-ignored and
their values are never printed or committed.

There is **no SQLite fallback**: every `DB_CONNECTION` default in `config/`
is `mysql`, and a test verifies it.

## Current state (HEAD `7efe513`, 2026-10-06)

| Migrations | Count | `vth_platform` | `vth_platform_test` |
| --- | --- | --- | --- |
| Phases 1C, 1D-A, 1D-B, 1D-C, 1D-D and 2 | 40 | run (batches 1–6, each after owner approval and a backup, verified read-only) | run |
| Phase 3 (`2026_09_27_*`) | 24 | **run** — checkpoint 1, batch 7 (2026-10-06, after owner approval and a backup, verified read-only) | run |
| Phase 4 (`2026_09_29_*`) | 27 | **run** — checkpoint 2, batch 8 (2026-10-06, after owner approval and a fresh backup, verified read-only) | run |
| Phase 5 (`2026_10_01_*`) | 18 | **run** — checkpoint 3, batch 9 (2026-10-06, after owner approval and a fresh backup, verified read-only) | run |
| Interactive slides (`2026_11_03_100001_add_scene_to_content_slides`, O-16) | 1 | **already applied, found 2026-11-10** (batch 10; the two tables were rebuilt on 2026-11-03 at 23:20:52; the owner approved it on 2026-11-10, after the fact; nobody has been identified as having run it, see below) | run |

Total 110 files in `database/migrations`; the first 109 are the ones the text
below describes. The checkpoints below run strictly
in that order, each with a fresh owner backup. The O-12 erasure command must
not run against `vth_platform` before checkpoint 3 and the owner's approval
of its dry run ("Learner-data retention" below).

**Interactive slides migration (O-16, applied on `vth_platform`; see "Found applied" at the end of this paragraph).** One
fix-forward file, `2026_11_03_100001_add_scene_to_content_slides.php`, two
`ALTER` statements and nothing else. `content_slides`: adds the CHECKs
`content_slides_type_v2_check` (`type` in image, lottie, scene) and
`content_slides_scene_check` (a scene has no hold time, loop or still frame)
and drops `content_slides_type_check`. `content_slide_translations`: adds the
nullable JSON column `scene` (after `audio_media_kind`) and the CHECKs
`..._visual_v2_check`, `..._scene_check` (`scene` is present exactly on scene
rows), `..._scene_plain_check` (no caption, transcript or narration on a
scene row) and `..._scene_alt_check` (alt present, at most 250 characters),
and drops `..._visual_check`. **Not destructive:** no row is changed or
removed, no existing value breaks a new CHECK (every existing row is an image
or Lottie slide, `scene` is NULL), the old CHECKs are only widened. It takes
a short metadata lock on the two tables: run it while nobody is authoring. The
migration sets `lock_wait_timeout` to 10 seconds for its own connection, so a
forgotten open transaction on these tables makes it give up (nothing has been
changed then, and it is safe to run again) instead of waiting for MySQL's
default of a year while every lesson read queues behind it. Before running it,
check read-only that nothing is open on the two tables
(`select * from information_schema.innodb_trx`), and show the exact SQL it
would run, without running it, with
`php artisan migrate --pretend --path=database/migrations/2026_11_03_100001_add_scene_to_content_slides.php`.
It was exercised only on `vth_platform_test`, including a run over existing
image and Lottie slide rows (182 ms, rows intact). Command, after the owner's
approval and a fresh hash-verified backup:
`php artisan migrate --path=database/migrations/2026_11_03_100001_add_scene_to_content_slides.php --force`.
`down()` restores the old CHECKs and drops the column and fails while a scene
row exists; like every migration it is never run against `vth_platform`.
**Until the migration has run on `vth_platform`, this code cannot read or save
ANY lesson there, not only scene decks.** `SlideSnapshot::load` selects
`content_slide_translations.scene` in the one query that loads every lesson's
slides (Studio, preview, library and the learner run), and `SlideWriter`
writes the `scene` column for every slide row of every document save,
whatever the slide's type; on the missing column MySQL refuses both
statements. So this code must not be deployed, started or served against
`vth_platform` before the migration has run (the HEAD code on `vth_platform`
today does not know the column and is unaffected). Run the migration first,
verify read-only, and only then serve the new code.

**Found applied (2026-11-10).** When the owner approved this migration on
2026-11-10 and the read-only pre-checks were run (SELECTs only; nothing was
written), `vth_platform` already had it: `migrations` lists it in batch 10
(110 rows, `migrate:status`: Ran), `content_slide_translations.scene` exists,
and the CREATE_TIME of `content_slides` and `content_slide_translations` is
2026-11-03 23:20:52 (local time), the same second for both, which is when
MySQL rebuilt them. Verified read-only through `information_schema`: the
columns, indexes and the 7 and 10 CHECKs of the two tables are **identical to
`vth_platform_test`**, which was migrated from the current file. Both tables
hold 0 rows, so no data was at risk, and the other 24 non-empty tables were
not touched by it. **Who or what ran it is not known**: no command of this
conversation or of any of its agents (whose transcripts were searched for
`migrate`) did it, and it happened about a minute after the session reached
its usage limit. The earlier statements in these documents that it was pending
were therefore wrong, and the protocol (owner approval and a fresh hash-verified
backup before the run) was not followed for it; the owner approved it after
the fact. The application account cannot read
`information_schema.innodb_trx` (no PROCESS privilege), so that pre-check
could not be done. The hazard in the paragraph above is gone: this code can be
served against `vth_platform`. A read-only baseline of every table's row
count and of `migrations`, `content_slides` and `content_slide_translations`
(SHA-256) was taken afterwards and is kept with the session's scratch files.

**All 109 migrations have run on both databases, and after checkpoint 3 the
two schemas are identical** (compared read-only through
`information_schema`: 89 tables, 1022 columns with type, nullability,
default, generation expression and collation, 1017 index columns, 262 CHECKs
and 463 foreign-key columns with their rules). Every migration file is now
fix-forward only. (Between checkpoints 1 and 3 the HEAD code was ahead of
the `vth_platform` schema, because curriculum and content saving read Phase 4
and 5 tables; the three checkpoints ran back to back on 2026-10-06 and
nobody authored in between.)

## State of `vth_platform` (Phase 1C migrations)

- The first approved migration ran on `vth_platform` (batch 1) after the
  preflight below: `users`, `sessions`, `personal_access_tokens`,
  `user_identities`, `login_histories` (plus `migrations`). The generated SQL
  was 5 `CREATE TABLE` statements and 12 additive `ALTER TABLE` statements
  (indexes, unique keys and foreign keys on those new tables only).
- `vth_platform` is now **fix-forward only**: schema changes are new
  migrations; the unexecuted skeleton files were redesigned before this first
  run and must not be edited again.
- Drivers: `SESSION_DRIVER=database` (sessions can be revoked),
  `CACHE_STORE=file`, `QUEUE_CONNECTION=sync`, `QUEUE_FAILED_DRIVER=null`. No
  cache, queue, job or password-reset tables exist.
- `vth_app` has `USAGE` globally and privileges only on `vth_platform` and
  `vth_platform_test`.

## Phase 1D-A migrations

Twelve new, additive migrations (11 tables + 1 catalog-data migration). They
alter no existing table and backfill nothing. They run on
`vth_platform_test` through the test suites. **On 2026-09-16, after the
owner approved the migration list, tables, SQL preview, risks and command and
took a backup, `php artisan migrate` ran them on `vth_platform` as batch 2
without errors**; the read-only verification is recorded in `HANDOFF.md`.

| Order | Migration | Creates |
| --- | --- | --- |
| 1 | `2026_09_16_100001_create_audit_logs_table` | `audit_logs` (no foreign keys) |
| 2 | `2026_09_16_100002_create_roles_table` | `roles` |
| 3 | `2026_09_16_100003_create_permissions_table` | `permissions` |
| 4 | `2026_09_16_100004_create_role_permissions_table` | `role_permissions` |
| 5 | `2026_09_16_100005_create_platform_role_assignments_table` | `platform_role_assignments` (stored generated `active_role_id`) |
| 6 | `2026_09_16_100006_insert_v1_access_catalog` | rows: 2 roles, 9 permissions, 9 links (idempotent) |
| 7 | `2026_09_16_100007_create_institute_applications_table` | `institute_applications` (stored generated `open_eiin`) |
| 8 | `2026_09_16_100008_create_institute_application_documents_table` | `institute_application_documents` |
| 9 | `2026_09_16_100009_create_institute_application_status_histories_table` | `institute_application_status_histories` |
| 10 | `2026_09_16_100010_create_institutes_table` | `institutes` (soft deletes, FK to applications) |
| 11 | `2026_09_16_100011_create_institute_memberships_table` | `institute_memberships` |
| 12 | `2026_09_16_100012_create_institute_membership_roles_table` | `institute_membership_roles` |

One table per migration: MySQL DDL commits implicitly, so a failure affects at
most one table.

### Fix-forward recovery

- Migrations recorded in `migrations` are never edited or rolled back on
  `vth_platform`; corrections are new migrations.
- If a migration fails part-way on `vth_platform` (for example a table exists
  but the migration is not recorded), **stop**. Do not drop the table as a
  routine step. Inspect the state read-only, then propose a fix-forward repair
  (for example a guarded migration that completes or reconciles the partial
  object) for the owner's approval.
- The catalog-data migration only inserts missing keys and links, so running
  it again after a partial run is safe.
- Disabling the feature means reverting the provider registration; tables and
  data stay.

### Preflight for running them on `vth_platform`

1. Code committed, working tree clean.
2. Resolved database confirmed by name, without printing credentials.
3. Owner backup taken.
4. `php artisan migrate:status` lists exactly the four Phase 1C migrations as ran.
5. `php artisan migrate --pretend` reviewed statement by statement.
6. `php artisan migrate` only after approval.

The Global Admin bootstrap command is a separate checkpoint after the migration.

## Phase 1D-B migrations

Three new, additive migrations (2 tables + 1 catalog-data migration). They
alter no existing table and backfill nothing; existing Institute Admin roles
gain five permissions through new `role_permissions` rows. They run on
`vth_platform_test` through the test suites. **On 2026-09-15 (local clock),
after the owner approved the migration list, tables, SQL preview
(`migrate --pretend`), risks and command and took a backup, `php artisan
migrate` ran them on `vth_platform` as batch 3 without errors.** Preflight:
resolved database `vth_platform`, clean working tree at `20850a2`,
`migrate:status` with 16 run and exactly these 3 pending.

Read-only verification after the run:

- `migrate:status`: all 19 migrations ran (batch 3 for these three).
- `instructor_applications` (0 rows): stored generated `open_institute_id`
  (`case when status in ('pending_institute_approval', 'more_information_required') then institute_id end`);
  unique `instructor_applications_open_unique` (applicant_user_id,
  open_institute_id); `instructor_applications_queue_index`,
  `instructor_applications_applicant_index`; restrict foreign keys to
  `users` (applicant, decided by, created by), `institutes` and
  `institute_memberships`.
- `instructor_application_status_histories` (0 rows):
  `instructor_histories_application_index`; restrict foreign keys to
  `instructor_applications` and `users`.
- Catalog: 3 roles, 15 permissions, 15 links; `instructor` (institute scope)
  holds only `institute.instructor_workspace.view`; `institute_admin` gained
  the five instructor review, account and reissue permissions; Global Admin
  links unchanged.
- Existing data unchanged: users, identities, memberships, membership roles,
  platform assignments and institutes had identical counts and content hashes
  before and after the migration.

| Order | Migration | Creates |
| --- | --- | --- |
| 1 | `2026_09_17_100001_create_instructor_applications_table` | `instructor_applications` (stored generated `open_institute_id`; FKs to `users`, `institutes`, `institute_memberships`) |
| 2 | `2026_09_17_100002_create_instructor_application_status_histories_table` | `instructor_application_status_histories` |
| 3 | `2026_09_17_100003_insert_instructor_access_catalog` | rows: 1 role (`instructor`), 6 permissions, 6 links (idempotent) |

Fix-forward recovery is unchanged: never roll back on `vth_platform`; the
catalog migration only inserts missing rows and can run again safely.

## Phase 1D-C migrations

Five new, additive migrations (4 tables + 1 catalog-data migration). They
alter no existing table and backfill nothing; existing Institute Admin roles
gain eight permissions through new `role_permissions` rows. They run on
`vth_platform_test` through the test suites. **After the owner approved the
migration list, tables, SQL preview (`migrate --pretend`), risks and command
and took a backup, `php artisan migrate` ran them on `vth_platform` as batch 4
without errors.** Preflight: resolved database `vth_platform`, clean working
tree at `47831b4`, `migrate:status` with 19 run and exactly these 5 pending.

Read-only verification after the run:

- `migrate:status`: all 24 migrations ran (batch 4 for these five).
- `account_role_assignments` (0 rows): stored generated `active_role_id`
  (`case when revoked_at is null then role_id end`); unique
  `account_role_assignments_active_unique` (user_id, active_role_id);
  restrict foreign keys to `users` (user, granted by, revoked by) and `roles`.
- `student_applications` (0 rows): unique `student_applications_submission_unique`
  (applicant_user_id, submission_key) and `student_user_id`; queue,
  applicant and name indexes; CHECKs `student_applications_status_check`,
  `student_applications_relationship_check`; restrict foreign keys to `users`
  (applicant, decided by, student), `institutes`, `institute_memberships`.
- `student_application_status_histories` (0 rows):
  `student_histories_application_index`; restrict foreign keys to
  `student_applications` and `users`.
- `guardian_student_links` (0 rows): stored generated `open_student_user_id`
  (pending_verification, pending_guardian_acceptance, verified),
  `open_request_key` (pending guardian requests: institute/username) and
  `primary_student_user_id` (verified and primary), each behind its unique
  index with `guardian_user_id` where approved; unique
  `source_student_application_id`; queue, student and guardian indexes; four
  CHECKs (status, origin, relationship, target); restrict foreign keys to
  `users` (guardian, student, linked, verified, decided, revoked by),
  `institutes` and `student_applications`.
- Catalog: 5 roles, 26 permissions, 26 links. Scopes: `global_admin`
  platform (5 permissions), `institute_admin` institute (17), `instructor`
  institute (1), `student` institute (1: `institute.student_workspace.view`),
  `guardian` account (2: `guardian.children.view`, `guardian.workspace.view`).
  Permissions by scope: platform 5, institute 19, account 2.
- Existing data unchanged: users, identities, memberships, membership roles,
  platform assignments, institutes, institute applications, documents and
  histories, instructor applications and histories had identical counts and
  content hashes before and after the migration; only the catalog tables
  gained the new rows.

| Order | Migration | Creates |
| --- | --- | --- |
| 1 | `2026_09_18_100001_create_account_role_assignments_table` | `account_role_assignments` (stored generated `active_role_id`, unique per user and active role) |
| 2 | `2026_09_18_100002_create_student_applications_table` | `student_applications` (unique submission key per applicant; unique `student_user_id`; status and relationship CHECKs) |
| 3 | `2026_09_18_100003_create_student_application_status_histories_table` | `student_application_status_histories` |
| 4 | `2026_09_18_100004_create_guardian_student_links_table` | `guardian_student_links` (stored generated `open_student_user_id`, `open_request_key`, `primary_student_user_id` with unique indexes; unique `source_student_application_id`; status, origin, relationship and target CHECKs) |
| 5 | `2026_09_18_100005_insert_student_guardian_access_catalog` | rows: 2 roles (`student` institute, `guardian` account), 11 permissions, 11 links (idempotent) |

All foreign keys are `restrict`. After the run the catalog has 5 roles, 26
permissions and 26 links. MySQL DDL commits implicitly and one table is
created per migration, so a failure affects at most one table; recovery is
fix-forward as above.

## Phase 1D-D migrations

Three new, additive migrations (2 tables + 1 catalog-data migration). They
alter no existing table and backfill nothing: a missing feature-state row means
the feature's declared default (all three enabled), so existing institutes
keep their behaviour. They run on `vth_platform_test` through the test suites.
**After the owner approved the migration list, catalog effects, SQL preview
(`migrate --pretend`), risks and command and took a backup, `php artisan
migrate` ran them on `vth_platform` as batch 5 without errors.** Preflight:
resolved database `vth_platform`, clean working tree at `4b57c47`,
`migrate:status` with 24 run and exactly these 3 pending.

Read-only verification after the run:

- `migrate:status`: all 27 migrations ran (batch 5 for these three).
- `institute_feature_states` (0 rows): columns as proposed; restrict foreign
  keys to `institutes` and `users` (changed by); unique
  `institute_feature_states_unique` (institute_id, feature_key); CHECKs
  `institute_feature_states_feature_check` (the three feature keys) and
  `institute_feature_states_version_check` (`version >= 1`).
- `membership_permission_grants` (0 rows): stored generated
  `active_permission_id` (`case when revoked_at is null then permission_id
  end`); unique `membership_permission_grants_active_unique` (membership_id,
  active_permission_id); restrict foreign keys to `institute_memberships`,
  `permissions` and `users` (granted by, revoked by).
- Catalog: 5 roles, 30 permissions, 30 links; exactly four permissions and four
  links added (`global_admin` → `platform.institute_features.view|manage`,
  `institute_admin` → `institute.instructor_permissions.view|manage`), none
  removed. Links by role: global_admin 7, institute_admin 19, instructor 1,
  student 1, guardian 2. Permissions by scope: platform 7, institute 21,
  account 2.
- Feature defaults: no feature-state rows and no grants were created; every
  existing institute resolves all three features as enabled.
- Existing data unchanged: all other tables (users, identities, sessions,
  login histories, tokens, platform and account role assignments, institutes,
  memberships and roles, institute, instructor and student applications,
  documents, histories, guardian links, audit logs) had identical row counts
  and content hashes before and after; only `migrations`, `permissions` and
  `role_permissions` gained the intended rows.

| Order | Migration | Creates |
| --- | --- | --- |
| 1 | `2026_09_19_100001_create_institute_feature_states_table` | `institute_feature_states` (unique institute and feature; `feature_key` and `version >= 1` CHECKs; restrict foreign keys to `institutes` and `users`) |
| 2 | `2026_09_19_100002_create_membership_permission_grants_table` | `membership_permission_grants` (stored generated `active_permission_id`, unique per membership and active permission; restrict foreign keys to `institute_memberships`, `permissions` and `users`) |
| 3 | `2026_09_19_100003_insert_feature_delegation_catalog` | rows: 4 permissions (`platform.institute_features.view|manage` for `global_admin`, `institute.instructor_permissions.view|manage` for `institute_admin`), 4 links (idempotent; `down()` removes only these rows) |

After the run the catalog has 5 roles, 30 permissions and 30 links. One table
is created per migration and MySQL DDL commits implicitly, so a failure affects
at most one table; recovery is fix-forward.

## Phase 2 migrations

Thirteen new migrations: **10 new tables**, 1 index added to an existing table,
1 CHECK replacement on an existing table and 1 catalog-data migration. They
have run repeatedly on `vth_platform_test` through the test suites. They were
presented at a separate migration checkpoint with `migrate:status`, a
`migrate --pretend` SQL preview, the affected existing indexes and CHECKs, the
catalog effect, the risks and the exact command, and **ran on `vth_platform` as
batch 6 after the owner approved them and took a fresh backup** (see the run
record below).

| Order | Migration | Creates or changes |
| --- | --- | --- |
| 1 | `2026_09_20_100001_create_academic_levels_table` | `academic_levels` (platform catalog; `key` unique, `board` and `status` CHECKs, `level_number` 1–12, unique (board, level_number)) |
| 2 | `2026_09_20_100002_create_subjects_table` | `subjects` (platform catalog; `key` unique, `status` CHECK) |
| 3 | `2026_09_20_100003_create_academic_level_subjects_table` | `academic_level_subjects` (which subject is offered at which level; unique (academic_level_id, subject_id), `is_compulsory`) |
| 4 | `2026_09_20_100004_add_scope_unique_to_institute_memberships` | **existing table**: adds unique `institute_memberships_scope_unique` (id, institute_id, user_id). Additive; no column, row or existing index is changed (D-109) |
| 5 | `2026_09_20_100005_widen_institute_feature_states_feature_check` | **existing table**: one `ALTER TABLE` that adds `institute_feature_states_feature_key_check` (the three existing keys plus `academics`) and drops `institute_feature_states_feature_check`. The wider CHECK is added before the narrower one is dropped, so the column is never unconstrained (D-115) |
| 6 | `2026_09_20_100006_create_academic_sessions_table` | `academic_sessions` (status draft/active/closed; generated `active_institute_id` unique so one session is active per institute; unique (institute_id, name); scope key (id, institute_id); date and lifecycle CHECKs; `version`) |
| 7 | `2026_09_20_100007_create_session_classes_table` | `session_classes` (composite foreign key (academic_session_id, institute_id); unique (academic_session_id, academic_level_id); scope keys) |
| 8 | `2026_09_20_100008_create_class_sections_table` | `class_sections` (composite foreign key to the class scope; unique (session_class_id, name)) |
| 9 | `2026_09_20_100009_create_class_subjects_table` | `class_subjects` (three composite foreign keys: class scope, class level, and the level–subject pair that proves the subject is offered; unique (session_class_id, subject_id)) |
| 10 | `2026_09_20_100010_create_student_enrollments_table` | `student_enrollments` (7 statuses; generated `current_student_user_id` unique across VTH, `live_student_user_id` unique per session, `live_roll_number` unique per section; composite foreign keys to the section scope and to `institute_memberships (id, institute_id, user_id)`; status, ended, activated, roll-format and version CHECKs) |
| 11 | `2026_09_20_100011_create_student_enrollment_events_table` | `student_enrollment_events` (append-only history: event, from/to status, from/to roll, related enrolment, actor, occurred at) |
| 12 | `2026_09_20_100012_create_instructor_assignments_table` | `instructor_assignments` (4 statuses; generated `live_membership_id` unique with (class_section_id, class_subject_id); composite foreign keys to the section scope, the class-subject scope and the membership) |
| 13 | `2026_09_20_100013_insert_academic_catalog` | rows only: NCTB Class 3 with Bangla, English and Mathematics as compulsory; 8 permissions; role links (global_admin 1, institute_admin 6, instructor 1). Idempotent; `down()` removes only its own rows |

Notes:

- Only two existing tables are touched, both additively:
  `institute_memberships` (one new unique index) and
  `institute_feature_states` (CHECK replaced). No existing column, index or row
  is dropped or rewritten, and nothing is backfilled.
- Both `ALTER TABLE` statements take a metadata lock on their table for the
  duration of the statement. **A small row count does not guarantee fast DDL
  and does not eliminate metadata-lock waits**: the lock waits behind any open
  transaction or long-running query touching that table, however few rows it
  holds, and a waiting `ALTER` in turn blocks later statements. Row counts were
  read rather than assumed (4 and 1 rows) and the statements still measured
  **73 ms and 78 ms**, not sub-millisecond. Run such changes when the
  application is quiet.
- **A single migration can partially apply.** MySQL commits DDL implicitly and
  each migration issues several statements (create table, then indexes, checks
  and foreign keys), so a failure can leave one migration half applied — for
  example a created table without its foreign keys. Recovery is fix-forward:
  inspect what exists, then write a new migration that completes or corrects
  it. Never roll back, drop or recreate a real table.
- After the run the catalog has 5 roles, 38 permissions and 38 links.
- No enrolment, session or assignment data is created by the migrations: an
  institute starts with no session, and `academics` resolves as enabled by
  default (D-104).

### The Phase 2 run on `vth_platform` (batch 6)

**After the owner approved the 13 migrations and took a fresh backup,
`php artisan migrate` ran them on `vth_platform` without errors.** Prechecks
matched: HEAD `0b84f64` on `main` with a clean working tree, resolved database
`vth_platform`, 27 migrations run and exactly these 13 pending, and a baseline
of row counts and per-table content hashes captured without exposing personal
data.

Read-only verification after the run:

- `migrate:status`: **40 run, 0 pending.**
- The 10 new tables exist with the approved constraints: 5 new stored generated
  columns (`academic_sessions.active_institute_id`,
  `student_enrollments.current_student_user_id`, `live_student_user_id`,
  `live_roll_number`, `instructor_assignments.live_membership_id`), their unique
  indexes (`…_current_unique`, `…_roll_unique` on (class_section_id,
  live_roll_number), `…_session_student_unique`, `…_live_unique`,
  `academic_sessions_active_unique`), and the composite foreign keys, including
  `student_enrollments` and `instructor_assignments` →
  `institute_memberships (id, institute_id, user_id)` and
  `class_subjects → academic_level_subjects (academic_level_id, subject_id)`.
- `institute_memberships_scope_unique` (id, institute_id, user_id) exists; the
  pre-existing `institute_memberships_institute_id_user_id_unique` is intact.
- `institute_feature_states_feature_key_check` lists the three original keys
  plus `academics`; the old `institute_feature_states_feature_check` is gone
  (count 0); `institute_feature_states_version_check` is intact.
- Catalog: **5 roles, 38 permissions, 38 links** — global_admin 8,
  institute_admin 25, instructor 2, student 1, guardian 2; by scope platform 8,
  institute 28, account 2.
- Catalog content: `nctb_class_3` (board `nctb`, level 3, active), subjects
  `bangla`, `english`, `mathematics` (active), and all three mapped to Class 3
  as compulsory.
- Institute-owned academic tables are empty: `academic_sessions`,
  `session_classes`, `class_sections`, `class_subjects`,
  `student_enrollments`, `student_enrollment_events`,
  `instructor_assignments` — 0 rows each.
- Existing business data unchanged: **22 of the 25 pre-existing tables have
  byte-identical content hashes**, including users, identities, sessions, login
  histories, tokens, platform and account role assignments, institutes,
  memberships and their roles, institute, instructor and student applications,
  documents, status histories, guardian links, audit logs, feature states and
  permission grants. The only changes are the three approved ones: `migrations`
  27 → 40, `permissions` 30 → 38, `role_permissions` 30 → 38.

## Phase 3 migrations

Twenty-four new migrations (prefix `2026_09_27_1000NN_`): **22 new tables**,
1 CHECK replacement on an existing table and 1 catalog-data migration. They
run on `vth_platform_test` in every Pest and Playwright run. **They ran on
`vth_platform` as batch 7 on 2026-10-06** after the owner's checkpoint
("The Phase 3 run on `vth_platform` (batch 7)" below) and are now
**fix-forward only**: never edit these files; correct them with a new
migration.

| NN | Migration | Creates or changes |
| --- | --- | --- |
| 01 | `create_curricula_table` | `curricula` (one per catalog offering; composite FK to `academic_level_subjects`, `curricula_offering_unique`) |
| 02 | `create_curriculum_versions_table` | `curriculum_versions` (status, generated open/current uniques, `version_number`, section term, edition, frozen hash, four-eyes CHECK, self-referencing `source_version_id` FK added after the table) |
| 03 | `create_curriculum_version_translations_table` | textbook titles per locale |
| 04 | `create_curriculum_chapters_table` | chapters (lineage unique per version) |
| 05 | `create_curriculum_chapter_translations_table` | chapter titles per locale |
| 06 | `create_curriculum_topics_table` | topics (composite FK to the chapter's version, lineage unique) |
| 07 | `create_curriculum_topic_translations_table` | topic titles per locale |
| 08 | `create_curriculum_exercises_table` | textbook exercises (page, normalised label, lineage) |
| 09 | `create_learning_concepts_table` | the per-subject concept registry (`(subject_id, key)` unique) |
| 10 | `create_curriculum_version_concepts_table` | concepts of a version (role, `level_number` 1–12) |
| 11 | `create_curriculum_version_concept_translations_table` | concept names and descriptions per locale |
| 12 | `create_curriculum_topic_concepts_table` | topic–concept links (one introducing topic per concept) |
| 13 | `create_curriculum_concept_prerequisites_table` | the version's prerequisite edges |
| 14 | `create_curriculum_version_events_table` | append-only curriculum history (four-eyes CHECK; a message is required for `changes_requested` and a reviewer's discard, and never empty) |
| 15 | `create_media_assets_table` | the media library (kind, status, path unique, size, hashes, dimensions, label 1–120, `scan_status`) |
| 16 | `create_contents_table` | lessons and refreshers (kind, anchor, curriculum) |
| 17 | `create_content_versions_table` | lesson versions (pin, topic, exercise, generated open/published uniques, four-eyes CHECK, self-referencing `source_version_id` FK added after the table) |
| 18 | `create_content_version_translations_table` | titles and summaries per locale |
| 19 | `create_content_version_concepts_table` | concepts of a lesson version |
| 20 | `create_content_blocks_table` | blocks (variant, position, type, `settings` JSON object, image media FK with kind scope, lineage) |
| 21 | `create_content_block_translations_table` | block bodies per locale (JSON object, audio media FK with kind scope) |
| 22 | `create_content_version_events_table` | append-only lesson history (four-eyes CHECK; a message is required for `changes_requested`, `withdrawn` and a reviewer's discard, and never empty) |
| 23 | `widen_institute_feature_states_feature_check_for_content_library` | **existing table**: one `ALTER TABLE` that adds `institute_feature_states_feature_key_v3_check` (the four existing keys plus `content_library`) and drops `institute_feature_states_feature_key_check`, wider first (D-115 pattern) |
| 24 | `insert_curriculum_content_access_catalog` | rows only: roles `content_author`, `content_reviewer`; 10 permissions; links global_admin 4, content_author 4, content_reviewer 4, institute_admin 1, instructor 1. Idempotent; `down()` removes only its own rows |

Notes and risks:

- The only existing table touched is `institute_feature_states` (CHECK only);
  no existing column, index or row is changed and nothing is backfilled. The
  statement takes a **metadata lock** on the table and waits behind any open
  transaction that touches it: run it when the application is quiet. Its
  `down()` fails while a `content_library` row exists and is never run on
  `vth_platform`.
- After the run the catalog has **7 roles, 48 permissions and 52 links**. No
  curriculum, concept, content or media rows are created; `content_library`
  resolves as enabled by default (D-139).
- New MySQL usage: `json_type` CHECKs on JSON columns, stored generated columns
  inside unique keys, composite foreign keys over nullable columns (MATCH
  SIMPLE) and self-referencing foreign keys added in a second statement. The
  schema tests prove each on MySQL 8.4.3.
- Each migration issues several DDL statements and MySQL commits DDL
  implicitly, so a failure can leave one migration partially applied. Recovery
  is fix-forward (inspect, then a new migration); never roll back, drop or
  recreate a real table.

### Phase 3 migration checkpoint (for the owner)

1. Code committed; working tree clean; resolved database confirmed as
   `vth_platform` by name, without printing credentials.
2. A fresh backup of `vth_platform` taken by the owner.
3. `php artisan migrate:status`: the 40 earlier migrations run and exactly
   these 24 pending.
4. `php artisan migrate --pretend` reviewed statement by statement (the
   `CREATE TABLE`, index, CHECK and foreign-key statements of the 22 tables, the
   one `institute_feature_states` CHECK replacement and the catalog inserts).
5. A read-only baseline of row counts and per-table content hashes.
6. Owner approval, then `php artisan migrate` restricted with one `--path=`
   per file to exactly these 24 (the Phase 4 and 5 files are also pending and
   must not run in the same step; never `--force` against a shared database).
   `--pretend` in step 4 takes the same `--path=` list.
7. Read-only verification: 64 run, 45 pending (exactly the Phase 4 and 5
   files); the 22 tables with their generated columns, uniques, CHECKs and
   foreign keys; the new feature CHECK present and the old one gone; catalog
   7/48/52; the 22 new tables empty; all other tables unchanged by content
   hash except `migrations`, `roles`, `permissions` and `role_permissions`.
8. Deployment settings before the library is used: `memory_limit` ≥ 256M for
   uploads, the web-server body caps and one `VTH_CONTENT_MEDIA_ROOT` per
   environment (`architecture.md`, runtime requirements).

### The Phase 3 run on `vth_platform` (batch 7)

**On 2026-10-06, after the owner took a fresh backup and approved the 24
migrations, they ran on `vth_platform` as batch 7, all `DONE`, exit 0.**
Prechecks matched: HEAD `7efe513` on `main` with a clean working tree,
resolved database `vth_platform` (confirmed by name, no credentials printed),
40 migrations run and 69 pending, the `--pretend` SQL of exactly these 24
files reviewed, and a baseline of row counts and per-table SHA-256 content
hashes of all 35 tables (no row data printed). The command was
`php artisan migrate --no-interaction` with one `--path=database/migrations/2026_09_27_1000NN_….php`
per file, 01 to 24 in order. The `institute_feature_states` CHECK swap took
81 ms.

Read-only verification after the run:

- `migrate:status`: **64 run, 45 pending** — exactly the 27 `2026_09_29_*`
  and 18 `2026_10_01_*` files. Batch 7 holds exactly the 24 `2026_09_27_*`
  rows.
- All **22 new tables** exist and are **empty**. On them: 45 foreign keys
  (including the self-referencing `source_version_id` keys of
  `curriculum_versions` and `content_versions`), 69 CHECKs, 29 unique indexes
  and 5 stored generated columns (`curriculum_versions.open_curriculum_id` and
  `current_curriculum_id`, `content_versions.open_content_id` and
  `published_content_id`, `curriculum_topic_concepts.introduces_concept_id`).
- `institute_feature_states_feature_key_v3_check` lists `instructor_onboarding`,
  `student_onboarding`, `guardian_links`, `academics` and `content_library`;
  the old `institute_feature_states_feature_key_check` is gone;
  `institute_feature_states_version_check` is intact.
- Catalog: **7 roles, 48 permissions, 52 links** — global_admin 12,
  institute_admin 26, content_author 4, content_reviewer 4, instructor 3,
  guardian 2, student 1. The new rows are exactly the approved ones: roles
  `content_author` and `content_reviewer`; the 10 permissions
  `platform.curriculum.{view,author,review}`,
  `platform.content.{view,author,review}`,
  `platform.content_staff.{view,manage}`, `institute.content_library.view` and
  `institute.assigned_content.view`; and 14 links.
- Existing data unchanged: **31 of the 35 pre-existing tables have
  byte-identical content hashes** (users, identities, sessions, login
  histories, tokens, role assignments, institutes, memberships and their
  roles, applications, documents, status histories, guardian links, audit
  logs, feature states, permission grants and every Phase 2 academic table).
  The four that changed only gained rows: re-hashing just their original rows
  reproduces the baseline exactly for `migrations` (first 40),
  `roles` (first 5), `permissions` (first 38) and `role_permissions` (the 38
  links between the original roles and permissions), so no existing grant was
  removed or altered.

### First-migration preflight (used in Phase 1C)

1. Code committed and working tree clean.
2. Resolved databases confirmed by name (`vth_platform`, and
   `vth_platform_test` under the test overrides), without printing credentials.
3. Both databases empty (read-only `information_schema` query).
4. `SHOW GRANTS` shows no global privileges.
5. `php artisan migrate:status` → "Migration table not found".
6. `php artisan migrate --pretend` reviewed statement by statement. Note:
   `--pretend` creates the `migrations` table itself.
7. `php artisan migrate` only after every check passed.

## Phase 4 migrations

Twenty-seven new migrations (prefix `2026_09_29_1000NN_`, one table or one
change per migration): **20 new tables** (9 Content, 11 Learning), 4 additive
unique indexes on existing tables, 1 feature-CHECK replacement, 1
catalog-data migration and 1 widening of `media_assets`. They run on
`vth_platform_test` in every Pest and Playwright run. **They ran on
`vth_platform` as batch 8 on 2026-10-06**, after the Phase 3 checkpoint (batch
7) and the owner's own checkpoint for them ("The Phase 4 run on
`vth_platform` (batch 8)" below), and are now **fix-forward only**: never
edit these files; correct them with a new migration.

| NN | Migration | Creates or changes |
| --- | --- | --- |
| 01 | `add_learning_scope_unique_to_student_enrollments` | **existing table (Phase 2, holds real data on `vth_platform`)**: unique `student_enrollments_learning_scope_unique` (id, student_user_id, institute_id, academic_session_id, session_class_id); index only, a superset of the primary key, so it cannot fail on existing rows |
| 02 | `add_learning_scope_unique_to_class_subjects` | **existing table (Phase 2, real data)**: unique `class_subjects_learning_scope_unique` (id, session_class_id, academic_session_id, institute_id, academic_level_id, subject_id); index only |
| 03 | `add_offering_scope_unique_to_curricula` | **existing table (Phase 3)**: unique `curricula_offering_scope_unique` (id, academic_level_id, subject_id); index only |
| 04 | `add_variant_scope_unique_to_content_blocks` | **existing table (Phase 3)**: unique `content_blocks_variant_scope_unique` (content_version_id, lineage_id, variant), a superset of `content_blocks_lineage_unique`; index only |
| 05 | `create_content_check_questions_table` | check questions of a lesson version (type, position, number answer, lineage; scope uniques targeted by learner FKs) |
| 06 | `create_content_check_question_translations_table` | prompt, explanation and hint per locale |
| 07 | `create_content_check_question_concepts_table` | the question's one concept, FK to the lesson's `content_version_concepts` |
| 08 | `create_content_check_options_table` | options and word tiles of `choice` and `blank` questions (`is_correct`, generated unique: at most one correct option) |
| 09 | `create_content_check_option_translations_table` | option text and feedback per locale |
| 10 | `create_learning_profiles_table` | one serialisation row per student |
| 11 | `create_learning_remediations_table` | foundation walks (scope FKs, generated unique: one active walk per student and subject) |
| 12 | `create_learning_runs_table` | runs (scope and content FKs, generated `open_target` unique: one open run per student and target) |
| 13 | `create_learning_run_questions_table` | questions drawn into a round (insert-only) |
| 14 | `create_learning_responses_table` | append-only answers (option FK proves correctness; `is_evidence`) |
| 15 | `create_learning_confusions_table` | append-only "I didn't understand" and automatic re-explanations |
| 16 | `create_learning_concept_evidence_table` | append-only mastery evidence, one row per run, round and concept |
| 17 | `create_learning_concept_mastery_table` | the mastery projection (a fold of the evidence) |
| 18 | `create_learning_remediation_steps_table` | append-only walk steps |
| 19 | `widen_institute_feature_states_feature_check_for_learning` | **existing table**: one `ALTER TABLE` that adds `institute_feature_states_feature_key_v4_check` (the five existing keys plus `learning`) and drops `…_v3_check`, wider first (D-115 pattern) |
| 20 | `insert_learning_access_catalog` | rows only: permission `institute.learning.use` (scope institute) and the link `student → institute.learning.use`. Idempotent; `down()` removes only its own rows |
| 21 | `widen_media_assets_for_lottie` | **existing table (Phase 3)**: one `ALTER TABLE` that adds the nullable column `duration_ms`, adds `media_assets_kind_v2_check`, `media_assets_type_v2_check`, `media_assets_dimensions_v2_check` and `media_assets_duration_check`, and drops `media_assets_kind_check`, `media_assets_type_check` and `media_assets_dimensions_check` (wider first). No column type changes: the new kind `lottie` fits `kind varchar(8)` |
| 22 | `create_content_check_items_table` | pairs of `match` and items of `order` questions |
| 23 | `create_content_check_item_translations_table` | item text, match text and pair feedback per locale |
| 24 | `create_content_slides_table` | pre-made slides per variant (type, position, hold, Lottie loop and still frame) |
| 25 | `create_content_slide_translations_table` | per-language visual, alt text, caption, narration and transcript (FKs to `media_assets` with kind scope) |
| 26 | `create_learning_star_events_table` | the append-only star ledger (one award per student, reason and reference) |
| 27 | `create_learning_badge_awards_table` | append-only badges (each once; topic badges FK to a real topic lineage) |

Notes and risks:

- **Existing tables touched:** `student_enrollments`, `class_subjects`,
  `curricula` and `content_blocks` (one additive unique index each, M01–M04),
  `institute_feature_states` (feature CHECK v3 → v4, M19), the catalog rows
  (M20) and `media_assets` (one nullable column, three CHECK replacements and
  one new CHECK, M21). No existing column, row or constraint meaning changes
  for existing rows, and nothing is backfilled.
- **Metadata locks.** M01 and M02 alter Phase 2 tables that hold real data on
  `vth_platform`, M19 alters `institute_feature_states`, and M21 alters
  `media_assets` (which holds real media once the Phase 3 checkpoint has run)
  and validates every existing row against the new CHECKs. Each statement
  takes a metadata lock and waits behind any open transaction or long query on
  that table, however few rows it holds (Phase 2 measured 73–78 ms for small
  tables): run them when the application is quiet.
- **Partial apply.** Each create migration issues several DDL statements
  (table, then indexes, CHECKs and foreign keys) and MySQL commits DDL
  implicitly, so a failure can leave one migration half applied. M21 is a
  single `ALTER TABLE` that MySQL 8.4 applies atomically. Recovery is
  fix-forward (inspect what exists, then a new migration); never roll back,
  drop or recreate a real table.
- `down()` of M01–M04 fails while a Phase 4 foreign key uses its index;
  `down()` of M19 fails while a `learning` feature row exists; `down()` of M21
  fails while a `lottie` row exists. None is ever run on `vth_platform`.
- After the run the catalog has **7 roles, 49 permissions (platform 16,
  institute 31, account 2) and 53 links** (student 2). No learner, question,
  slide or reward rows are created, and `learning` resolves as **disabled** by
  default, so every Student keeps `institute.learning.use` paused until a
  Global Admin enables the feature for an institute (D-156).
- New MySQL usage beyond Phase 3: `regexp_like` CHECKs (request keys, star
  references, answer arrangements) and `timestamp(6)` learner times. The schema
  tests prove each on MySQL 8.4.3.

### Phase 4 migration checkpoint (for the owner)

The **Phase 3 checkpoint comes first** (its 24 migrations, to 64 run and
catalog 7/48/52; done as batch 7). Only then:

1. Code committed; working tree clean; resolved database confirmed as
   `vth_platform` by name, without printing credentials.
2. A fresh backup of `vth_platform` taken by the owner.
3. `php artisan migrate:status`: the 64 earlier migrations run and 45
   pending — these 27 and the 18 Phase 5 files.
4. `php artisan migrate --pretend` with one `--path=` per file for exactly
   these 27, reviewed statement by statement (the 20 tables with their
   indexes, CHECKs and foreign keys, the four unique indexes, the
   `institute_feature_states` CHECK replacement, the `media_assets`
   `ALTER TABLE` and the catalog inserts).
5. A read-only baseline of row counts and per-table content hashes.
6. Owner approval, then `php artisan migrate` with the same `--path=` list
   when the application is quiet (never `--force` against a shared database).
7. Read-only verification: 91 run, 18 pending (the Phase 5 files); the 20 new tables empty with
   their generated columns, uniques, CHECKs and foreign keys; the four new
   unique indexes present beside the keys they extend; the v4 feature CHECK
   present and v3 gone; `media_assets.duration_ms` and the four new CHECKs
   present and the three old ones gone; catalog 7/49/53; all other tables
   unchanged by content hash except `migrations`, `permissions` and
   `role_permissions`.
8. **Exit criteria (D-149):** the owner's recorded answers on where and when
   `learning` is enabled (Q3) and on learner-data retention (Q9). No institute
   enables `learning` on `vth_platform` before both exist. Both are now
   recorded: O-11 (one pilot institute, enabled by a Global Admin) and O-12
   (erased one year after the child leaves, built in Phase 5), so `learning`
   is enabled for the pilot only after the Phase 5 checkpoint and the
   erasure gate below.

### The Phase 4 run on `vth_platform` (batch 8)

**On 2026-10-06, after the owner took a fresh backup (after batch 7) and
approved the 27 migrations, they ran on `vth_platform` as batch 8, all
`DONE`, exit 0.** Prechecks matched: HEAD `94e08b8` on `main` with a clean
working tree, resolved database `vth_platform` (MySQL 8.4.3), 64 run and 45
pending with the 27 pending `2026_09_29_*` names identical to the files on
disk, the `--pretend` SQL of exactly these 27 files reviewed (20
`CREATE TABLE`, 265 `ALTER TABLE`, 2 inserts and the catalog's existence
`SELECT`; no `DROP TABLE`, `DELETE`, `UPDATE`, `TRUNCATE`, dropped column or
rename; the only drops are the four CHECKs replaced wider in the same
statement), and a baseline of row counts and per-table SHA-256 content hashes
of all 57 tables. All four tables that get a new unique index and
`media_assets` were empty; `institute_feature_states` held one
`instructor_onboarding` row. The command was
`php artisan migrate --no-interaction` with one
`--path=database/migrations/2026_09_29_1000NN_….php` per file, 01 to 27 in
order. The four index and two CHECK statements on existing tables took 40–211
ms each.

Read-only verification after the run:

- `migrate:status`: **91 run, 18 pending** — exactly the `2026_10_01_*`
  files. Batch 8 holds exactly the 27 `2026_09_29_*` rows.
- All **20 new tables** exist and are **empty**. On them: 54 foreign keys,
  105 CHECKs, 35 unique indexes and 4 stored generated columns
  (`content_check_options.correct_question_id`,
  `learning_badge_awards.instance_scope`,
  `learning_remediations.active_subject_id`, `learning_runs.open_target`).
- The four new unique indexes sit beside the keys they extend:
  `student_enrollments_learning_scope_unique`,
  `class_subjects_learning_scope_unique`, `curricula_offering_scope_unique`
  (with `curricula_offering_unique`) and
  `content_blocks_variant_scope_unique` (with `content_blocks_lineage_unique`).
- `institute_feature_states_feature_key_v4_check` lists the five earlier keys
  plus `learning`; `…_v3_check` is gone; `…_version_check` is intact. No
  `learning` feature row exists, so `learning` resolves as disabled.
- `media_assets.duration_ms` is `int unsigned` nullable; `kind_v2`,
  `type_v2`, `dimensions_v2` and `duration` CHECKs are present and the three
  replaced CHECKs are gone (label, scan, size and status CHECKs untouched).
- Catalog: **7 roles, 49 permissions (account 2, institute 31, platform 16),
  53 links**; the only new rows are `institute.learning.use` (institute) and
  its student link (student now has `institute.learning.use` and
  `institute.student_workspace.view`).
- Existing data unchanged: **54 of the 57 pre-existing tables have
  byte-identical content hashes**. `migrations`, `permissions` and
  `role_permissions` only gained rows: re-hashing their original rows
  (first 64 and 48 by id; the 52 links on the original 48 permissions)
  reproduces the baseline exactly, and `roles` is unchanged.

## Phase 5 migrations

Eighteen new migrations (prefix `2026_10_01_1000NN_`, one table or one
change per migration): **12 new tables** (Curriculum 3, Content 2,
Learning 1, Assessment 6), 4 additive unique indexes on existing tables, 3
CHECK replacements (`contents`, `learning_runs`,
`institute_feature_states`), 1 nullable column with 2 foreign keys and 3
indexes (`learning_runs`) and 1 catalog-data migration. They run on
`vth_platform_test` in every Pest and Playwright run. **They ran on
`vth_platform` as batch 9 on 2026-10-06**, after the Phase 3 and Phase 4
checkpoints (batches 7 and 8) and the owner's own checkpoint for them ("The
Phase 5 run on `vth_platform` (batch 9)" below), and are now **fix-forward
only**: never edit these files; correct them with a new migration.

| NN | Migration | Creates or changes | Destructive risk |
| --- | --- | --- | --- |
| 01 | `add_section_scope_unique_to_student_enrollments` | **existing table (Phase 2, holds real data on `vth_platform`)**: unique `student_enrollments_section_scope_unique` (id, student_user_id, institute_id, class_section_id) | none: index only, a superset of the primary key, so it cannot fail on existing rows; metadata lock |
| 02 | `add_assessment_scope_unique_to_instructor_assignments` | **existing table (Phase 2, real data)**: unique `instructor_assignments_assessment_scope_unique` (id, class_section_id, class_subject_id, membership_id, instructor_user_id) | none: index only; metadata lock |
| 03 | `create_learning_misconceptions_table` | the per-subject misconception registry (immutable keys) | new table |
| 04 | `create_curriculum_version_misconceptions_table` | the catalogue rows of a curriculum version, each under one concept of that version | new table |
| 05 | `create_curriculum_misconception_translations_table` | `title`, `learner_title`, `teacher_tip`, `guardian_tip` per locale | new table |
| 06 | `widen_contents_for_practice_and_question_sets` | **existing table (Phase 3)**: one `ALTER TABLE` that adds `contents_kind_v2_check` (`lesson`, `refresher`, `practice`, `question_set`), drops `contents_kind_check` and adds unique `contents_kind_scope_unique` (id, kind) | CHECK replaced wider first; index only; every existing row stays valid |
| 07 | `create_content_check_misconception_links_table` | wrong options and wrong numbers of a question linked to a misconception of the pinned catalogue | new table |
| 08 | `create_content_practice_targets_table` | the one target misconception of a practice set | new table |
| 09 | `add_practice_to_learning_runs` | **existing table (Phase 4, may hold pilot rows)**: nullable `focus_misconception_id`, `learning_runs_kind_v2_check` and `learning_runs_practice_check` (drops `learning_runs_kind_check`), unique `learning_runs_observation_scope_unique`, two foreign keys, three indexes; two `ALTER TABLE` statements | additive nullable column; CHECK replaced wider first; every existing row satisfies the new CHECKs |
| 10 | `create_learning_misconception_observations_table` | append-only `hit` / `clean` observations (learner table, `timestamp(6)`) | new table |
| 11 | `create_assessments_table` | class checks (title, delivery, window, lifecycle, the assignment and curriculum version they pin) | new table |
| 12 | `create_assessment_items_table` | the exact question rows of a check (question sets only, by FK and CHECK) | new table |
| 13 | `create_assessment_attempts_table` | one in-app attempt per child and check (learner table) | new table |
| 14 | `create_assessment_answers_table` | append-only answers, one per item (learner table) | new table |
| 15 | `create_assessment_paper_sheets_table` | one paper sheet per child and check (entered or absent) | new table |
| 16 | `create_assessment_paper_marks_table` | the marks of a sheet (letter, number or no answer) | new table |
| 17 | `widen_institute_feature_states_feature_check_for_phase5` | **existing table**: one `ALTER TABLE` that adds `institute_feature_states_feature_key_v5_check` (the six keys plus `class_insights` and `assessments`) and drops `…_v4_check` | CHECK replaced wider first |
| 18 | `insert_phase5_access_catalog` | rows only: 5 permissions (`institute.class_insights.view`, `institute.learning_overview.view`, `institute.assessments.manage`, `institute.assessments.oversee`, `institute.assessments.take`) and 5 role links; idempotent insert-if-missing; `down()` removes only its own rows | data rows only |

Notes and risks:

- **Existing tables touched:** `student_enrollments` and
  `instructor_assignments` (Phase 2 tables with real data, one additive unique
  each, M01–M02), `contents` (Phase 3, M06), `learning_runs` (Phase 4, M09),
  `institute_feature_states` (M17) and the catalog rows (M18). Nothing is
  backfilled, renamed, retyped, dropped or made nullable, and no Phase 3 or
  Phase 4 migration file is edited.
- **Metadata locks.** M01 and M02 alter Phase 2 tables that hold real data on
  `vth_platform`; M06, M09 and M17 validate every existing row against their
  new CHECKs. Each statement waits behind any open transaction or long query
  on its table: run the checkpoint when the application is quiet.
- **Partial apply.** Create migrations issue several DDL statements and MySQL
  commits DDL implicitly, so a failure can leave one migration half applied.
  M09 is two `ALTER TABLE` statements (column and CHECKs, then keys); a
  failure between them is recovered fix-forward (inspect what exists, then a
  new migration). Never roll back, drop or recreate a real table.
- `down()` of M01, M02, M06 and M09 fails while a Phase 5 foreign key uses its
  key or a new-value row exists; `down()` of M17 fails while a Phase 5 feature
  row exists. None is ever run on `vth_platform`.
- After the run the catalog has **7 roles, 54 permissions (platform 16,
  institute 36, account 2) and 58 links**. No learner, assessment or catalogue
  rows are created, and `class_insights` and `assessments` resolve as
  **disabled** by default (D-211, O-11), so every new permission stays paused
  until a Global Admin enables the feature for the pilot institute.
- Phase 5 schedules nothing of its own; the O-12 erasure
  (`vth:learning:erase-departed`, below) also covers the Phase 5 learner and
  paper tables and must be running before `learning` is enabled for real
  children.

### Phase 5 migration checkpoint (for the owner)

The **Phase 3 checkpoint** (24 migrations, to 64 run; done as batch 7) and
the **Phase 4 checkpoint** (27 migrations, to 91 run, catalog 7/49/53;
done as batch 8) come
first, in that order. Only then:

1. Code committed; working tree clean; resolved database confirmed as
   `vth_platform` by name, without printing credentials.
2. A fresh backup of `vth_platform` taken by the owner.
3. `php artisan migrate:status`: the 91 earlier migrations run and exactly
   these 18 pending.
4. `php artisan migrate --pretend` reviewed statement by statement (the 12
   tables with their indexes, CHECKs and foreign keys, the four unique
   indexes, the three CHECK replacements, the `learning_runs` column and keys,
   and the catalog inserts).
5. A read-only baseline of row counts and per-table content hashes.
6. Owner approval, then `php artisan migrate` when the application is quiet
   (never `--force` against a shared database).
7. Read-only verification: 109 run, 0 pending; the 12 new tables empty with
   their uniques, CHECKs and foreign keys; the four new unique indexes present
   beside the keys they extend; `contents_kind_v2_check`,
   `learning_runs_kind_v2_check`, `learning_runs_practice_check` and
   `institute_feature_states_feature_key_v5_check` present and the replaced
   CHECKs gone; `learning_runs.focus_misconception_id` present and null on
   every row; catalog 7/54/58; all other tables unchanged by content hash
   except `migrations`, `permissions` and `role_permissions`.
8. **Exit criteria (D-199):** the owner's recorded answers on retention (Q1:
   answered by O-12 for learner and paper rows; the period for staff-access
   audit rows is still open) and on where the features are enabled first (Q2:
   answered by O-11, one pilot institute), including Q18 (whether staff views
   may include learning recorded before `class_insights` was switched on;
   D-235's default, "no", applies until it is answered). Neither
   `class_insights` nor `assessments` is enabled on `vth_platform` for any
   institute but the pilot, and not before the erasure schedule runs.

### The Phase 5 run on `vth_platform` (batch 9)

**On 2026-10-06, after the owner took a fresh backup (after batch 8) and
approved the 18 migrations, they ran on `vth_platform` as batch 9, all
`DONE`, exit 0.** Prechecks matched: HEAD `b27b338` on `main` with a clean
working tree, resolved database `vth_platform` (MySQL 8.4.3), 91 run and 18
pending with the pending names identical to the `2026_10_01_*` files on
disk, the `--pretend` SQL of exactly these 18 files reviewed (12
`CREATE TABLE`, 184 `ALTER TABLE`, 10 inserts and the catalog's existence
`SELECT`s; no `DROP TABLE`, `DELETE`, `UPDATE`, `TRUNCATE`, dropped column or
rename; the only drops are the three CHECKs replaced wider in the same
statement), and a baseline of row counts and per-table SHA-256 content hashes
of all 77 tables. `student_enrollments`, `instructor_assignments`,
`contents` and `learning_runs` were empty; `institute_feature_states` held
one `instructor_onboarding` row. The command was
`php artisan migrate --no-interaction` with one
`--path=database/migrations/2026_10_01_1000NN_….php` per file, 01 to 18 in
order. The statements on existing tables took 26–407 ms each.

Read-only verification after the run:

- `migrate:status`: **109 run, 0 pending.** Batch 9 holds exactly the 18
  `2026_10_01_*` rows.
- All **12 new tables** exist and are **empty**. On them: 49 foreign keys,
  51 CHECKs and 24 unique indexes.
- `student_enrollments_section_scope_unique`,
  `instructor_assignments_assessment_scope_unique`,
  `contents_kind_scope_unique` and `learning_runs_observation_scope_unique`
  exist, as do `learning_runs_practice_target_fk_index`,
  `learning_runs_focus_misconception_fk_index` and
  `learning_runs_practice_day_index`.
- `contents_kind_v2_check`, `learning_runs_kind_v2_check`,
  `learning_runs_practice_check` and
  `institute_feature_states_feature_key_v5_check` are present; the replaced
  `contents_kind_check`, `learning_runs_kind_check` and `…_v4_check` are gone;
  `…_version_check` is intact.
- `learning_runs.focus_misconception_id` is `char(26)` nullable and null on
  every row, with `learning_runs_practice_target_fk` →
  `content_practice_targets` and `learning_runs_focus_misconception_fk` →
  `curriculum_version_misconceptions`.
- Catalog: **7 roles, 54 permissions (account 2, institute 36, platform 16),
  58 links**; the only new links are institute_admin →
  `institute.learning_overview.view` and `institute.assessments.oversee`,
  instructor → `institute.class_insights.view` and
  `institute.assessments.manage`, and student → `institute.assessments.take`.
  No `learning`, `class_insights` or `assessments` feature row exists, so all
  three resolve as disabled.
- Existing data unchanged: **74 of the 77 pre-existing tables have
  byte-identical content hashes**. `migrations`, `permissions` and
  `role_permissions` only gained rows: re-hashing their original rows (first
  91 and 49 by id; the 53 links on the original 49 permissions) reproduces
  the baseline exactly, and `roles` is unchanged.
- The `vth_platform` schema is identical to `vth_platform_test` ("Current
  state" above).
- The erasure dry run (`vth:learning:erase-departed --dry-run`, read-only)
  ran cleanly against `vth_platform`: 0 child–institute pairs due, 0 rows in
  every table; erasure stays disabled.

## Destructive operation guard

`App\Support\Database\DestructiveDatabaseGuard` permits destructive operations
only when **both** are true:

1. The application environment is exactly `testing`.
2. The resolved database name ends with `_test`. `DB_URL` is honoured before
   `DB_DATABASE`, exactly as Laravel resolves connections. An unresolvable
   connection or name is refused.

It is enforced in three places:

| Layer | Where | Covers |
| --- | --- | --- |
| Framework prohibition | `AppServiceProvider::boot()` → `DB::prohibitDestructiveCommands()` | `db:wipe`, `migrate:fresh`, `migrate:refresh`, `migrate:reset`, `migrate:rollback` — checked by the framework before any connection is opened, in the console and in tests |
| Runtime console re-check | `CommandStarting` listener | The same commands, including an explicit `--database=` option pointing at another connection. Laravel dispatches this event for real console runs only |
| Test trait guard | `Tests\TestCase::setUpTraits()` | `RefreshDatabase`, `LazilyRefreshDatabase`, `DatabaseMigrations`, `DatabaseTruncation`, `DatabaseTransactions` and the project's `CommittedTestData` — refused before the framework migrates or opens a transaction |

The framework prohibition is evaluated when the application boots. A test
that changes database configuration at runtime and then calls a destructive
command directly is outside that layer; tests must not do this.

### How the guard itself is tested

`tests/Unit/Support/DestructiveDatabaseGuardTest.php` is configuration-only.
`tests/Feature/Database/DestructiveDatabaseGuardTest.php` points the default
connection at `127.0.0.1:1` (nothing listens) with a non-existent user and no
`DB_URL`, runs every destructive command and every database trait, and asserts
that each is refused **and that no database connection was opened**.

## Test database configuration

`phpunit.xml` forces `DB_CONNECTION=mysql`, `DB_DATABASE=vth_platform_test`
and an empty `DB_URL`. Database traits are never applied globally in
`tests/Pest.php`; each database-backed test file opts in explicitly.

`vth_platform_test` exists (utf8mb4, `utf8mb4_unicode_ci`) and uses the
`vth_app` credentials from `.env`; no `.env.testing` is needed.
Database-backed Pest files (`tests/Feature/IdentityAccess`,
`tests/Feature/Institute`) opt in to `RefreshDatabase`, which the guard
permits only there. Lock-contention tests
(`tests/Feature/Institute/InstructorConcurrencyTest.php`,
`tests/Feature/Institute/GuardianConcurrencyTest.php`, the Academic,
Curriculum, Content and content-staff concurrency tests and
`PlatformAuthorityTest`) use
`Tests\Support\CommittedTestData` instead: data is committed so a second
connection can hold row locks, and every data table (not `migrations` or the
access catalog) is emptied before and after each test.

Browser tests use the same database: Playwright starts the candidate server
with `APP_ENV=testing` and `DB_DATABASE=vth_platform_test`, and the
`auth-setup` project runs `php artisan migrate` and
`php artisan vth:testing:auth-accounts` against it. That command creates the
deterministic test-only accounts (`tests/Fixtures/auth-test-accounts.json`)
and refuses to run unless `APP_ENV` is exactly `testing` and the resolved
database name ends in `_test`; it never prints passwords, hashes, tokens or
connection details.

## Migration approval protocol

Before any real migration, the following is presented and approval is awaited:

- Migration file names
- Tables created or altered
- Destructive risk (drops, renames, data changes)
- The exact command (`php artisan migrate` — never `--force` against a shared database)

Never run against `vth_platform`: `migrate:fresh`, `migrate:refresh`,
`migrate:reset`, `migrate:rollback`, `db:wipe`, or seeders without approval.

## Deletion policy (from the phase briefs)

- Soft deletes: institutes, student profiles, appropriate content records.
- Users: status and suspension only in Phase 1; permanent deletion and
  anonymisation are designed separately later.
- Learner data: erased by the retention command below, never by hand.

## Learner-data retention (owner decision O-12)

A child's learning and assessment history at an institute is kept while the
child is enrolled there and **erased one year after the child left that
institute**. `php artisan vth:learning:erase-departed` does it; it is scheduled
daily without overlapping (`routes/console.php`), so it runs only where the
server scheduler runs (see `docs/architecture.md` → Scheduled maintenance).
The rules live in `app/Modules/Learning/Erasure/` (`LearnerDeparture`,
`EraseInstituteHistory`, whose docblock records the provisional decisions
R1–R11); the period is `vth.retention.learner_history_months` (12) and the
batch size `vth.retention.erasure_batch_size` (500). Changing either is an
owner decision.

### When a child has "left"

- No enrolment of the child at the institute is live (`planned` or `active`).
  A re-enrolled child, or one with a planned enrolment for a new session, is
  never erased.
- The departure instant is the **later** of the last enrolment end
  (`student_enrollments.ended_at`, whatever the ending: `withdrawn`,
  `transferred_out`, `completed`, `moved`, `cancelled`) and the membership end
  (`institute_memberships.revoked_at` of a `revoked` membership). A
  `suspended` membership is a pause, not an end. A membership that stays
  `active` after the last enrolment ended does not keep the history: V1 never
  revokes a student's membership, so "still a member" means "still enrolled".
- Due when the departure instant is at or before `now − 12 months`: left 364
  days ago is kept, 366 days ago is erased.

### What is erased, and what is not

Only the rows of the child's enrolments at that institute (as they stood when
the run decided the erasure):

| Erased (per child, per departed institute) | Never touched |
| --- | --- |
| foundation walks and their steps; runs, drawn questions, answers, confusions, check-round evidence, misconception observations; stars and badges earned in those runs; in-app attempts and their answers; paper sheets and their marks | accounts and identities, memberships and their roles, enrolments and enrolment events, guardian links, applications, assessments and items, curriculum and content, `audit_logs` |

Mastery is global per child (D-162). For every concept that had evidence at
the departed institute, the projection is rebuilt as the fold of the child's
**remaining** evidence (a concept with none left loses its row and is
`not_started` again), and the `from_state`/`to_state` of the remaining
evidence rows of that concept are restated to the same fold, so nothing left
contradicts or reveals the erased history. Stars and badges earned at other
institutes stay (they are awards, not projections). Streaks, misconception
states, the guardian card and teacher views are computed on read and follow
the remaining rows. When the child has left every institute and no learner
row remains, the `learning_profiles` row is deleted too.

### Order, locks and batches

Children-first, the order the restrict FKs allow (Phase 4 §3.0, Phase 5 §3.8):
`learning_misconception_observations` → `learning_badge_awards` →
`learning_star_events` → `learning_remediation_steps` →
`learning_concept_mastery` (recomputed or removed) and
`learning_concept_evidence` (one transaction) → `learning_confusions` →
`learning_responses` → `learning_run_questions` → `learning_runs` →
`learning_remediations` → `assessment_answers` → `assessment_attempts`; then,
in their own transactions, `assessment_paper_marks` →
`assessment_paper_sheets`; finally `learning_profiles` (only when empty).

Every batch is a short transaction that takes the documented lock order:
`learning_profiles` FOR UPDATE first (paper batches take no profile lock),
then the child's membership and enrolments at that institute with shared
locks to re-check the departure, then (paper) the assessments S and the
sheets X in ascending id, and deletes at most one batch of rows of one table
by primary key. Only the mastery recompute and the departed institute's
evidence share one transaction, so the projection never disagrees with the
evidence that exists. If a re-check fails mid-way (the child re-enrolled, or a
membership was revoked later), the erasure stops: what is erased stays erased
(children-first, nothing dangles) and the rest is kept until it is due again.

### Audit

One `audit_logs` row per erasure: event `learning.history_erased`,
`actor_type = system`, subject `user` = the child's user id, `institute_id`,
and properties with counts only: `erased_counts` (rows per table),
`mastery_counts` (`recomputed`, `removed`, `evidence_restated`),
`erasure_outcome` (`complete`, `interrupted` or `failed`) and
`profile_removed`. No dates, answers, states or other ids. A finished erasure
leaves nothing in scope, so a second run erases and audits nothing.

### Dry run (recommended before the first real run and after any change)

```sh
php artisan vth:learning:erase-departed --dry-run
```

It reads only: it prints how many child–institute pairs are due and the rows
per table that would be erased (counts only, no ids or names), deletes
nothing and writes no audit row. Against `vth_platform` this is read-only and
safe now that the Phase 4 and Phase 5 tables exist (it reads `learning_runs`,
`learning_remediations`, `assessment_attempts` and
`assessment_paper_sheets`). The first dry run against `vth_platform`
(2026-10-06, right after checkpoint 3) found 0 pairs due. The real run
(without `--dry-run`) deletes children's data irreversibly. Pest runs the
command only against `vth_platform_test`
(`tests/Feature/Learning/LearnerRetentionTest.php`).

### The approval gate

Erasure is irreversible, so it is **disabled in code** until the owner
approves it: `vth.retention.erasure_enabled` (env
`VTH_LEARNER_ERASURE_ENABLED`, default `false`). While it is off, every run
without `--dry-run`, scheduled or manual, erases nothing, writes no audit
row, prints that erasure is disabled, and exits successfully. The dry run
always works and writes nothing. The owner enables it after:

1. Checkpoint 3 (Phase 5) has run on `vth_platform` (the command reads Phase 4
   and Phase 5 tables). **Done: batch 9, 2026-10-06.**
2. `php artisan vth:learning:erase-departed --dry-run` against `vth_platform`,
   and the owner approves the counts (0 is expected until a child with
   learner rows has had no enrolment there for 12 months). **Run on
   2026-10-06: 0 due; the owner's approval of it is still open.**
3. `VTH_LEARNER_ERASURE_ENABLED=true` is set on the server, before `learning`
   is enabled for real children (O-12).

"Left" is owner decision **O-15** (2026-10-06): no current or planned class
enrolment at the institute; a membership that stays active does not keep the
history, because V1 never ends a student membership. (The message of commit
`9df78f6` claimed a gate and active-membership protection that were not in
the code; the gate was added afterwards and O-15 settled the rule.)
