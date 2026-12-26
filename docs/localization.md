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
  `validation`, `auth`, `pagination`, `passwords`, `web` (Blade shell
  noscript), and per area `institutes`, `instructors`, `guardians`,
  `academics`, `content_staff`, `curriculum`, `content`, `media`, `learning`,
  `assessment` and `analytics`.
- `tests/Feature/Localization/TranslationParityTest.php` requires identical key
  sets in `bn` and `en` and a message for every `ApiErrorCode` in both locales.

## Web client (Vue)

- `vue-i18n` in Composition mode. Messages are split by namespace:
  `locales/{bn,en}/common.json` (app, a11y, theme, language, stores, social,
  notFound, errors), `home.json`, `auth.json`, `meta.json`, `panel.json`,
  `applications.json`, `admin.json`, `institute.json`, (Phase 1D-B)
  `instructors.json`, (Phase 1D-C) `guardians.json`, (Phase 1D-D)
  `features.json` (feature names, feature control, paused notices, Instructor
  permissions and delegated tools), (Phase 2) `academics.json`, (Phase 3)
  `studio.json`, `curriculum.json`, `authoring.json`, `lessons.json` and
  `staff.json`, (Phase 4) `learning.json` and `slides.json`, and (Phase 5)
  `insights.json` and `assessments.json`, all registered by glob. Backend instructor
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

## Phase 3 (implemented)

- **Namespaces.** New interface namespaces in `locales/{bn,en}/`: `studio`
  (shared studio chrome: statuses, workflow, history, problems, errors),
  `curriculum` (curriculum pages, outline and concept editors, section terms),
  `authoring` (lesson list, editor, blocks, media picker and uploader),
  `lessons` (the delivered lesson and the institute library) and `staff`
  (content-staff accounts); `features.json` gains `content_library`. Backend
  messages: `lang/{bn,en}/curriculum.php`, `content.php`, `media.php` and
  `content_staff.php` (field names and validation messages), and the 20 new
  error codes in `api.php`. Staff wording uses আপনি.
- **Glob registration (D-144).** `i18n/index.ts` registers every
  `locales/<locale>/*.json` file by glob (`import.meta.glob`), so a new
  namespace needs no edit to a shared file. The parity tests still require
  every English key to exist in Bangla with identical placeholders.
- **Content translations.** Curriculum and lesson text is stored in
  per-aggregate translation tables keyed by `(parent_id, locale)` (textbook,
  chapter and topic titles, concept names and descriptions, lesson titles and
  summaries, block bodies). Business records are never duplicated per language.
  Bangla is required at submit and is the fallback. English is all-or-nothing
  per version: once any English exists, everything Bangla requires needs
  English too, including English narration for every audio block (D-137).
- **Delivery language.** The library and the preview deliver a lesson in the
  request language only when the version is complete in it, otherwise in
  Bangla, and the curriculum tree resolves its language independently. Author
  text carries its own `lang` (the lesson article, curriculum titles, concept
  names, lesson titles in the library); interface labels inside the lesson and
  the tree (kind, "Chapter 4", "Example", "Answer", tab names, "Transcript")
  keep the interface language, so a screen reader reads each part in its own
  language. A notice explains when a lesson is shown in another language than
  the interface.
- **Plain text.** Author text is plain text only and is cleaned before storage
  and before validation: NFC, CRLF → LF, control characters (except LF) and
  bidi embedding, override and isolate controls removed, trimmed. Bengali
  digits are accepted in page numbers, levels and exercise labels and stored as
  Latin digits; exercise labels keep their own script otherwise.
- Staff views always return both languages (`{bn, en}`) so authors see what
  is missing.

## Phase 4 (implemented)

