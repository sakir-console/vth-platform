# VTH Platform — Agent Guidelines

VTH (Virtual Tutorial Home) is a curriculum-aligned digital tutor for NCTB
primary students. Laravel 13 REST API + Vue 3 (TypeScript) SPA in one project.
Read `docs/architecture.md` before making changes.

## Non-negotiable rules

1. `D:\VTH-Frontend` is the approved, read-only visual reference. Never modify,
   move, rename or delete anything in it. Parity runs against its in-repo copy
   `tests/e2e/parity/reference/`, which differs only by wording the owner has
   approved (2026-10-07), the credit strip the owner asked for (2026-10-27: two
   logos and their lines, below the download section) and the VTH logo with a
   real transparent background (2026-10-27), the school name on the hero
   picture's sign and the hero title's width, which keeps the new wording on
   two lines (both 2026-11-03). Change that copy's
   text only together with the same owner-approved text in the app, and never
   its design (CSS, layout, images) except at the owner's own request, made in
   both places at once.
2. Work only in the currently approved phase. Stop and wait for approval at the
   end of each phase.
3. Database safety (`docs/database-safety.md`):
   - Never run `migrate:fresh`, `migrate:refresh`, `migrate:reset`,
     `migrate:rollback`, `db:wipe` or seeders against `vth_platform`.
   - Present migration names, affected tables, destructive risk and the exact
     command, and wait for approval before any real migration.
   - Never create tables manually. Never fall back to SQLite.
4. Never print, modify or commit `.env`, `.env.testing`, credentials or keys.
5. No `composer update` without a package constraint, no `npm audit fix`, no
   automatic dependency upgrades. Audits are report-only.
6. Do not install Inertia, starter kits, Axios, Tailwind, Spatie Permission,
   AI/agent packages, SMS providers or future-domain packages without approval.
7. Do not change global Git, PHP, Composer, Node, npm, Laragon or Windows settings.
8. No destructive Git operations (reset --hard, force push, history rewrites).
9. All authorization is enforced by Laravel. Frontend visibility is never authorization.
10. Never trust an `institute_id` supplied by a client.
11. Do not redesign the approved homepage or login; migrate them with visual parity.
    Wording changes need the owner's approval and are made in both the app and the
    in-repo reference (rule 1). The credit strip, the transparent logo
    (2026-10-27), the hero picture's school name and the hero title's width
    (2026-11-03) are the only design changes the owner has approved.

## Conventions

- Controllers are thin: Form Request → Policy → Action/Service → API Resource.
- API errors use `App\Support\Api\ApiErrorCode`; clients branch on `code`.
- No hard-coded visible text in Vue components; use `resources/js/i18n`.
  Bangla is the default and fallback.
- Modules live in `app/Modules/<Module>` and are created only when their phase starts.
- The design reference stays read-only (rule 1). Parity compares against the
  in-repo copy; screenshots are compared with `maxDiffPixelRatio 0.001` and must not be loosened.
- V1 has no OTP or SMS: every account signs in with a password (see `docs/architecture.md`).
- `vth_platform` has been migrated: schema changes are new fix-forward migrations only.
- `php artisan vth:testing:auth-accounts` creates browser-test accounts; it runs only with
  `APP_ENV=testing` against a `_test` database.

## Commands

```sh
php artisan test              # Pest (unit, feature, architecture)
vendor/bin/pint --test        # PHP formatting check
npm run typecheck             # vue-tsc
npm test                      # Vitest
npm run format:check          # Prettier
npm run build                 # Vite production build
npm run test:e2e              # Playwright: parity, interactions, routes, axe (needs a build)
```

Run the relevant checks after every meaningful change, inspect staged files
before committing, and update `docs/` at the end of each phase.
