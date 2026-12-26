# Handoff

Short orientation for the next session. Details live in the linked documents;
this file does not repeat them. It contains no secrets.

## Project

- Project: `D:\VTH-Platform` — Laravel 13 REST API + Vue 3 (TypeScript) SPA.
- Read-only design reference: `D:\VTH-Frontend` (never modify; 19 files).
  Parity uses its in-repo copy `tests/e2e/parity/reference/`, which carries the
  owner-approved wording (2026-10-07), credit strip and transparent logo
  (2026-10-27).
- Agent rules: [`CLAUDE.md`](../CLAUDE.md) (identical to `AGENTS.md`).

## Status

- Accepted: Phase 1A (foundation), 1B (design migration), 1C (password
  authentication), 1D-A (Global Admin, institute registration and approval,
  both admin panels), 1D-B (instructor onboarding and panel), 1D-C
  (guardian-led enrolment and student/guardian panels), **1D-D** (institute
  feature control and Instructor delegation) and **1E** (five-panel usability).
  Do not start the next phase until the owner approves it.
- **Built, awaiting the owner: Phases 2, 3, 4 (with the O-10 PowerPoint
  import) and 5.** Everything is committed (HEAD `9df78f6`, 2026-10-06); the
  working tree holds only a cosmetic edit of the three Phase 5 browser specs
  (`mistakes-1/2/3-*.spec.ts`: the index title inlined into `writeIndex`).
  Phase 6 is not started and must not be until the owner approves Phase 5 and
  briefs Phase 6.

  | Phase | Commits | Migrations | On `vth_platform` | Waiting for |
  | --- | --- | --- | --- | --- |
  | 2 — academic structure and assignments | `fcbe168` … `81ee3f8` | 13 | **ran as batch 6** (owner approval, fresh backup, verified read-only) | the owner's manual testing and acceptance |
  | 3 — curriculum and content | `a359b76`, `8837e89`, `9ef97bf` | 24 | **ran as batch 7** (checkpoint 1, 2026-10-06: owner approval, fresh backup, verified read-only) | approval (D-121…D-148) |
  | 4 — learning, gamified slides and rewards | `2ee4f67`, `7f6fb98`, `e534302` (O-10), PowerPoint → player proof in `9df78f6` | 27 | **ran as batch 8** (checkpoint 2, 2026-10-06: owner approval, fresh backup, verified read-only) | approval (D-149…D-198); `learning` stays off until checkpoint 3 and the erasure gate |
  | 5 — assessment and analytics | `b959036`, `2b9350b` (O-12 erasure), `9df78f6` (review fixes) | 18 | **ran as batch 9** (checkpoint 3, 2026-10-06: owner approval, fresh backup, verified read-only) | approval (D-199…D-235, R1–R11); features stay off until the pilot rollout and the erasure gate |

  The three checkpoints ran on 2026-10-06, back to back and in order
  (Phase 3 → 4 → 5, each with its own fresh owner backup, `--pretend`
  review, approval and read-only verification): 40 → 64 → 91 → **109 run, 0
  pending**, catalog 5/38/38 → 7/48/52 → 7/49/53 → **7/54/58**. The
  `vth_platform` schema is now identical to `vth_platform_test`
  (`database-safety.md`, "Current state"). `learning`, `class_insights` and
  `assessments` stay off until the pilot rollout.
- **Phase 5 — assessment and analytics: built and reviewed (`b959036`, the
  O-12 erasure `2b9350b`, and the review fixes `9df78f6`), migrated on
  `vth_platform` (batch 9), awaiting the owner's approval.** The platform remembers the kind of mistake
  (a reviewed misconception catalogue per curriculum version, wrong options
  and numbers linked to it, append-only observations from evidence answers,
  "keeps coming back" = two days and two questions), offers five minutes of
  targeted practice (content kind `practice`, played as a Phase 4 run), lets
  the assigned teacher see class insights and run class checks in the app or
  on paper with mark entry on one phone (question sets from the bank; results
  per question, letter and child in roll order; assessments never write
  learner state), gives Institute Admins suppressed aggregates (k = 5) and
  check oversight, and gives guardians a weekly summary. New `Assessment` and
  `Analytics` modules, Curriculum, Content and Learning additions; features
  `class_insights` and `assessments` **off by default** (O-11: one pilot
  institute); 5 permissions (catalog 7/54/58); 26 endpoints, 10 error codes,
  14 new pages. Child-level staff data is served to signed-in browsers only,
  audited fail-closed, named by enrolment id and never ranked. Owner decision
  **O-12** is built: `vth:learning:erase-departed` (daily) erases a child's
  learning and assessment history one year after the child left the institute.
  Decisions D-199…D-235 (provisional) and O-11…O-14 in `decisions.md`; 18
  migrations, run on `vth_platform` as batch 9 after the Phase 3 and Phase 4
  checkpoints (`database-safety.md`, "The Phase 5 run on `vth_platform`
  (batch 9)"). Details in `architecture.md` "Assessment and
  analytics (Phase 5)" and `api-conventions.md` "Endpoints (Phase 5)".
  Review fixes: a feature never switched on at an institute is no longer
  announced as "paused" (`never_enabled_features` in `/me`, `never_enabled`
  on the institute's features, `learning_started` in the guardian week); the
  account page names the paused feature from the refused page's own
  permission; the class-check player keeps keyboard focus through answer,
  confirm and save; the oversight legend and the stuck-spot text name the
  configured thresholds the server sends.
- **Phase 4 — learning, gamified slides and rewards: built and reviewed
  (`2ee4f67`, review fixes `7f6fb98`), migrated on `vth_platform` (batch 8),
  awaiting the owner's approval.** Students learn their own class's placed lessons
  as slides that play by themselves or at the child's pace (pre-made picture,
  Lottie and PDF-converted decks, or decks generated from the blocks), answer
  server-graded mini-games (`choice`, `number`, `match`, `order`, `blank`),
  get "I didn't understand" and a simpler explanation after a mistake, build
  mastery from append-only evidence (later-day confirmation), get next-day
  refreshers and an offered foundation walk, and earn stars, 11 badges and a
  day streak with a Friday rest day. Guardians get one simple card; staff see
  no learner data; there is no leaderboard. New `Learning` module, Content
  additions (check questions, slides, Lottie media with a strict validator),
  feature `learning` **off by default**, permission `institute.learning.use`,
  16 learner endpoints (L1–L16), 9 error codes, 7 learner pages, and the two
  owner-approved packages `lottie-web` 5.13.0 (light build, lazy) and
  `pdfjs-dist` 6.3.289 (Studio only, lazy). Decisions D-149…D-198
  (D-177…D-184 are owner decisions). 27 migrations, run on `vth_platform` as
  batch 8 after the Phase 3 checkpoint (`database-safety.md`, "The Phase 4
  run on `vth_platform` (batch 8)"). Details in `architecture.md` "Learning,
  gamified slides and rewards (Phase 4)".
- Phase 4 addition, owner decision **O-10** (`e534302`; the student-player
  proof below is in `9df78f6`):
  direct PowerPoint (`.pptx`) upload in the Studio, converted in the
  author's browser into picture slides (`PptxDeckImporter.vue`, removed by
  O-16 when the scene importer replaced it; `pptxDeck.ts`, `pptxPackage.ts`
  and the shared `zipReader.ts` live on), with the two
  owner-approved packages `@aiden0z/pptx-renderer` 1.3.0 and
  `html-to-image` 1.11.13 (Studio-only lazy chunks, exact pins). Speaker
  notes pre-fill each slide's Bangla caption (picture importer only; the O-16
  scene importer reads no speaker notes and words Bijoy text as the
  `legacy_font` note); Bijoy (*MJ) text and notes
  are warned about before upload; unembedded Unicode Bangla typefaces map
  to Hind Siliguri; `.ppt` is refused; external links and pictures are
  stripped before rendering. The fixture is
  `tests/Fixtures/pptx/bangla-notes.pptx`, written by
  `node scripts/make-pptx-fixture.mjs` (byte-identical on every run).
  The same change fixed seven review items (Bangla digits on badge medals,
  the match table's type size, subject-card buttons on the card bottom, a
  Latin font for Latin letters in lesson text so "I" is not a danda, the
  refresher line, the checklist ticks, and "এখনো" in learner copy).
  No migration. Details in `architecture.md` and `decisions.md` (O-10).
  Owner follow-up (2026-09-30), closed: `decks.spec.ts` now takes the same
  `.pptx` through the Studio importer as the simpler-words deck with an MP3
  narration on slide 1, the author submits, the reviewer (a different
  account) plays it and publishes, and a Class 3 student of a fresh institute
  with learning on plays that deck by itself (narration, then it advances)
  and by hand (next, back, pause), with the speaker notes as captions and the
  converted pictures streamed through the run (screenshots 11–12,
  `student-plays-pptx-autoplay` / `-manual`). Player fix found on the way:
  the hidden look-ahead `<img class="slide-lookahead">` was shown because the
  base `img { display: block }` beat `[hidden]` (`slides.css`).
