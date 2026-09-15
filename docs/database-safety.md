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

## Current state (end of Phase 1C)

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

`vth_platform_test` exists (utf8mb4, `utf8mb4_unicode_ci`) and uses the
`vth_app` credentials from `.env`; no `.env.testing` is needed.
Database-backed Pest files (`tests/Feature/IdentityAccess`) opt in to
`RefreshDatabase`, which the guard permits only there.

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
