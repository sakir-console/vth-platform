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

- `vue-i18n` in Composition mode. Messages are split by namespace:
  `locales/{bn,en}/common.json` (app, a11y, theme, language, stores, social,
  notFound, errors), `home.json`, `auth.json`, `meta.json`, `panel.json`,
  `applications.json`, `admin.json`, `institute.json`, (Phase 1D-B)
  `instructors.json`, (Phase 1D-C) `guardians.json` and (Phase 1D-D)
  `features.json` (feature names, feature control, paused notices, Instructor
  permissions and delegated tools). Backend instructor
  and guardian messages live in `lang/{bn,en}/instructors.php` and
  `lang/{bn,en}/guardians.php`. The student panel addresses the child
  informally (তুমি); guardian and admin pages use আপনি.
- Bangla is the complete source of keys; other locales may temporarily miss
  keys, which fall back to Bangla (O-1). Tests forbid English keys that do not
  exist in Bangla and require identical placeholders in both languages.
- Keys are stable, dotted and semantic (`home.faq.items.weakInternet.answer`,
  `auth.otp.digitLabels.3`). Never hard-code visible text, `aria-label`s,
  titles or alt text in components; rich text uses `<i18n-t>` slots rather
  than HTML in messages.
- The display language is stored in `localStorage` under `vth-locale` (a
  non-sensitive preference) until accounts store it server-side (Phase 1C).
- `applyLocale()` updates both vue-i18n and `<html lang>` so assistive
  technology pronounces content correctly.
- The API client sends the current locale as `Accept-Language`, so server
  messages match the interface language.

## Phase 1B (implemented)

- All homepage and login copy lives in `home.*` and `auth.*`. The Bangla text
  was verified verbatim against the approved HTML and scripts (498 strings;
  only new-by-design strings differ, such as the not-found page, the language
  switch, "coming soon" labels and the pending sign-in notice).
- English is a complete draft written from the approved Bangla for the owner's
  review; any key later removed from English falls back to Bangla.
- Numbers use `useLocaleFormat` (`Intl.NumberFormat` with `bn-BD` / `en-BD`):
  prices (৳১,১৮৮ / ৳1,188), stat counters, question counters, the footer year.
  Clock-style strings (19:45) localize their digits.
- Bengali digit input (phone number, OTP) is normalised to Latin digits before
  validation and displayed in the interface language's digits.
- The language switch (header and login top bar) updates `<html lang>`, the
  document title, description and Open Graph tags; the choice persists in
  `vth-locale`.
- Server-rendered metadata (`lang/{locale}/web.php` → `meta`) must equal the
  client metadata (`locales/{locale}/meta.json`); `MetadataParityTest` enforces it.

## Phase 1C (implemented)

- API JSON is sent with unescaped Unicode (`EncodeUnescapedUnicode` on the
  `api` group and in the error renderer), so Bangla is UTF-8, not `\uXXXX`.
- Bangla messages render numbers with Bengali digits: numeric placeholders
  through `LocalizedDigitsTranslator`, and finished validation messages
  through `LocalizedDigitsValidator` (the validator substitutes `:min` itself).
  English keeps Latin digits; values such as `retry_after` stay numeric.
- A signed-in account's stored `locale` wins over `Accept-Language`
  (`account.locale` middleware). The web app adopts it from `/api/v1/me` and
  saves language switches with `PATCH /api/v1/me/preferences`.
- New stable error codes (`auth.invalid_credentials`, `auth.too_many_attempts`,
  `auth.account_pending`, `auth.account_suspended`,
  `auth.temporary_password_expired`, `auth.password_change_required`,
  `auth.current_password_incorrect`, `auth.token_required`,
  `auth.session_required`) have Bangla and English messages in
  `lang/*/api.php`; field labels and password-rule messages are in
  `lang/*/auth.php`. Clients branch on the code, never on the message.
- All sign-in, account, password-guidance and recovery text is in
  `locales/{bn,en}/auth.json`; the OTP-era keys were removed.

## Phase 2 (implemented)

- All academic interface text is in `locales/{bn,en}/academics.json`
  (sessions, classes, sections, subjects, rosters, enrolment, assignments, the
  instructor class list and the student/child card). Bangla is the default.
- The 17 Phase 2 error codes have Bangla and English messages in
  `lang/*/api.php`; academic field names for validation messages are in
  `lang/{bn,en}/academics.php`.
- **i18n keys never contain dots.** `vue-i18n` resolves a key by splitting it
  on dots, so a literal key such as `"enrollment.current_elsewhere"` is
  unreachable and renders as the raw key. Error and conflict codes are
  therefore mapped to camelCase message keys through an explicit allow-list
  with a generic fallback, so an unknown code from the API still reads as a
  sentence (session activation conflicts).
- Roll numbers accept Bengali digits and are normalized to ASCII before
  validation (as phone numbers are); they are stored and displayed as strings
  with `dir="ltr"` so leading zeros and ordering are preserved.
- Institute-provided names (session names, section names) are shown as typed,
  in either script. Catalog names (levels, subjects) carry a Bangla name and an
  optional English name and follow the interface language through
  `localizedName`.
- The placeholder note "Class, lessons and progress are not available on VTH
  yet." was removed from the child page and narrowed to lessons and progress on
  the student page, now that the class is real.

## Content translations (Phase 3 direction)

Curriculum, lesson content and questions get per-aggregate translation tables
keyed by `(parent_id, locale)` with Bangla required and used as the fallback.
Business records are never duplicated per language.

## Known limitations

- The Bangla validation, API and sign-in wording (Phases 1A and 1C) needs
  review by the project owner.