- **Phase 3 — curriculum and content: implemented (`a359b76`, review fixes
  `8837e89`, visual polish `9ef97bf`), migrated on `vth_platform` (batch 7),
  awaiting the owner's approval.**
  Started on the owner's instruction of 2026-09-26, which waived Phase 2
  acceptance as a precondition (D-121). Content-staff accounts
  (`content_author`, `content_reviewer`) created by a Global Admin; curricula
  per catalog offering with versioned outlines, textbook exercises, a concept
  registry and prerequisites; lessons and refreshers with five variants and
  seven block types; four-eyes review with frozen hashes; a private media
  library (images re-encoded to WebP, MP3 frames only); the institute library
  for Institute Admins and instructors (feature `content_library`); staff
  coverage. New `Curriculum` and `Content` modules; decisions D-121…D-148;
  24 migrations, run on `vth_platform` as batch 7 (see `database-safety.md`,
  "The Phase 3 run on `vth_platform` (batch 7)"). Details in
  `architecture.md` "Curriculum and content (Phase 3)".
- Phase 3 review fixes (after `a359b76`): plain-text fields cleaned before
  validation (no empty reasons, messages, labels or editions; 422 instead of a
  database error), non-empty event messages enforced by CHECK, locking reads
  for rows a writer may see changed after its snapshot (current curriculum
  version, open lesson version, registry keys, institute-side records of a
  staff grant), a named lock serialising media reservations, batched library
  and coverage reads, and in the studio: nested dialog forms no longer save
  the document, a guard when opening another version with unsaved changes,
  field errors that follow their block or row, `lang` only on author text,
  keyboard focus kept after moves and removals, and a history that refreshes
  after a transition.
- **Phase 2 — academic structure and assignments: code complete, awaiting the
  owner's manual testing.** Academic sessions
  (draft → active → closed, one active per institute), classes, sections and
  subjects from a platform catalog, student enrolments with optional roll
  numbers, planned enrolments and assignments prepared inside a draft session,
  atomic activation with actionable conflicts, instructor subject assignments
  and rosters, and the student's and child's own class card. New `Academic`
  module; `academics` feature enabled by default. Decisions D-102…D-120.
  The 13 Phase 2 migrations **ran on `vth_platform` as batch 6** after owner
  approval and a fresh backup, and were verified read-only (see
  `database-safety.md`). Phase 2 acceptance waits for the owner's manual
  testing.
- **Phase 1D-C** (guardian registration and guardian-led
  enrolment, Institute Admin approval creating a passwordless student with a
  verified primary guardian link, one-time first password by the applying
  guardian, guardian link requests, invitations and decisions, institute-managed
  student and guardian accounts, strict student temporary-password reissue,
  guardian and student panels). The five Phase 1D-C migrations ran on
  `vth_platform` after owner approval and backup (batch 4, verified).
- Post-test correction (no migration): on the Institute Admin members list,
  active Student rows show "অভিভাবক যুক্ত করুন" / "Add guardian" without
  verified guardians and "আরেকজন অভিভাবক যুক্ত করুন" / "Add another guardian"
  with them, beside "যাচাই করা অভিভাবক: n" / "Verified guardians: n".
  `GET /institutes/{institute}/memberships` adds `verified_guardians` to
  Student rows (verified links of this institute only) solely for viewers
  holding `institute.guardian_links.view`; the link still needs
  `institute.guardian_accounts.create` and the add-guardian API re-checks
  everything.
- Members-list follow-up (no migration): the count is now a "অভিভাবক দেখুন (n)"
  / "View guardians (n)" button (shown whenever the server sends the count)
  opening an accessible modal (`StudentGuardiansDialog`: focus trap, Escape,
  focus return; loading, empty, error and retry states) with each verified
  guardian's name, relationship, primary badge and masked mobile number.
  Data comes from the new `GET /institutes/{institute}/memberships/{membership}/guardians`
  (`institute.guardian_links.view`; Student members of this institute only,
  else 404; verified links only; no notes or reasons; `no-store`). The
  existing guardian-links list was not reused because it returns internal
  notes and has no per-student filter.
- **Phase 1D-D** (institute feature control and Instructor permission
  delegation, option A) is accepted after owner manual testing; its three
  migrations ran on `vth_platform` as batch 5 (verified). See `architecture.md`
  "Feature control and Instructor delegation" and D-093…D-101.
- **Phase 1E (five-panel usability; implemented, awaiting owner acceptance;
  no migration, no backend change)**:
  - Route-scoped loading: `useLoader` aborts superseded requests and ignores
    late answers, errors and loading changes; `useRouteScope` keys each page
    to its institute, application, membership or student identifiers, clears
    the previous record and page state at once, and action results are
    applied only if the record is unchanged. Account-creation forms clear
    drafts and temporary passwords when the institute or student changes.
  - Refused pages: the guard refreshes `/me` once, then stores an
    allow-listed reason (`feature_disabled` naming the feature that gates the
    page's own permission (Phase 5 review; it named one only when exactly one
    feature was off), `membership_inactive`, `permission_denied`, `unknown`) shown on
    `/account` and cleared when that page is left. `/account` stays the
    post-login landing page.
  - `LoadState` actions by failure: retry only for network, 408, 429 and 5xx;
    403/404 explain and link to the account (and refresh `/me`); 401/419 link
    to sign-in.
  - Sign-out goes to `/login` from student and guardian pages and
    `/staff/login` from staff pages (route `meta.audience`); the account page
    decides from the account's workspaces, captured before signing out.
  - Focus moves to the labelled `main` after navigation between pages (not on
    first load, query changes or with an open dialog). Under 640px the header
    workspaces sit behind a disclosure button (Escape returns focus); section
    links take one scrollable row; overflowing tables become focusable regions
    named by their caption. Measured at 375px before the change: header 390px,
    content starting at 685px for a multi-role account.
  - The header labels the Institute Admin panel "{name} — প্রতিষ্ঠান"; the
    applicant lists and the instructor and student panels link back to the
    account.
- Git: branch `main`. Phase 1D-C commits: `0f46f32` (API), `d4b5d25` (tests),
  `4a6b1df` (error-code fix), `9c53327` (pages), `f284ce4` (page and browser
  tests), `68f1244` and `47831b4` (docs), `4c59d7f` (migration record),
  `f5cf720` and `3c01a20` (members-list follow-ups). Phase 1D-D: `2cff627`
  (effective permissions), `1661323` (feature control, applicant gates,
  delegation API), `0641b61` (Vue screens, `paused_permissions`, SHA-256
  revision), `4b57c47` (docs), `1248762` (migration record). Phase 1E: one
  commit after `1248762` (see `git log`).
- Git history must not be rewritten, squashed or amended.

## User manual (Help, 2026-10-08)

- Owner request: a web-page user manual with screenshots, in Bangla and
  English. Standalone task (not Phase 6); the homepage, the parity reference
  and `vth_platform` are untouched. Built, reviewed and committed on
  2026-10-08; the guide wording waits for the owner's review. Details: `docs/architecture.md`,
  "Help (user manual)".
- `/help` and seven guides at `/help/<role>` (start, guardian, student,
  instructor, institute-admin, content, global-admin), linked from the sign-in
  pages ("সহায়তা নিন") and the panel header ("সাহায্য"). 53 screenshot ids ×
  bn/en in `public/help-shots/`, 23 of them also as phone captures (every
  start, guardian and student screenshot, and `instructor-paper-marks`), from
  an invented example world on `vth_platform_test`
  (`npm run help:screenshots`).
- Review pass (2026-10-08): guide text corrected against the code (feature
  status: learning, class insights and class checks are off at every
  institute until a Global Admin switches them on, starting with one pilot
  institute; the phone-only headset button; signing in on a phone through ☰;
  no reset for a forgotten password; alt texts that described cut-off
  parts), every mobile number and EIIN blanked on screen before capture with a
  failing check, sign-in screens captured as their form side only, phone
  captures planned for the start, guardian and student guides, `/help/<Role>`
  matched case-sensitively, a malformed `#hash` no longer breaks a guide, and
  Pest rows for the help routes.
- Final capture (2026-10-08, after the review pass, on a freshly migrated
  `vth_platform_test`): 57/57 capture tests, 152 files (53 ids × bn/en +
  23 phone ids × bn/en), about 5.6 MB, largest 94 KB; every mobile number
  and EIIN blanked. Rebuild after every capture (`npm run build`): the
  manifest's image sizes are bundled into the Help page.
- Checks on the final state: Pest 2983/2983 (`vth_platform_test`), Vitest
  1073/1073, Playwright e2e 88/88 (24 Help tests) and parity 34/34 (homepage
  unchanged), build, typecheck, Prettier and Pint clean. Looked at on a 375 px
  phone: the guides load the phone captures and do not scroll sideways.