- **Namespaces.** Two new interface namespaces in `locales/{bn,en}/`, both
  registered by glob:
  - `learning` (`learning.json`): everything the child and the guardian read
    in the learner area — `nav`, `home`, `subject`, `launch`, `player`,
    `check`, `games`, `feedback`, `celebrate`, `rewards`, `result`, `next`,
    `help`, `remediation`, `progress`, `states`, `stateHelp`, `workspace`,
    `guardian` and `errors`. English is complete (`messages.spec.ts` requires
    identical key sets).
  - `slides` (`slides.json`): the tone-neutral player and deck strings
    (`controls`, `status`, `deck`) shared by the learner player, the Studio
    preview and the library's static deck. Learner-only texts of the player
    (the start card, the end card's questions button) stay in `learning.json`
    and are passed to `SlidePlayer` as `labels`.
  - Additions elsewhere: `authoring.json` (`checks.*`, `slides.*`, the
    reviewer checklist `preview.checklist.*`, Lottie uploader texts),
    `studio.json` (the new check and slide problem codes), `lessons.json`
    (preview labels for questions with answers and "play as slides"),
    `features.json` (`learning`: "শেখা ও অগ্রগতি" / "Learning and progress"),
    and `guardians.json` (the "not available yet" note for the child page was
    removed). Backend: `lang/{bn,en}/learning.php` (field names and learner
    validation messages such as "Write a whole number, like 12." and "Use
    every card once."), the nine learner error codes in `api.php` (written
    with তুমি), the 22 Lottie refusal reasons in `media.php` (`lottie.*`, with
    `invalid_file` reworded to name Lottie) and the slide and question
    messages in `content.php`.
- **Learner tone.** Child-facing copy uses তুমি, guardian copy আপনি, staff
  copy আপনি; the shared `slides` strings avoid addressing anyone (plain nouns
  such as "বিরতি" / "Pause", "পরের স্লাইড" / "Next slide"). Copy never scolds and
  never compares: a wrong answer reads "এখনো হয়নি — চলো কারণটা দেখি" /
  "Not yet — let's see why", a weak concept is "আরেকটু সাহায্য লাগবে" / "Needs
  a little help", a failed probe "আরেকটু অনুশীলন দরকার" / "Needs a little more
  practice", and nothing says right-answer words after a mistake. The word-list
  test `i18n/__tests__/learning-tone.spec.ts` checks every string value of the
  `learning` and `slides` namespaces and fails on words such as wrong,
  incorrect, fail, bad, lazy, careless, stupid, lost, rank, leaderboard and
  beat in English, and "ভুল করেছ", "পারোনি", "খারাপ", "ব্যর্থ", "অলস", "বোকা",
  "হারিয়েছ", "র‍্যাংক", "মেধাক্রম", "প্রথম হয়েছ" in Bangla. Concept states are
  shown as text with dots (not stars, which mean rewards only), and correctness
  always as icon plus text, never colour alone.
- **Error wording.** i18n keys never contain dots, so the nine learner error
  codes map to camelCase keys under `learning.errors` through the allow-list
  `LEARNING_ERROR_KEYS` (`resources/js/utils/learning.ts`), with a generic
  fallback. Refusals only a stale screen can meet reload the run and show a
  gentle `role="status"` note rather than an alert.
- **Bengali digits.** Numbers the child sees follow the interface language
  through `useLocaleFormat` (question counters "প্রশ্ন ১ / ৩", star counts
  "+১ তারা!", streak lengths, guardian figures, order-game positions), and
  dates through `useDateFormat` in Asia/Dhaka. The number game accepts Bengali
  or Latin digits (`inputmode="numeric"`) and shows what was typed in the
  interface language's digits; the server normalises with
  `BengaliDigits::toLatin` before grading, so "১২" and "12" are the same
  answer. The subject page's textbook page search accepts Bengali digits as in
  Phase 3. Bangla server messages keep Bengali digits in placeholders (Phase
  1C).
- **Friday rest day.** The streak's rest weekday is configuration
  (`vth.learning.streak_rest_weekdays`, default `[5]` = Friday), so no string
  names Friday: the day strip labels each of the last seven days with the
  localised short weekday (`Intl.DateTimeFormat`, `bn-BD` / `en-BD`), marks a
  rest day without study as "বিশ্রাম" / "Rest day", and explains
  "বিশ্রামের দিনে না শিখলেও ধারা থামে না" / "On a rest day your run of days
  keeps going". A broken streak is never announced as lost; the page says only
  "আজ থেকে নতুন করে শুরু করো" / "Start a new run of days today".
- **Author content in slides and questions.** Question texts, slide alt texts,
  captions and transcripts follow the Phase 3 rules (Bangla required, English
  all-or-nothing per version, D-137 and D-187). A slide's picture is per
  language, so a picture with Bangla text is never shown as English; a
  delivered deck is entirely in the resolved language, and author text keeps
  its own `lang` inside the player while controls keep the interface
  language.
- **PowerPoint import (O-10).** A `.pptx` slide's speaker notes pre-fill its
  Bangla caption (≤ 250 characters, editable; the author adds English
  separately). Text or notes in a legacy Bijoy font (SutonnyMJ, any *MJ font)
  are warned about before anything is uploaded, because Bijoy-encoded text is
  not Unicode Bangla and would read as Latin letters; unembedded Unicode
  Bangla typefaces are drawn with Hind Siliguri. The importer's messages
  live in `authoring.json` in both languages. Since O-16 the Studio's only
  PowerPoint path is the scene importer: it reads no speaker notes into a
  caption or description, and it words Bijoy text as the `legacy_font` note
  (`authoring.scene.notes.legacy_font`, both languages); that slide is
  described as "স্লাইড N" / "Slide N" instead of with unreadable text.

## Phase 5 (implemented)

- **Namespaces.** Two new staff namespaces in `locales/{bn,en}/`, registered
  by glob and written with আপনি:
  - `insights` (`insights.json`): the teacher's class and child insights
    (`class.*`, `student.*`), the notice that only the teacher's own class is
    shown and every view is recorded, the Institute Admin overview
    (`overview.*`) and check oversight (`oversight.*`), with the suppression
    legends that name the server's `min_group_size` and the stuck-spot text
    that names `stuck_spot_min_students` (placeholders, never fixed numbers).
  - `assessments` (`assessments.json`): the bank, builder, lifecycle, print
    pages, results and paper mark entry. The builder hints "শিক্ষার্থীর নাম
    লিখবেন না" under the title.
  - Additions elsewhere: `learning.json` (practice offers, mistakes on the
    subject page, the child's class checks and `AttemptPlayer`, all with তুমি),
    `guardians.json` (`guardians.weekly.*`, the weekly summary with আপনি,
    including `notStarted` for an institute where learning was never switched
    on; the paused-learning note is the learning card's alone), `features.json`
    (`class_insights` and `assessments` names), `curriculum.json` and
    `authoring.json` (the catalogue editor, link pickers, practice and
    question-set editors), `lessons.json` (the two new kind labels), and
    `studio.json` (the new problem codes). Backend: `lang/{bn,en}/assessment.php`,
    `analytics.php` and `learning.php` (field names and validation messages,
    for example `assessment.validation.title_names_child`, which never repeats
    the name) and the ten new error codes in `api.php` (child-facing ones with
    তুমি, staff-facing ones with আপনি).
- **Tone.** The child's practice and class-check copy stays inside the Phase 4
  learner tone test (`learning-tone.spec.ts`). The new
  `i18n/__tests__/phase5-tone.spec.ts` checks every string of `insights`,
  `assessments` and `guardians.weekly` in both languages and fails on ranking
  and comparison words ("প্রথম হয়েছে", "সবচেয়ে ভালো", "মেধাক্রম", "গড়" as a
  word, rank, best, worst, average, percentile, behind), blame words ("দুর্বল
  ছাত্র", "অলস", lazy, failed) and on তুমি / তোমার in staff and guardian copy.
  Children and guardians see a mistake only by its reviewed `learner_title`
  (worded as a skill to practise) and, for guardians, the `guardian_tip`; staff
  titles and teacher tips never reach them. "আজকের অনুশীলন হয়ে গেছে — কাল
  আবার দেখব" and "আজ অনেক অনুশীলন হলো!" turn practice limits into
  encouragement.
- **Option letters.** Paper checks label options with the Latin letters A–D in
  both languages (the authored option order), on the printed paper, the answer
  key and the mark entry form, because the printed sheet and the phone must
  agree whatever the teacher's interface language. Numbers keep Bengali digits
  in Bangla; mark entry accepts Bengali or Latin digits.
- **Dates and weeks.** The guardian week runs Saturday–Friday in Asia/Dhaka;
  weekday names come from `Intl.DateTimeFormat` (`bn-BD` / `en-BD`), and
  `data_since` reads "তথ্য {date} থেকে" / "Data from {date}".

## Known limitations

- The Bangla validation, API and sign-in wording (Phases 1A and 1C) needs
  review by the project owner.
