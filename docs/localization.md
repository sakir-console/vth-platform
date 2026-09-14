# Localization

Bangla is the default and fallback language. English is the secondary
language. The structure supports adding further languages.

## Supported locales

Defined once for the backend in `config/vth.php` and mirrored for the web
client in `resources/js/i18n/index.ts` (`SUPPORTED_LOCALES`). Adding a
language means adding it in both places plus its translation files.

## Backend (Laravel)

- `APP_LOCALE=bn`, `APP_FALLBACK_LOCALE=bn`.
- `App\Http\Middleware\SetRequestLocale` runs globally but acts only on `/api`:
  it negotiates `Accept-Language`, calls `App::setLocale()`, and adds
  `Content-Language` and `Vary: Accept-Language`. Web requests keep Bangla so
  the SPA shell is never switched by a browser setting.
- Files: `lang/bn/*.php` and `lang/en/*.php` — `api` (error envelope messages),
  `validation`, `auth`, `pagination`, `passwords`, `web` (Blade shell noscript).
- `tests/Feature/Localization/TranslationParityTest.php` requires identical key
  sets in `bn` and `en` and a message for every `ApiErrorCode` in both locales.

## Web client (Vue)

- `vue-i18n` in Composition mode. `bn.json` is the complete source of keys;
  other locales may temporarily miss keys, which fall back to Bangla
  (O-1 decision). Tests forbid English keys that do not exist in Bangla.
- Keys are stable, dotted and grouped by feature: `app.*`, `language.*`,
  `foundation.*`, `notFound.*`, `errors.*`. Never hard-code visible text,
  `aria-label`s or titles in components.
- The display language is stored in `localStorage` under `vth-locale` (a
  non-sensitive preference) until accounts store it server-side (Phase 1C).
- `applyLocale()` updates both vue-i18n and `<html lang>` so assistive
  technology pronounces content correctly.
- The API client sends the current locale as `Accept-Language`, so server
  messages match the interface language.

## Phase 1B additions (planned)

- Homepage and login copy move into `home.*` and `auth.*` keys, with Bangla
  taken verbatim from the approved static design.
- English drafts are written from the approved Bangla copy and reviewed; until
  reviewed, missing English keys fall back to Bangla. No placeholder text.
- Numbers and prices are formatted per locale with `Intl.NumberFormat`
  (Bengali digits in `bn`).

## Content translations (Phase 3 direction)

Curriculum, lesson content and questions get per-aggregate translation tables
keyed by `(parent_id, locale)` with Bangla required and used as the fallback.
Business records are never duplicated per language.

## Known limitations

- Placeholder values inside Laravel validation messages (for example `:max`)
  are rendered with Latin digits. Localized digit rendering for server
  messages will be addressed when user-facing forms arrive (Phase 1C).
- The Bangla validation and API wording was drafted during Phase 1A and needs
  review by the project owner.