- Open for the owner: the guide wording (written from the verified research;
  wording is the owner's call), the shell texts in `help.json` and the meta
  title "সাহায্য ও নির্দেশিকা — ভিটিএইচ". Six screenshots show the nearest
  real view rather than an exact one (`institute-features`,
  `content-slide-import`, `institute-enrolments`, `instructor-paper-marks`,
  `admin-features`, `instructor-check-builder`). The 30 ids of the staff
  guides have no phone capture; on a phone readers use "পুরো ছবি". Copy issues
  seen in the app itself, not changed (owner's call): the institute
  overview's `institute.overview.later` line is out of date (the guide says
  so); the Bangla `learning.home.continue` "আবার শুরু করো" resumes a lesson;
  English "1 institutes found." and "1 explanations"; "+1 stars!"; the login
  placeholder example "s20260042" is not a possible username; the staff
  recovery text names a "VTH support team" that has no channel in the app.

## Homepage credit strip and transparent logo (2026-10-27); hero school name (2026-11-03)

- "How it works", step 4 (owner request, 2026-11-03): only its title changed,
  to "তবুও বুঝতে না পারলে, গোড়া থেকে শুরু।" (English draft: "Still stuck? Start
  from the basics."). Its text stays "সমস্যা এই পাঠে না-ও হতে পারে। …": the owner
  first sent a longer replacement text and then confirmed the old text stays.
- Hero title width (owner request, 2026-11-03): the new title wrapped to four
  lines on desktop (`max-width: 15ch`, and `ch` scales with the font, so a
  smaller font would not have helped). `.hero h1` is now `17.5ch` in the app
  and the reference, plus `2rem` at 340 px and below; details in
  `docs/design-migration.md`. English title: "Don't wait for a tutor, / Learn
  your own way" (my draft, chosen to fit the same box).
- Hero wording (owner request, 2026-11-03): the title is now
  "টিউটরের অপেক্ষা নয়, / শেখা হোক নিজের মতো", and the paragraph is the owner's new
  text (no price any more, so `home.hero.ledeCost` and the highlighted cost are
  gone), in both locales, the page title (`meta.home.title`, `lang/*/web.php`),
  the parity reference and the tests that check them. **Open for the owner:**
  the English wording is my draft (the owner gave only Bangla); the paragraph
  writes "VTH" in Latin letters as the owner typed it, while the rest of the
  site says "ভিটিএইচ"; `meta.home.description` (search-result text) still
  describes the old paragraph's second sentence.
- Hero picture (2026-11-03): the school name on the sign in
  `hero-student-app.jpg` was changed from "চিকলানতী" to "শৈলকুপা" at the owner's
  request (same file in `resources/images/originals/`, the parity reference
  and the regenerated derivatives; details in `docs/design-migration.md`).
  **Open for the owner:** two other homepage pictures,
  `students-school.jpg` and `study-group-textbook.jpg`, show the same school
  name in small, garbled letters on their building signs. They were not
  changed; say so if they should be.

- Transparent logo (owner request: "image has gray bg, I want transparent"):
  the original `vth-logo.png` had a checkerboard baked into its pixels. It was
  removed (details: `docs/design-migration.md`); the cleaned file replaces the
  original in `resources/images/originals/` and the parity reference, the
  derivatives were regenerated (smaller: the 240 px WebP went from 9.9 to
  6.5 KB). **Open for the owner:** on dark surfaces (the footer, the sign-in
  brand panel, the dark theme's header and panels) the logo's dark-purple parts
  (the right half of "ভিটিএইচ" and the tagline) are now hard to read, because the
  gray box used to sit behind them. Options: a white rounded plate behind the
  logo on dark surfaces, or a light variant of the logo. Not decided yet. The
  user manual's screenshots in `public/help-shots` still show the old gray box
  until they are captured again.

- Owner request: add "কারিগরি সহায়তায়: ডিপার্টমেন্ট অফ ইনফরমেশন এণ্ড কমিউনিকেশন ইন্জিনিয়ারিং, ডিআইইউ"
  and "পৃষ্ঠপোষকতায়: Consumers Association of Bangladesh (CAB)" to the
  homepage, with the two logos the owner supplied. The owner chose a slim strip
  below the download section, above the footer (homepage only; the footer,
  shared with the Help pages, is unchanged), and approved the same addition to
  the in-repo parity reference: an exception to CLAUDE.md rules 1 and 11, now
  written into them. `D:\VTH-Frontend` is untouched.
- App: `components/home/PartnersSection.vue`, `css/home/partners.css`,
  `home.partners.*` in `locales/{bn,en}/home.json`, the logos as
  `resources/images/originals/partner-{diu-ice,cab}.jpg` with derivatives from
  `scripts/images/build-derivatives.php` (96, 192 and 384 px, WebP and JPEG).
  Reference: the same section in `index.html`, `assets/css/partners.css` and
  `assets/img/partner-*`.
- For the owner to check: the English wording is a draft ("Technical support:"
  and "Under the patronage of:"; the owner gave only Bangla), and so are the
  logos' alt texts (`home.partners.*.logoAlt`). The Bangla lines are the
  owner's text verbatim, including its spelling ("এণ্ড", "ইন্জিনিয়ারিং").

## Interactive PowerPoint slides (owner decision O-16, 2026-11-03)

The owner asked for a one-button `.pptx` upload (no per-slide pictures,
captions or descriptions) and a student player that behaves like PowerPoint's
presentation mode for game-like decks. Decisions: O-16 and D-236…D-250
(`decisions.md`); design and format: `docs/interactive-slides.md`; how it fits:
`architecture.md` → "Interactive PowerPoint decks". **Built in the working
tree, not committed** (commit only when the owner asks); the owner approved
building it ("Yes, build it into the product") but has not seen the result.

- **Where:** converter `resources/js/components/authoring/slides/scene/`
  (author's browser, lazy), Studio `SceneDeckImporter.vue`,
  `SceneDeckStrip.vue`, `SceneRowEditor.vue`; player
  `resources/js/components/slides/scene/`; contract
  `components/slides/scene/types.ts`; server
  `app/Modules/Content/Slides/{SceneValidator,SceneMedia,SceneResult}.php`
  and the slide save/load/hash/delivery edits; tests next to each, plus
  `tests/Fixtures/pptx/robot-mission-scene.pptx` (made by
  `scripts/make-pptx-scene-fixture.mjs`).
- **Migration (applied on `vth_platform`, found 2026-11-10):**
  `2026_11_03_100001_add_scene_to_content_slides.php` is in batch 10 on
  `vth_platform` and its tables match `vth_platform_test` exactly; the owner
  approved it on 2026-11-10 after the fact, and it is not known who or what ran
  it on 2026-11-03 at 23:20:52. See `database-safety.md` ("Found applied").
  Nothing was run on `vth_platform` to apply it again.
- **Results (2026-11-10, after fix round 4):** Pest 3433 of 3433 (52,610
  assertions), Pint clean, Vitest 2554 of 2554 (182 files), `vue-tsc` and
  Prettier clean, `npm run build` ok. Real Chromium, the whole
  `npm run test:e2e`: 268 passed, 0 failed, 0 flaky, 56 skipped (the manual
  screenshot project, which runs only with `VTH_HELP_SHOTS=1`), 54 minutes;
  `scene-decks.spec.ts` alone is 30 passed (29 tests and the sign-in set-up;
  it is serial, measures the 10 s stall at 10002 ms, and waits for the page's
  smooth scroll to stop before it reads a tap point). Three independent
  reviews and four fix rounds were done; the last real-browser run found that
  "Try again" on a hung picture did nothing (a browser joins a new image of
  the same address to the request that hangs, usually the look-ahead image of
  the slide before), so it now asks under `?try=N` (`baseSource` in
  `SceneBoard.vue`; `LearnerSceneTest` pins that the media route treats it
  like the plain address). The owner's own 12-slide deck was converted, saved,
  published and played through in the real browser with no dead end (round 4
  compared with round 3: same scene, notes, 31 pictures and effects); Pulse and
  Teeter are identical to the earlier record. Touch devices, native full
  screen, screen-reader speech (TalkBack, VoiceOver) and a real slow link were
  not tested.
- **Known limits (v1):** the converter was verified against simulated
  renderer pieces in tests and against the owner's real deck in the browser.
  Not carried over, and reported to the author: recorded narration,
  transitions, video, Morph, web links, effects that wait for a click on the
  slide. Hidden-slide marks show only right after a conversion. Cancelling
  during the picture upload leaves the already uploaded pictures in the media
  library (unreferenced).
- **Known gaps found by the reviews and left on purpose** (details in
  `interactive-slides.md`, "Not covered" and "Open for the owner" in
  `decisions.md`): the motion rule (D-248) guards against accident, not
  against a hand-written hostile scene (overlapping fades, stacked small
  rotations, the sum of layers, taps beside an endless effect, tap spam); the
  converter's slower-cycle search steps by a tenth and can leave out an effect
  that would fit; a picture that arrives after a stall is not announced to a
  screen reader; the first slide also holds a tap for 350 ms after its picture
  arrives; text of a group or shape shown by an automatic Appear is left out
  of the alt text; "Try again" asks for the same picture, so an expired or
  denied one still needs a page reload; a deck of the owner converts in about
  30 s on the single-threaded development server.
- **Old path:** the picture-per-slide PowerPoint importer (O-10) is no longer
  offered by the Studio.
- **Playback is ungraded:** nothing is sent or earned; mastery still comes
  from the server-graded check questions (D-147/D-154).

## Panel sidebar (2026-10-08)

- Owner request: the left menu in every dashboard was plain text. The owner
  chose design A (a light card, the brand's purple-to-pink on the open page)
  and a bottom tab bar on phones for students and guardians. Standalone task
  (not Phase 6); the homepage, the parity reference and `vth_platform` are
  untouched. Details: `docs/architecture.md`, "Panel sidebar".
- Every panel with section links: the account's card (initial, name, role,
  institute), an icon on every link, the open page in the brand gradient (its
  section stays marked on deeper pages), and a card to the role's guide.
  Teachers had no menu before: the instructor pages and the teacher's class
  library now have one (instructor panel, my classes, delegated pages). The
  student's own page now has the learner menu too.
- Phones: student and guardian links are a tab bar at the bottom (short
  labels "শেখা / অগ্রগতি / তারা / আমার পাতা" and "হোম / ভর্তি / যুক্ত হোন");
  staff panels keep one scrollable row, now as chips with icons. Two guide
  lines that placed the phone menu "at the top" now say "at the bottom".
- New wording for the owner to check: `panel.side.*` ("মেনু", "কনটেন্ট টিম",
  "সাহায্য দরকার?", "আপনার নির্দেশিকা দেখুন"), `guardians.nav.short.*`,
  `learning.nav.short.*`.
- The user manual's screenshots still show the old menu until they are
  captured again (`npm run help:screenshots`, then `npm run build`).

## Governing decisions (preserve)

- V1 is password-only: no OTP, no SMS, no fake verification (D-032).
  `user_identities.verified_at` stays null; approvals never verify contacts or
  change account status. Guardian link `verified_at` is link verification only.
- Keep the existing authentication (Phase 1C) and the access model: no role
  column, custom roles/permissions (scopes `platform`, `institute`,
  `account`), no `Gate::before` bypass, path-based institute context
  re-authorised per request (and re-checked inside institute writers), token
  abilities only a ceiling and never widened, client `institute_id` never trusted.
- Phase 1D-B owner decisions (D-063…D-076) remain in force.
- Phase 1D-C owner decisions (D-077…D-092): guardian-led or institute-managed
  student registration only; Guardian is an account role that never grants a
  child without an active verified link; child name and relationship only;
  server-generated usernames; applying guardian sets the first password once
  (never replaces); recovery of chosen passwords deferred; 4 verified
  guardians per child, 5 open applications per guardian; "Register as a
  guardian" under the Guardian option on `/login`; guardians may revoke their
  own link with a last-guardian warning.
- Phase 1D-D decisions (D-093…D-101): core means exempt from feature gating,
  never granted; role defaults and ceilings stay distinct; unmapped permissions
  fail closed; delegation option A only; the three features default on and new
  features need an explicit default; disabling pauses staff work and new
  applications but keeps account, withdrawal, student panels and verified
  guardian access; grants are kept and reactivate; no explicit denies; saves
  pin `version` / grant `revision` under a fixed lock order.
- Keep the approved design and visual parity; Bangla default, English secondary.

## Documentation

- [`architecture.md`](architecture.md) — authentication, access control,
  institute registration, instructor and student/guardian onboarding,
  academic structure, curriculum and content (lock order, locking reads,
  runtime requirements), learning, gamified slides and rewards (runs,
  grading, mastery, walks, the player, Lottie validation, privacy, learner
  lock order), assessment and analytics (catalogue, practice, class checks,
  read models, privacy rules, the Phase 5 lock order), documents, audit,
  bootstrap, schedule
- [`api-conventions.md`](api-conventions.md) — endpoints, abilities, error codes
  (Phase 4: L1–L16, changed Phase 3 endpoints, learner idempotency; Phase 5:
  T1–T16, O1, O2, P1, S1–S5, G1, C1, browser-only child data, query
  allow-lists)
- [`decisions.md`](decisions.md) — owner answers (O-1…O-14) and decisions
  (D-001…D-235, the Phase 5 lock order, erasure rules R1–R11, open items)
- [`database-safety.md`](database-safety.md) — current state, rules, migration protocol,
  Phase 1D-B, 1D-C, 1D-D, Phase 2, Phase 3, Phase 4 and Phase 5 migrations,
  the Phase 3, Phase 4 and Phase 5 checkpoints, learner-data retention (O-12)
  and its approval gate,
  fix-forward recovery, `CommittedTestData`
- [`localization.md`](localization.md), [`design-migration.md`](design-migration.md),
  [`english-copy-review.md`](english-copy-review.md)
- Master product specification: not in the repository; the owner's phase
  briefs govern.

## Database state

- `vth_platform`: all 27 migrations ran — Phase 1C (batch 1), 1D-A (batch 2),
  1D-B (batch 3) and 1D-C (batch 4: `account_role_assignments`,
  `student_applications`, `student_application_status_histories`,
  `guardian_student_links`, student/guardian access catalog), run after owner
  approval and backup and verified read-only (schema, CHECKs, generated
  unique indexes, catalog 5/26/26 with correct scopes, existing data unchanged
  by content hash; see `database-safety.md`). Fix-forward only.
- Phase 1D-D (batch 5: `institute_feature_states`,
  `membership_permission_grants`, feature/delegation catalog) ran after owner
  approval and backup and was verified read-only: schema, restrict foreign
  keys, CHECKs, generated unique index, catalog 5/30/30 with exactly the four
  intended permissions and links, no feature rows or grants created (all
  three features resolve enabled), all other tables unchanged by count and
  content hash (see `database-safety.md`).
- Phase 2 (batch 6: 10 new academic tables, the `institute_memberships`
  composite unique index, the widened `institute_feature_states` feature CHECK
  and the academic catalog) ran after owner approval and a fresh backup, and
  was verified read-only: 40 migrations run and 0 pending, the approved
  generated columns, unique indexes, CHECKs and composite foreign keys, catalog
  5/38/38, Class 3 with three compulsory subjects, all seven institute-owned
  academic tables empty, and 22 of 25 pre-existing tables byte-identical by
  content hash (only `migrations`, `permissions` and `role_permissions`
  changed). Fix-forward only; a single migration can partially apply, so
  inspect before repairing (see `database-safety.md`).
- **Phase 3 (batch 7, 2026-10-06: 22 curriculum and content tables, the
  `institute_feature_states` CHECK widened for `content_library`, and the
  content roles and permissions) ran after owner approval and a fresh backup,
  restricted with `--path` to its 24 files,** and was verified read-only: 64
  run and 45 pending (exactly Phases 4 and 5), the 22 tables empty with their
  45 foreign keys, 69 CHECKs, 29 unique indexes and 5 generated columns, the
  v3 feature CHECK in place of the old one, catalog 7/48/52 with exactly the
  approved new rows, and 31 of 35 pre-existing tables byte-identical by
  content hash (the other four only gained rows; their original rows hash to
  the baseline). Fix-forward only (see `database-safety.md`).
- **Phase 4 (batch 8, 2026-10-06: 20 learning, check-question and slide
  tables, four additive unique indexes on `student_enrollments`,
  `class_subjects`, `curricula` and `content_blocks`, the feature CHECK widened
  to v4 for `learning`, `media_assets` widened for Lottie, and the
  `institute.learning.use` catalog rows) ran after owner approval and a fresh
  backup, restricted with `--path` to its 27 files,** and was verified
  read-only: 91 run and 18 pending (exactly Phase 5), the 20 tables empty with
  their 54 foreign keys, 105 CHECKs, 35 unique indexes and 4 stored generated
  columns, the four new unique indexes beside the keys they extend, the v4
  feature CHECK in place of v3, `media_assets.duration_ms` and its four new
  CHECKs in place of the three old ones, catalog 7/49/53 (one new permission
  and one student link), no `learning` feature row, and 54 of 57
  pre-existing tables byte-identical by content hash (the other three only
  gained rows; their original rows hash to the baseline). Its exit criteria,
  the owner's answers on where `learning` is enabled first and on
  learner-data retention, are recorded: O-11 (one pilot institute) and O-12
  (erased one year after the child leaves; built in Phase 5). `learning`
  defaults off, so no learner data can be collected until a Global Admin
  enables it, and that waits for the erasure gate below (checkpoint 3 is done).
- **Phase 5 (18 migrations: 12 catalogue, link, observation and assessment
  tables, four additive unique indexes on `student_enrollments`,
  `instructor_assignments`, `contents` and `learning_runs`, three CHECK
  replacements, a nullable `learning_runs.focus_misconception_id`, and the
  Phase 5 catalog rows) ran as batch 9 (2026-10-06) after owner approval
  and a fresh backup,** and was verified read-only: 109 run and 0 pending,
  the 12 tables empty with their 49 foreign keys, 51 CHECKs and 24 unique
  indexes, the new indexes and keys on the four existing tables, the three
  wider CHECKs in place of the old ones, `focus_misconception_id` null on
  every row, catalog 7/54/58 with exactly the five approved links, and 74 of
  77 pre-existing tables byte-identical by content hash (the other three only
  gained rows; their original rows hash to the baseline). The whole schema is
  identical to `vth_platform_test`. `class_insights` and `assessments` default off and are enabled
  only for the pilot institute (O-11), after the erasure gate below and with
  Q18 still open (D-235's default applies: staff views start on the day
  `class_insights` is switched on).
- The owner has real Global Admin, Institute Admin and instructor data from
  manual testing. **Do not assume the database is empty**; row counts are
  unknown. Never record or print credentials.
- `vth_platform_test`: test data only (Pest and Playwright). Pest's schema
  tests and Playwright's setup (`migrate` with `DB_DATABASE=vth_platform_test`)
  exercise all 109 migrations. Note: `migrate:status --env=testing` reports
  `vth_platform`, not the test database, so do not use it to check the test
  schema.
- Never against `vth_platform`: `migrate:fresh`, `migrate:refresh`,
  `migrate:reset`, `migrate:rollback`, `db:wipe`, seeders, test-account
  commands. If a migration fails part-way, stop and propose a fix-forward repair.

## Learner-data erasure (O-12) and its approval gate

- `php artisan vth:learning:erase-departed` erases a child's learning and
  assessment history at an institute (runs, answers, confusions, evidence,
  observations, walks, stars and badges earned there, in-app attempts and
  answers, paper sheets and marks; mastery is rebuilt from what remains)
  12 months (`vth.retention.learner_history_months`) after the later of the
  child's last enrolment end and membership end there. Children-first,
  batches of 500, one counts-only `learning.history_erased` audit row per
  child and institute, idempotent. Accounts, memberships, enrolments,
  guardian links, assessments, content and `audit_logs` are never touched.
  `--dry-run` counts what is due and writes nothing. Rules R1–R11 in
  `decisions.md`; details in `database-safety.md` → Learner-data retention.
- **The approval gate is in code.** Erasure stays disabled
  (`vth.retention.erasure_enabled`, env `VTH_LEARNER_ERASURE_ENABLED`,
  default **false**): while off, every run without `--dry-run`, scheduled or
  manual, erases and audits nothing and exits successfully; the dry run
  always works and writes nothing. The owner enables it after these steps: (1) only after checkpoint 3 (the command reads Phase 4 and Phase 5
  tables such as `learning_runs` and `assessment_attempts`) — **done,
  batch 9**; (2) run
  `php artisan vth:learning:erase-departed --dry-run` against `vth_platform`
  and approve the counts (0 is expected until a child with learner rows has
  been gone for 12 months) — **run on 2026-10-06 right after checkpoint 3:
  0 due, 0 rows in every table; the owner's approval is open**; (3) only then set `VTH_LEARNER_ERASURE_ENABLED=true` on the server, and
  before `learning` is enabled for real children (O-12).
- **"Left" (owner decision O-15, 2026-10-06):** a child has left a school
  when they have had no current or planned class enrolment there; a
  membership that stays active does not keep the history (V1 never ends a
  student membership). This is what `LearnerDeparture` does, and
  `LearnerRetentionTest` pins it. (Correction: the message of commit
  `9df78f6` claimed a gate and active-membership protection that were not in
  the code. The gate was added afterwards; the membership question was
  settled by O-15.)

## Latest automated results

Pest date-safety cleanup (2026-10-07; test changes only, on
`vth_platform_test`; `vth_platform` untouched). An audit of all 204 PHP test
files found hard-coded dates in 53 files (736 literals on 523 lines, plus one
in Bengali digits):
- **No change needed in 46 files:**
  - 8 unit tests pass explicit dates to clock-free calculations;
  - 21 feature tests already freeze the clock first in `beforeEach`;
  - 17 have inert dates: database-constraint inputs, academic-session dates
    checked only against each other, and labels.
- **7 files were at risk:** they built their world on the real clock and then
  travelled back to fixed instants, and the forward-only learner clock (D-170)
  clamped every later write. At a simulated 2026-10-26, 16 of 538 tests failed.
  Fixes:
  - `RewardsTest`, `MasteryFlowTest`, `AnswerLeakTest`, `CheckRoundTest` and
    `LearningHomeTest` now freeze at `2026-10-07 03:00:00` (Wednesday 09:00
    Dhaka) before the world is built.
  - `MisconceptionObservationTest` freezes at `2026-10-06 12:00:00` and drops
    the one-off profile-stamp workaround from `81f8cd7`.
  - `LearningConcurrencyTest` (16) now travels to the Thursday 10:00 Dhaka 8–14
    days ahead, so the streak is always Tuesday, Wednesday and Thursday.
- **No literal was rewritten as relative:** every past, future or window
  condition is judged against an explicit date or a frozen clock, so the
  Dhaka-midnight, Friday rest-day and week-boundary dates stay readable.
- **No assertion changed.**

Results:
- **Full Pest suite on the real clock: 2975 passed, 0 failed, 0 skipped.**
- **Changed files after the fix:** 58 of 58 pass on the real clock and at six
  simulated dates (2026-10-07 18:30, Friday 2026-10-09, 2026-10-26, 2027-07-01,
  2028-02-29 17:59, 2029-03-01 00:30). All 53 date files pass 538 of 538 at
  2026-10-26.
- **Full suite at simulated clocks:** 2973 of 2975 at 2029-03-01 00:30 and at
  2026-10-08 18:30Z, which is Friday 00:30 in Dhaka, the rest day, with the
  Dhaka date ahead of the UTC date.
  - The 2 failures are a simulation artifact. The media and document cleanup
    compares file modification times (OS clock) with `now()`, so a PHP-only
    shift beyond the 24 h orphan cutoff ages fresh files.
  - Both pass with a 13 h shift inside the same Dhaka-ahead window.
- **Other checks:** Vitest 921 passed; type-check, Prettier and Pint clean.

How the simulation worked: a temporary, uncommitted `setUp` hook in
`tests/TestCase.php` ran `Carbon::setTestNow(fn ($real) =>
$real->addSeconds($shift))` from an env var, so the shifted clock kept ticking.

Low-priority notes, with no failing test:
- `PracticeRunTest` and `PracticeOfferTest` travel to fixed dates but stay safe
  because `p5MakeRecurring` re-stamps the profile.
- Some raw-row helpers in `tests/Helpers/Learning.php` and
  `LearnerHelpers.php` default `*_on`/`local_date` to the UTC date where the
  product uses the Dhaka date. This matters only for future tests that assert
  those dates between 18:00 and 24:00 UTC.

Slide-format evidence check (2026-10-07, owner request before Phase 4
approval; all on `vth_platform_test`, `vth_platform` untouched). The serial
describe "Phase 4 slide decks in the Studio (full stack)"
(`tests/e2e/panels/decks.spec.ts`, 30 tests) now carries every supported format
through Studio import → processing → storage → review by a second account →
UI publish → student opening the lesson → real playback: PowerPoint (stored and
deflated `.pptx`), PDF, Lottie `.json`, deflated `.lottie`, PNG and JPEG, with
MP3 narration uploaded through the media-library page. It also covers:
- auto-play, manual next/previous and pause/resume, including on a picture
  slide and on a narrated slide;
- reduced motion;
- private delivery: the run route only, `Cache-Control: private`, `nosniff`,
  401, 403 and 404;
- published-version resolution: a draft never reaches a run; after v2 is
  published, the open run keeps v1 and a new run gets v2;
- the refusal of `.ppt`, GIF, WebP, SVG and WAV.

The checks found one product bug, which is now fixed. A Lottie whose file
arrived late was cut short in auto-play (spec §5.8; D-190 amended, with a 10 s
cap for a file that never arrives).

Full results (2026-10-07): Playwright, all projects, **213 of 214 passed**
(45.4 min); all 30 decks tests passed. The only failure was the homepage
parity "home 1440px light" hero: the counters were captured while still
counting up. That failure is unrelated to this change: no homepage file
changed, and only the learning lesson player and the Studio preview import the
slide player. In three parity-project reruns it failed once and passed twice,
so it is an open item. Earlier, all Phase 4 browser tests passed **46 of 46**.
Other results:
- **Pest:** full suite 2975 tests, **2974 passed**. The one failure was a test
  that travels to the fixed date 2026-10-06 and broke once the real clock
  passed it (D-170 forward-only learner clock). It is fixed in the test, and
  its file passed 8 of 8. The date-safety cleanup above superseded this:
  2975 of 2975.
- **Other checks:** Vitest **921 passed** (131 files), with mutation proofs for
  the player fix. Type-check, Prettier, Pint and the build are clean.

Screenshot folders after that run are complete: `phase-2` 22 views,
`phase-3` 29, `phase-4` 38, `phase-5` 39.

Both open items from this check are done (2026-10-07):
- The fixed-date Pest item: see the date-safety cleanup above.
- The parity flake:
  - **Cause:** the hero counters start on an IntersectionObserver, and the
    harness waited a fixed 250 ms of real time before running the paused page
    clock, so a slow first page was captured mid-count.
  - **Fix:** `settleCounters()` in `tests/e2e/support/browser.ts` steps the clock
    until every counter shows its final number (the reference's `data-count`,
    the Vue page's screen-reader value), then tops up to a fixed 2000 ms, so
    both pages end at the same page time. The page then stands at 5 s, before
    the demo's 6 s advance.
  - **Unchanged:** the homepage, the reference and the 0.001 threshold.
  - **Result:** before the fix, the parity project failed in 2 of 4 runs. With
    the fix it passed 34/34 in 6 of 6 runs.

Release check of the final Phase 5 state (2026-10-06, after the O-12 approval
gate and O-15; every check in one pass, nothing failed): Pest **2975 passed**
(full suite, serial, `vth_platform_test`) · Vitest **910 passed** (131 files) ·
type-check, Prettier and Pint clean · `npm run build` done · Playwright
`--project=e2e` **64 passed** · `--project=auth` **9 passed** ·
`--project=panels` (every panel flow, Phases 1–5) **90 passed** · homepage
four-state parity **21 passed**. Retention tests (`LearnerRetentionTest`) 18/18,
including the approval gate.

Screenshot folders after that run are complete: `phase-2` 22 views,
`phase-3` 29, `phase-4` 35, `phase-5` 39 (two PNGs per view, 1440 and 375 px).

Two failures seen in an orphaned run earlier that day (Phase 2 "ending the
assignment…", Phase 4 "the foundation walk…") did not reproduce in three
further runs each (Phase 2 10/10 ×3, Phase 4 28/28 ×3); see the open items.

## Screenshots

Gitignored; each view at 1440 and 375 px, with `index.html` and
`manifest.json` in every folder.

| Folder | Spec files | A complete run | In the folder now |
| --- | --- | --- | --- |
| `storage/playwright/screenshots/phase-2/` | `academic-structure.spec.ts` | 22 views (44 PNGs) | complete (2026-10-07 full run) |
| `storage/playwright/screenshots/phase-3/` | `curriculum-content.spec.ts` | 29 views (58 PNGs) | complete |
| `storage/playwright/screenshots/phase-4/` | `checks`, `decks`, `learning` | 38 views (76 PNGs): checks 01–03, decks 04–15 (`08-studio-slides-pptx`, `11`/`12-student-plays-pptx-autoplay`/`-manual`, `13-student-plays-picture-deck`, `14-student-plays-animation-deck`, `15-student-plays-pdf-deck`), learner flow 16–38 | complete (2026-10-07 full run) |
| `storage/playwright/screenshots/phase-5/` | `mistakes-1-studio` (01–08), `mistakes-2-practice` (09–15), `mistakes-3-classroom` (16–39) | 39 views (78 PNGs) | complete |

Refill phase-2 and phase-4 with
`npm run build`, then `npm run test:e2e -- --project=panels --grep "Phase 2 academic|Phase 4 "`
(the first spec of each phase empties that phase's folder, so run a phase's
specs together).

## Owner decisions and open questions

Owner answers (binding; `decisions.md` → "Owner answers carried into later
phases"):

- **O-10** (2026-09-29): direct PowerPoint (`.pptx`) upload, converted into
  picture slides in the author's browser with two pinned, Studio-only
  packages; the server never parses `.pptx`.
- **O-11** (2026-09-30, Phase 4 Q3 / Phase 5 Q2): `learning`,
  `class_insights` and `assessments` stay off by default everywhere; a Global
  Admin enables them for **one pilot institute** on the institute features
  page, then widens later.
- **O-12** (2026-09-30, Phase 4 Q9 / Phase 5 Q1 for learner and paper rows):
  a child's learning and assessment history is erased one year after the
  child leaves the institute (built; see the erasure section above).
- **O-13** (Phase 4 Q15): Friday is the only streak rest day.
- **O-14** (Phase 4 Q18): guardians see this week's stars and badges earned
  at the link institute.

Open questions per phase (full wording in `decisions.md` → open items):

- **Phase 2:** the owner's manual testing and acceptance; deferred by owner
  decision: bulk import, cross-institute transfer, class-teacher roles,
  teacher names on the Student and Guardian cards.
- **Phase 3:** two content people besides the Global Admin before anything is
  published; Global Admin read-only studio access; rights to NCTB textbook
  text and figures; English narration for complete English; a mid-year
  edition change; `content_library` on by default; images re-encoded without
  originals; no audio duration check; temporary-password reissue for content
  staff; Phase 1 approval flows accepting accounts with platform roles;
  reviewers discarding other authors' versions; no emergency takedown of a
  curriculum version.
- **Phase 4** (Q3, Q9, Q15, Q18 answered by O-11…O-14; the instructor "needs
  help" flag is superseded by the Phase 5 class insights): the
  check-question resolution (D-150) and when `required_for_lessons` is
  switched on; mastery global per child or per institute; the
  `config/vth.php` learning thresholds as pilot values; retracting evidence
  from a withdrawn version; guardian card content and voice summaries; a
  sibling switcher; hiding the guardian card while `learning` is paused;
  recalled revealed answers confirming `mastered` (D-155); star amounts and
  the 11 badges; an institute switch to hide rewards; slide, Lottie and PDF
  limits for low-data families; per-language slide pictures; the Bangla
  child-facing copy.
- **Phase 5** (Q2 answered by O-11, Q1 for learner and paper rows by O-12,
  Q17 not needed): **Q18** learning recorded before `class_insights` was
  switched on (part of checkpoint 3's exit criteria; D-235's default "not
  shown" applies until answered); the retention of staff-access audit rows
  (rest of Q1; 24 months proposed) and whether a guardian may ask for
  erasure; Q3 assessments feeding the child's own record; Q4 thresholds; Q5
  answers after a check closes; Q6 content-quality signals; Q7 foundation
  history for teachers; Q8 lesson questions in assessments; Q9 an access-log
  viewer; Q10 paper results for children and guardians; Q11 per-child results
  for teachers; Q12 the suppression threshold and fixed weeks; Q13 the Bangla
  copy; Q14 a "no longer coming back" badge; Q15 paper entry effort; Q16
  per-question counts for Institute Admins; Q19 Institute Admins who teach
  (D-234's default: no Phase 5 access through a self-made assignment); and
  the provisional erasure rules R1–R11 (gate and O-15 above).

## Earlier: Phase 4 with the PowerPoint importer (O-10)

PowerPoint → student player follow-up (2026-10-06): `npm run build` done ·
Playwright `panels --grep "Phase 4 "` **28/28 passed (setup included),
twice in a row** · `panels --grep "Phase 5 mistakes"` **20 passed** ·
homepage four-state smoke **21 passed**. **70 screenshots** (35 views:
checks 01–03, decks 04–12, learner flow 13–35). The figures below are
from before this follow-up.

Pest **2400 passed** (full suite, serial, `vth_platform_test`) · Vitest
**655 passed** (96 files; new: `pptxPackage`, `pptxDeck` with an injected
fake renderer and rasteriser, `pptxLoader`, the importer in
`SlideDeckEditor.spec.ts`, the extended package-import scan, badge digits
and the learner-copy spelling) · type-check, Pint and Prettier clean ·
`npm run build` done · Playwright `panels --grep "Phase 4 "` **23/23
passed (setup included), twice in a row**, including the new `.pptx` step
in `decks.spec.ts` (no other origin asked, the `.pptx` never sent, three
PNG uploads, notes saved as captions) and the extended bundle-isolation
check · Phase 3 and Phase 2 `panels` specs **23 passed** · homepage
four-state parity smoke **21 passed**. **66 screenshots** (33 views,
new `08-studio-slides-pptx`; decks are now 04–10 and the learner flow
11–33) with the index at `storage/playwright/screenshots/phase-4/`.

## Earlier: Phase 4, after the review fixes

Pest **2400 passed** (full suite, against `vth_platform_test`; schema,
authorization matrix, answer-leak, append-only, evidence, mastery replay,
walk replay, rewards, streaks, a seeded fuzz of the Lottie validator and
concurrency cases committed on a second connection) · Vitest **610 passed**
(including the learner tone word list, the package-import source scan, the
slide playback state machine with fake timers, the games, the `.lottie` reader
and the PDF importer against injected fakes) · type-check, Pint and Prettier
clean · `npm run build` done · Playwright `panels` Phase 4 specs
(`tests/e2e/panels/checks.spec.ts`, `decks.spec.ts`, `learning.spec.ts`,
`--grep "Phase 4"`) **22/22 passed (setup included), twice in a row**, with
axe on every captured state, the build-manifest isolation check (no pdf.js on
student pages, lottie only as a dynamic chunk) and a request log proving the
learner flow fetched the lottie chunk only from the first Lottie slide and
never pdf.js; the Phase 2, Phase 3 and guardian-onboarding `panels` specs
were rerun after the changes (30 passed, setup included). **64 screenshots**
(32 views, each at 1440 and 375 px) with an index at
`storage/playwright/screenshots/phase-4/index.html` (gitignored).

Review: an independent review of Phase 4 raised 9 findings; **6 were
confirmed and fixed**, the other 3 were not confirmed. The full `e2e`/parity
matrix was not rerun (no homepage or login change).

## Earlier: Phase 3 (after the review fixes)

Pest **1530 passed** (full suite, 11647 assertions, against
`vth_platform_test`), including new tests that commit the competing change on a
second connection right after the writer's snapshot (lesson publish and
submit vs. a curriculum publish, a concurrent new lesson version, a registry
key, an institute-side record during a staff grant), the media quota lock,
cleaned-text validation and bounded query counts for the library and
coverage · Vitest **359 passed** (55 files) · type-check, Pint and Prettier
clean · `npm run build` done · Playwright `panels` Phase 3 spec
(`tests/e2e/panels/curriculum-content.spec.ts`) **13 passed + setup**;
screenshots regenerated under `storage/playwright/screenshots/` (gitignored).
The full `e2e`/parity matrix was not rerun for the fixes.

## Earlier: Phase 2

Pest **794 passed** (full suite, 3554 assertions; 37 Academic tests covering
schema constraints, structure, enrolment, assignments, the student card and
concurrency on a second connection) · Vitest **185 passed** (27 files; new
`pages/institute/__tests__/academics.spec.ts` for activation conflicts that
change nothing, a roll change pinned to the version with a reload after 409,
enrolling an existing student, the student and child card, and the academic
route guards) · type-check, Prettier and Pint clean · `npm run build` rerun
last, so manual testing uses current assets · Playwright full matrix
(`parity`, `e2e`, `panels`) **125 passed, 1 failed**.

**Browser result: 125 passed / 1 failed.** The failure is
`e2e › interactions/login.spec.ts › auth pages have no horizontal overflow`:
`/account` at 375px measures 57px of horizontal overflow
(`aside.auth__brand` 432px against a 375px viewport).

It is **intermittent and reproduced on both tested commits** — 1 failure in 5
runs on this commit and 1 failure in 5 runs on `12402b0`, before any Phase 2
frontend work existed — so it is not evidence of a Phase 2 regression.
**Its cause is unresolved.** What is known: a probe replaying the same
navigation sequence, which spends longer per step, measured overflow 0 with
`.auth`, `.auth__panel`, `.auth__card` and `.auth__brand` all at 375px or less
and both the 520px and 980px media queries matching. That points at a timing
or layout-settling difference, but it has not been proven, so it must **not**
be treated as test-only: a real intermittent layout fault on `/account` at
narrow widths is still possible and needs investigation before Phase 2 is
considered visually clean at 375px. Keep the trace when it recurs.

Phase 2 full-stack browser test (added after the migration):
`tests/e2e/panels/academic-structure.spec.ts`, 10 passed (setup + 9 steps)
against `vth_platform_test`, with axe on every academic page. It builds a fresh
institute, instructor, four students and a verified guardian through the API,
then drives sessions, classes, sections, subjects, enrolment with normalised
rolls and history, draft assignments granting nothing, activation, the roster,
ending an assignment, a planned enrolment in session B while the student stays
in session A, and closure. Screenshots (22 views at 1440 and 375 px) are in
`storage/playwright/screenshots/phase-2/index.html` (gitignored). It found and
fixed four product defects: the enrolment date was labelled as status, adding a
class announced "Archived", a planned enrolment was listed as an earlier one on
the student and child card (the API now returns it as `upcoming`), and a closed
session still offered enrolment buttons.

## Earlier: Phase 1E (targeted)

Vitest 177 passed (26 files; new `useLoader.spec.ts` for A → B with A
answering last, late errors, an unauthorised B, reset and cancellation;
`router/__tests__/panel-usability.spec.ts` for denial reasons without a
redirect loop, refreshed `/me`, the account notice clearing, sign-in choice,
logout destinations and focus rules; `panel-states.spec.ts` for `LoadState`
actions, table regions, overview switching with a late answer and a refused
record, and form clearing with a late temporary password) · type-check and
Prettier clean · `npm run build` done for manual testing · Playwright `e2e`
`interactions/panel-usability.spec.ts` 6 passed with a mocked API (375px
disclosure, header ≤ 160px and content above 330px, keyboard-scrollable
table, focus after navigation, A → B in a real browser, refusal and account
notice, logout destinations; axe clean; the first run failed one test on a
wrong assertion of mine, fixed and rerun) · homepage four-state smoke 4 passed.
No PHP changed, so Pest was not rerun; the full `panels`/`e2e` matrix was not
rerun.

## Earlier: end of Phase 1D-D Gate 2

Pest 719 passed (full suite; the first full run failed 1 of 719 because the
architecture rules forbid `sha1` in the grant revision; fixed with SHA-256,
then the delegation, feature-access, concurrency and architecture tests (22)
and the full suite passed) · Vitest 154 passed · type-check, Pint, Prettier
and `npm run build` clean · Playwright `panels` 21 + setup passed (includes the
new `feature-delegation.spec.ts`: delegation from the members list, restricted
delegated review, feature off pausing delegated access and the applicant
notice, feature on restoring it, axe on each new screen) · `e2e` 56 passed
(including `a11y › staff sign-in (light)`) · homepage four-state smoke 4 passed
(17 reference captures). Full parity matrix not run (no homepage change).
Audits not run (no dependency change). Logs were kept outside the repository
during the run; no failure traces were produced.

### Earlier: end of Phase 1D-C Gate 2

Pest 669 passed (includes real lock-contention tests for invitations, first
passwords, primary guardians and duplicate requests) · Vitest 140 passed ·
type-check, Pint, Prettier, build clean · audits 0/0 · Playwright `panels`
17 + setup passed (7 new guardian/student flows with axe) · `e2e` 55 passed,
1 failed in the full run: `a11y › staff sign-in (light)`. Its error text and
trace were not preserved (the log kept only the summary and the next
Playwright run cleared `storage/playwright/results`), so the cause is
unknown. That full `e2e` run took 21.9 minutes, far longer than usual, which
points to machine load or timeouts rather than a rule violation, but this is
unproven. Not reproduced: the test alone (light, dark), the whole a11y spec in
original order (23 passed, 56 s) and the 11 sign-in/account a11y tests
repeated 5 times (55 passed) all passed with unchanged assertions. The only
Phase 1D-C change on `/staff/login` is the recovery text inside a closed
`<details>`, which axe does not evaluate. Treat as intermittent; if it
recurs, keep the trace. Homepage four-state smoke 4 passed. Full parity
matrix not run (no homepage change).

Members-list correction (targeted only): Pest 146 passed
(`StudentAccountTest` with the new authorised count test,
`InstructorCredentialReissueTest`, localization parity) · Vitest 21 passed
(new `member-guardians.spec.ts`, guardian and instructor page specs) ·
type-check, Pint and Prettier clean. The Playwright guardian spec's link name
was updated for the new label but not rerun.

View-guardians modal (targeted only): Pest 16 passed (new
`StudentGuardiansListTest`: verified-only, institute scope, primary first,
masked phone, no notes; 404 for other institutes and non-students; 403 without
`institute.guardian_links.view`, for instructors, students and narrower
tokens; plus `StudentAccountTest`) · Vitest 24 passed (`member-guardians.spec.ts`
button, loading, list, Escape, error/retry, empty) · type-check, Pint,
Prettier and `npm run build` clean · Playwright `panels` guardian spec 7 + setup
passed, now opening the modal as an Institute Admin (content, masked number,
no other student's guardian, axe, Escape and focus return; screenshot
reviewed).

## Open items

- Phase 5 small visual backlog (minor, from the last visual review; the review passed): at 375 px some staff tables still scroll or cramp: the per-child check results in view 34 (the result column sits past the edge), the "needs help" table in 32 (five columns, headers wrap), the optional per-subject counts in 36 (caption clipped), and the long feature descriptions in 09. A stacked phone layout, as used for view 38, would fix them. Roll numbers stay in the digits they were typed with (D-103).
- Two browser failures seen on 2026-10-06 (Phase 2 "ending the assignment", Phase 4 "foundation walk") did not reproduce in three further runs each, and both passed in the full 2026-10-07 run; their timing matched Windows Update and Defender activity on the test machine (not proven). A sign-in check that never gets an answer leaves a page loading forever because the client has no request timeout; whether to add one is a product decision.

- **Migration checkpoints: done** on `vth_platform` on 2026-10-06, in
  order: Phase 3 (24, batch 7), Phase 4 (27, batch 8), Phase 5 (18, batch 9). Phase 4's exit criteria
  (Q3, Q9) are answered by O-11 and O-12; Phase 5's are answered except Q18
  (D-235's default applies) and the audit-row retention. `learning`,
  `class_insights` and `assessments` stay off on `vth_platform` until the
  pilot institute is enabled (O-11), after the erasure gate.
- **O-12 erasure:** resolved. The code gate is in place (off by default) and
  O-15 defines "left" (see the erasure section above).
- Owner questions per phase: see "Owner decisions and open questions" above.
- Phase 4 accepted limits: content is the bottleneck (mastery, refreshers and
  walks move only when lessons carry tagged questions); learner history grows
  with every tap while the child is enrolled (bounded by the per-day write
  cap); the guardian card and future staff views fold one institute's evidence,
  so after a transfer they can differ from the child's own global view; PDFs
  with JPX/JBIG2 pictures or unembedded fonts may render incompletely in the
  Studio (no wasm decoders or font files are served); the Lottie flashing rule
  is conservative and reviewers still check what it cannot see (the preview's
  reviewer checklist); a stored PDF deck adds one picture per page and stored
  media are still never removed. Learner history no longer grows without end:
  the O-12 erasure removes it a year after the child leaves.
- Phase 5 accepted limits: content is the bottleneck again (mistakes are
  detected only from reviewed catalogues and linked wrong answers, practice
  needs practice sets, checks need question sets; the Studio catalogue page
  warns `no_practice_set` and `few_links`); the thresholds are pilot guesses
  (Q4); read models are computed on read with pinned query counts, not rows
  (an additive projection is the path if a pilot measures p95 over 500 ms);
  a child who moves section leaves the old teacher's views; bank answers
  become known once a check is discussed (`used_in_ended_checks` warns);
  printing is checked by screenshot only (A4 portrait assumed).
- Built in Phase 5 from the Phase 4 deferrals: the question bank (question
  sets), misconceptions, class checks, 5-minute practice, teacher and
  Institute Admin views scoped by assignment, the guardian weekly summary and
  the erasure (O-12). Still deferred: new question types (fractions, images,
  audio prompts), spaced reviews beyond the next day, assessment answers as
  evidence (Q3), answers after a check (Q5), content-quality signals (Q6),
  an access-log viewer (Q9), exports and report cards, OCR or scanned sheets,
  voice summaries, teacher-assigned practice and notifications, offline
  packages, a sibling switcher, remembered play mode and other per-child
  preferences, video, Lottie text and pictures, streak freezes, and
  learner-data export and guardian-requested erasure. A class leaderboard is
  never built (D-181).
- Phase 3 polish (done after `8837e89`): the concept coverage column was
  mislabelled, not miscounted — it lists lessons made for the concept (spec
  §5.9), so it is now "এই ধারণার জন্য আলাদা পাঠ" with an explanatory note;
  Bengali list markers for Bangla lessons; one page-search layout; a scroll-edge
  shadow shows that a table scrolls to hidden row actions on phones (all data
  tables); no hover state in captures; Bangla file-size units; dark concept
  chip; submit problems mark their fields; compact remove buttons and wider
  title fields in the lesson editor.
- Small visual backlog (cosmetic, found by the last visual review): a keyboard
  focus ring in two captures (`capture()` should blur the active element);
  stacked page-search buttons at 375px are shorter than the input; the media
  upload hint still says "এমবি" beside "কিলোবাইট"; the institute sidebar does
  not mark the current item on nested routes (pre-existing); text inputs in
  mixed filter cards sit about 4px lower than selects. Roll numbers stay in the
  digits they were typed with by design (D-103).
- Unexplained intermittent failure of `a11y › staff sign-in (light)` in one
  full `e2e` run (see results above); keep the trace if it recurs.
- **Resolved (Phase 3 visual fixes):** the intermittent `/account` overflow at
  375px was a product fault. `.btn` never wraps, so a long account button label
  set the min-content width of the single-column `.auth` grid and both panels
  grew past the viewport (`aside.auth__brand` 432px). The default labels fit
  only once Hind Siliguri has loaded, so the check failed whenever it measured
  before the font swap; a long institute name overflowed even with the font
  (Phase 3 capture 28 was 435px wide). Proof: against the pre-fix build the two
  new deterministic tests (web font blocked; long institute name) fail with the
  same offenders and the original test failed 1 in 5; after the fix in
  `resources/css/auth/login.css` all three pass 30/30 (`--repeat-each=10`).
- Per-member explicit denies and delegation beyond option A are not
  implemented (owner decision for this phase).
- Deferred from Phase 2 by owner decision: bulk import of students and rolls
  (design only), cross-institute transfer, class-teacher roles, and teacher
  names on the Student and Guardian cards.
- The Phase 2 browser test cannot show the "enrolled elsewhere" hint (it needs
  a second institute); Vitest covers it.
- Account recovery for forgotten chosen passwords (separate slice).
- Sole Institute Admin who also teaches or applies as guardian at their own
  institute cannot be approved (self-review forbidden; deferred).
- Membership suspension/reinstatement, role removal (later phase).
- Malware scanning of uploads before production (`scan_status = not_scanned`).
- Retention periods for submitted documents, audit records and IP addresses.
- Verify division/district list against BBS geocodes before production.
- Owner review of Bangla wording (registration, review, panels, instructor,
  guardian and student pages, API/auth).
- Phase 3: two content people besides the Global Admin are needed before
  anything is published (four-eyes); temporary-password reissue for content
  staff is deferred (an unused expired invitation keeps its email);
  `PlatformAuthority` is not yet retrofitted into Phase 1 platform writers;
  the Phase 1 approval flows still accept accounts that hold platform roles;
  media have no removal lifecycle, de-duplication, duration check or malware
  scanning (`scan_status = not_scanned`); rights to NCTB textbook text and
  figures need the owner's or legal confirmation.
- Operator must configure the scheduler (`php artisan schedule:run` every
  minute) — for the erasure only after its gate (see above).
- Production PHP upload limits at least 6M / 8M.
- Some approved homepage marketing tokens are below 4.5:1 contrast (unchanged).
- PHP 8.3 is security-only; plan PHP 8.4 before production.

## Next

For the next session (no owner action needed):

1. Homepage wording, in progress.
   - **Applied on 2026-10-07:** the owner decided 7 of the 108 reviewable lines
     on the private review page (claude.ai artifact `94yGdhnnDJ5MTuZfpgeVFa`).
     Four of them changed text: the hero title "ক্লাসে যা বোঝেনি, / ঘরে বসেই
     বুঝে নিক", the hero tag "অন্যভাবে বোঝায়" and the search hint "যেমন খুঁজতে
     পারেন". The English lines and the page title (`meta.json`,
     `lang/*/web.php`, two e2e tests) changed with them. "ফ্রি ট্রায়াল" was
     kept by choice.
   - **Waiting for the owner:** the other 101 lines, including all 45 flagged
     claims, stay as they are until the owner decides them on the same page.
     Apply any later choices the same way: the locale files and the in-repo
     reference `tests/e2e/parity/reference/index.html` together.
   - **Parity (owner decision, 2026-10-07):** runs against that in-repo copy of
     `D:\VTH-Frontend`. The original is untouched and the threshold is 0.001
     (CLAUDE.md rules 1 and 11, `docs/design-migration.md`).

Done on 2026-10-07:
- the homepage parity flake (34/34 in 6 of 6 parity runs; see "Latest
  automated results");
- the fixed-date Pest cleanup (2975 of 2975; see "Latest automated results");
- a clean tree;
- both former browser failures passed in the full run;
- every screenshot folder is complete.

For the owner, in this order:

3. **Review and approve** Phase 5 (D-199…D-235, the erasure rules R1–R11 and
   the erasure gate (O-12, O-15), the Phase 5 questions above — Q18 is an exit criterion
   of checkpoint 3 —, the Bangla copy and the 39 views in
   `storage/playwright/screenshots/phase-5/index.html`), Phase 4 (D-149…D-198;
   D-177…D-184 and O-10…O-14 are already owner decisions; the remaining
   questions; the child-facing copy; the 38 views in `phase-4/index.html`)
   and Phase 3 (D-121…D-148 and its questions; 29 views in
   `phase-3/index.html`), if not already given.
4. **Backup and checkpoints 1–3: done on 2026-10-06.** Phase 3 (batch
   7), Phase 4 (batch 8) and Phase 5 (batch 9), each after a fresh owner
   backup, `migrate:status`, a `--pretend` review restricted with `--path`
   to that phase's files, a read-only baseline, owner approval and read-only
   verification (`database-safety.md`, "The Phase 3/4/5 run on
   `vth_platform`"). Any later schema change is a new fix-forward migration
   with its own checkpoint. Never `migrate:fresh`, `refresh`, `reset`,
   `rollback`, `db:wipe` or seeders.
5. **Media deployment settings** before the library is used for real:
   `memory_limit` ≥ 256M on uploads, web-server body caps, one
   `VTH_CONTENT_MEDIA_ROOT` per environment.
6. **Erasure gate.** The dry run against `vth_platform` has run (0 due);
   approve the counts, configure the server scheduler (`schedule:run` every
   minute), then set `VTH_LEARNER_ERASURE_ENABLED=true` before `learning` is
   enabled for real children.
7. **Pilot institute rollout (O-11).** Content first: two content people
   besides the Global Admin (four-eyes) publish the Class 3 curriculum
   version with its misconception catalogue, lessons with check questions
   (and linked wrong answers), practice sets and question sets. Then the
   pilot institute's active session, sections, enrolments and instructor
   assignments (made by another Institute Admin, D-234). Then a Global Admin
   enables, on that institute's features page only, `learning` first and
   then `class_insights` and `assessments`. Teacher views start on the day
   `class_insights` is switched on (D-235). Every other institute stays off.
8. **Manual testing.** Phase 2 acceptance (the owner's manual testing), then
   a pilot walk-through per role — content author and reviewer, Global
   Admin, Institute Admin, instructor, student (on a phone), guardian —
   using the screenshot indexes as the script, plus a printed paper check
   with mark entry on one phone.
9. Widen the rollout only after the pilot. Phase 6 only after the owner
   approves Phase 5 and briefs Phase 6; do not start it before then.

## Working rules

- Work only in the approved phase and gate; stop at each gate.
- Concise progress updates; report blockers and failed safety conditions.
- Targeted tests during implementation; complete suites once at the end;
  four-state homepage smoke instead of the full parity matrix.
- Inspect staged files before every commit; no secrets, logs, build output,
  screenshots, `vendor` or `node_modules`.
