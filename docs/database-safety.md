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

## Current state (end of Phase 1A)

- No database or table has been created. No migration has been run.
- Migration files present but **not run**: the three skeleton migrations
  (`users`, `cache`, `jobs`) and Sanctum's `personal_access_tokens`. They
  will be revised (ULID users, `ulidMorphs` for tokens) before the first
  approved migration in Phase 1C.
- Because no tables exist, local `SESSION_DRIVER=file`, `CACHE_STORE=file` and
  `QUEUE_CONNECTION=sync`. They move to database drivers together with the
  first approved migration.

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
| Test trait guard | `Tests\TestCase::setUpTraits()` | `RefreshDatabase`, `LazilyRefreshDatabase`, `DatabaseMigrations`, `DatabaseTruncation`, `DatabaseTransactions` — refused before the framework migrates or opens a transaction |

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

Before the first database-backed test phase the owner will:

1. Create `vth_platform_test` (utf8mb4, `utf8mb4_unicode_ci`).
2. Grant `vth_app` privileges on it.
3. Put test credentials in `.env.testing` or rely on `.env`.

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
