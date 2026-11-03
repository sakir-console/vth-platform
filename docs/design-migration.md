# Design Migration (Phase 1B)

The approved static design in `D:\VTH-Frontend` (homepage and login) was
migrated into the Vue application with measured visual and behavioural
parity. The static design is a read-only reference: its files were never
modified, and their SHA-256 hashes were verified before and after the phase.

> **Owner-approved wording (2026-10-07).** Parity now runs against an in-repo
> copy of the design, `tests/e2e/parity/reference/` (all 19 files copied
> byte-identical from `D:\VTH-Frontend`, which stays untouched). The copy
> differs from the original only by wording the owner approved on a
> line-by-line review page, and the same text changed in the app:
> - the hero title, now "টিউটরের অপেক্ষা নয়, / শেখা হোক নিজের মতো" (first
>   "ক্লাসে যা বোঝেনি, / ঘরে বসেই বুঝে নিক"; changed again by the owner on
>   2026-11-03, together with the hero paragraph, which no longer quotes a
>   price, and the page title that repeats the hero title);
> - the title of step 4 in "How it works" (2026-11-03), now "তবুও বুঝতে না
>   পারলে, গোড়া থেকে শুরু।" (its text is unchanged);
> - the hero tag, now "অন্যভাবে বোঝায়";
> - the search hint, now "যেমন খুঁজতে পারেন";
> - the page title.
>
> The design (CSS, layout and images) and the `0.001` threshold are unchanged,
> with one owner-approved addition (2026-10-27): a credit strip below the
> download section, on the homepage only. It names who gave technical support
> (Department of Information and Communication Engineering, DIU) and who is
> the patron (Consumers Association of Bangladesh, CAB), each beside its logo.
> It is built from the design's own tokens in `resources/css/home/partners.css`;
> the identical markup, CSS (`assets/css/partners.css`) and logo files
> (`assets/img/partner-*`, the same derivatives the app serves) are in the
> in-repo reference, so parity still compares like with like. That adds 13
> files to the copy (the stylesheet and 12 logo files); the original 19 are
> otherwise as described above.
>
> **Transparent logo (owner request, 2026-10-27).** The approved `vth-logo.png`
> was not transparent: a gray checkerboard (two grays, 13.8 px squares) was
> baked into its pixels, so the logo showed a gray box everywhere. The
> checkerboard was removed with a matte that computes each edge pixel's real
> transparency against the gray of its own square, keeps the artwork colours,
> and gives transparent pixels the nearest artwork colour so resizing leaves no
> gray fringe. The same file replaces `resources/images/originals/vth-logo.png`
> and `tests/e2e/parity/reference/assets/img/vth-logo.png` (the old one stays in
> git history), and the derivatives were regenerated. The artwork, its
> proportions and its size on every page are unchanged.
>
> **Hero title width (owner request, 2026-11-03).** The new two-line hero
> title ("টিউটরের অপেক্ষা নয়, / শেখা হোক নিজের মতো") wrapped to four lines at
> the desktop layout, because `.hero h1` was `max-width: 15ch`, sized for the
> first wording, and `ch` scales with the font, so a smaller font would not
> have helped. The box is now `17.5ch` (each line has about 9% to spare; the
> font size is unchanged), and at 340 px and below the title is `2rem`
> instead of the 34.4 px minimum, because its second line was 11 px too wide
> at 320 px. The same two rules are in the reference's `hero.css`. Measured at
> 320 to 1920 px: two lines everywhere, in Bangla; the English wording was
> chosen to fit the same box.
>
> **Hero picture: school name (owner request, 2026-11-03).** The sign above the
> school door in `hero-student-app.jpg` named the school "চিকলানতী"; the owner
> asked for "শৈলকুপা". Only that word was repainted: the old word was erased
> from the sign's near-black (neutral pixels only, so the girl's ear and hair
> are untouched) and the new word was set in the same size, weight, left edge
> and headline height, shaped by the browser (Nirmala UI, 27 px, light stroke
> and blur to match the picture's softness). The rest of the sign (the words
> hidden behind the girl and "প্রাথমিক বিদ্যালয়") is unchanged. Outside the
> edited box the picture differs from the old one by 0.3 of 255 on average
> (saved at JPEG quality 100). The same file replaces
> `resources/images/originals/hero-student-app.jpg` and
> `tests/e2e/parity/reference/assets/img/hero-student-app.jpg` (the old one
> stays in git history), and the derivatives were regenerated.
> The Bangla copy is therefore verbatim from the approved HTML, except for
> these owner-approved lines.

> **Phase 1C update.** The login part of this migration was intentionally
> replaced by password sign-in (`/login` for guardians and students,
> `/staff/login` for staff, `/account`, `/account/password`). The OTP, resend,
> profile-picker and welcome components, the `/__visual/login/*` fixture route
> and the login parity tests were retired; `AuthLayout` and the VTH identity
> are unchanged apart from brand-panel copy that no longer promised
> "no password". The homepage sections below are unchanged.

## What was migrated

| Static source | Vue / Laravel |
| --- | --- |
| `index.html` header, mega menus, search overlay, drawer, footer, back-to-top | `layouts/PublicLayout.vue`, `components/site/*` |
| `index.html` sections (hero … download) | `components/home/*`, composed by `pages/HomePage.vue` in the approved order |
| `login.html` | `layouts/AuthLayout.vue`, `components/auth/*`, `components/forms/OtpCodeInput.vue`, `pages/auth/LoginPage.vue` |
| Inline icon sprites (two pages) | `components/ui/IconSprite.vue` (one sprite, only icons in use) + `AppIcon.vue` |
| `assets/js/main.js`, `login.js` | Component logic, `composables/*`, `directives/reveal.ts`, `stores/theme.ts`, `utils/*` |
| `assets/css/*.css` | `resources/css/**` (see below) |
| `assets/img/*` | `resources/images/originals` (byte-identical) + `resources/images/derived` |
| Google Fonts link | Self-hosted Hind Siliguri (`resources/fonts/hind-siliguri`) |
| All visible Bengali copy | `resources/js/i18n/locales/bn/*.json` (verified verbatim against the source) |

## CSS

The approved stylesheets were split programmatically (PostCSS) so rule text
is unchanged, then imported by the component that uses them. Route-specific
CSS is only loaded with its route chunk.

| File | Source | Loaded by |
| --- | --- | --- |
| `base/tokens.css` | `tokens.css` (byte-identical) | global |
| `base/fonts.css` | Google Fonts CSS with local URLs | global |
| `base/base.css` | `base.css` | global |
| `base/shared.css` | `.icon-btn`, theme toggle, `.store-card`, `@keyframes fade-up` + Phase 1B helpers | global |
| `site/header.css`, `search.css`, `drawer.css` | `header.css` | `PublicLayout` |
| `site/footer.css`, `back-to-top.css` | `sections2.css` | `PublicLayout` |
| `home/hero.css`, `ticker.css` | `hero.css` | hero, ticker |
| `home/how.css`, `subjects.css`, `features.css`, `demo.css` | `sections.css` | matching sections |
| `home/packages.css`, `impact.css`, `guidelines.css`, `testimonials.css`, `faq.css`, `download.css` | `sections2.css` | matching sections |
| `auth/login.css` | `login.css` | `AuthLayout` |

Declarations: 2,237 in the source stylesheets (excluding tokens), 2,141 after
the split. The 96 removed declarations belong to 33 selectors that matched no
element in the approved markup (for example `.hero__apps`, `.store-btn`,
`.story__play`, `.logo__mark`) or duplicated shared rules in `login.css`.

### Conflicts resolved

| Conflict | Resolution |
| --- | --- |
| `.step` meant homepage cards and hidden login steps (`display: none`) | Login classes renamed `.auth-step*`; homepage keeps `.step*` |
| `.icon-btn`, `.theme-toggle`, `.sun`, `.moon` defined twice with different values | One definition in `shared.css`; login's surface background is the `.icon-btn--surface` variant |
| `login.css` set page-wide `body { min-height: 100vh }` | Removed; `.auth` already sets `min-height: 100vh` inside `AuthLayout` |
| `#otpErr` id selector | `.otp-err` class |
| Demo "কেন? " was CSS `content` (not translatable) | Real `<b class="exam__why-label">` text with the same styles |
| Vue condenses whitespace containing a newline between elements, dropping two approved spaces in the OTP step (before "বদলান" and before the resend timer, about 3 px each) | Explicit `{{ ' ' }}` in `OtpStep.vue` and `ResendCountdown.vue`. A scan of 318 homepage text runs at 1440 and 640 px found no other offset above 0.5 px (the demo explanation differs by 0.34 px because "কেন?" is a real element instead of CSS `content`) |
| Inline `style=""` (testimonials lede, rating icon, sprite) and inline `onclick` | Classes (`.stories-head__lede`, `.dl-rating__icon`, `.icon-sprite`) and router links |

## Components

Shared: `IconSprite`, `AppIcon`, `ThemeToggle`, `LanguageSwitcher`,
`ComingSoonLink`, `SectionHeading`, `StoreBadge`, `ResponsiveImage`.
Site: `SiteHeader`, `NavigationDropdown`, `SearchOverlay`, `MobileDrawer`,
`SiteFooter`, `BackToTop`. Home: `HeroSection` (with stats), `LessonTicker`,
`HowItWorksSection`, `SubjectsSection`, `FeaturesCarousel`, `DemoExamSection`,
`PackagesSection`, `VTHImpactSection`, `SubjectGuidelinesSection`,
`TestimonialsSection`, `FAQSection`, `DownloadCTA`. Auth: `LoginSteps`,
`PhoneStep`, `OtpStep`, `ResendCountdown`, `ProfileStep`, `WelcomeStep`,
`OtpCodeInput`. Section-specific cards stay inside their section.

Every timer, interval, animation frame, observer and document/window listener
is removed on unmount (covered by Vitest).

## Fonts

Hind Siliguri 400/500/600/700, subsets bengali, latin-ext and latin — the same
twelve WOFF2 files the approved design requests from Google Fonts, with the
same `unicode-range` and `font-display: swap`. Licence: SIL Open Font License
1.1 with no Reserved Font Name (`resources/fonts/hind-siliguri/OFL.txt`);
provenance and hashes in `SOURCE.md`. The runtime makes no request to Google.

## Images

Originals are copied byte-identical to `resources/images/originals` and never
served. `php scripts/images/build-derivatives.php` writes responsive WebP and
fallback derivatives (no upscaling, aspect ratio preserved) plus a manifest.
`ResponsiveImage` renders `<picture>` with `srcset`/`sizes`, intrinsic
`width`/`height`, lazy loading below the fold and `fetchpriority="high"` for
the hero and header logo. The wrapper is `display: contents`, so the design's
`object-fit`/`object-position` rules apply unchanged.

| Image | Original | Largest derivative (WebP) | Smallest derivative (WebP) |
| --- | --- | --- | --- |
| hero-student-app.jpg | 547.0 KB | 1376 px: 76.5 KB | 640 px: 27.3 KB |
| siblings-shared-phone.jpg | 609.2 KB | 1200 px: 69.3 KB | 480 px: 18.2 KB |
| students-school.jpg | 548.8 KB | 1200 px: 52.4 KB | 480 px: 19.6 KB |
| study-group-textbook.jpg | 639.4 KB | 1200 px: 64.8 KB | 480 px: 19.5 KB |
| teacher-classroom.jpg | 679.2 KB | 1200 px: 83.6 KB | 480 px: 22.4 KB |
| vth-logo.png | 1,669.0 KB | 480 px: 36.2 KB | 120 px: 2.4 KB |

## Translations

- Bangla is the source (`locales/bn`); English drafts live in `locales/en`.
  Missing English keys fall back to Bangla. The full side-by-side list for
  review is `docs/english-copy-review.md`.
- Every Bangla string was checked against the approved HTML and scripts:
  498 strings, all verbatim except new-by-design strings (not-found page,
  language switch, coming-soon labels, the pending-sign-in notice, and a few
  accessible names).
- Numbers use `Intl.NumberFormat` (`bn-BD` / `en-BD`): ৳১,১৮৮ in Bangla,
  ৳1,188 in English; question counters, timers and the footer year follow.
- Changing language updates `<html lang>`, the document title, description
  and Open Graph tags. Server metadata (`lang/*/web.php`) and client metadata
  (`locales/*/meta.json`) are kept identical by `MetadataParityTest`.

## Routes and metadata

| Route | Response |
| --- | --- |
| `/` | Vue shell, homepage metadata |
| `/login` | Vue shell, login metadata, `noindex` |
| `/index.html`, `/login.html` | 301 to `/`, `/login` |
| `/__visual/login/{state}` | Local and testing only (see below) |
| any other public path | 404 with the not-found page and `noindex` |
| unknown `/api/*` | JSON 404 envelope |

Shell pages start no session and set no cookies.

## Login visual fixtures

`/__visual/login/{phone|phone-error|loading|otp|otp-error|profile|welcome}`
renders each approved login state with sample data for visual and component
tests. Safeguards:

1. The route is registered only when `APP_ENV` is `local` or `testing`.
2. `EnsureVisualFixturesEnabled` answers 404 in any other environment.
3. The client registers the route only when the server-rendered marker
   `<meta name="vth-visual-fixtures">` is present.
4. No session, cookie, token, user, database connection or real OTP.

`VisualFixturesTest` boots the application as production and asserts that the
route is not registered and every fixture address returns 404.

The normal `/login` page starts at the phone step, validates the number and
states that sign-in will be connected in the next phase; it never simulates a
sent or verified code and never shows profiles.

## Accessibility changes (visual design unchanged)

- Mobile drawer: `inert` while closed, focus trap, focus moves to the close
  button and returns to the burger, collapsed groups are inert.
- Search dialog: `inert` while closed, `aria-modal` while open, focus trap,
  input focused after the design's 60 ms, focus restored on close.
- Mega menus: disclosure pattern with `aria-controls`, ArrowDown/Up, Home/End,
  Escape returns focus, closing when focus leaves.
- Focus into fading panels (mega menus, search, drawer) uses `focusWhenReady`,
  which retries each frame until the `visibility` transition allows focus,
  instead of relying on a fixed delay.
- Guideline tabs: full ARIA tabs pattern with roving `tabindex` and arrow keys.
- FAQ: `aria-controls`, labelled regions, collapsed answers inert.
- Ticker: duplicate copy hidden from assistive technology and the tab order;
  the pause button keeps one label and uses `aria-pressed` (the reference
  switched to a mismatched "সার্কুলার" label).
- Animated counters are hidden from screen readers; the final value is announced.
- Unavailable links: `role="link"`, `aria-disabled`, focusable, "Coming soon"
  in their accessible name; they never navigate or jump.
- Icon-only controls have accessible names; SVG icons are `aria-hidden`.
- Features carousel track is a labelled, keyboard-focusable region.
- Package "not included" features and before/after prices have text for
  screen readers.

## Intentional visible differences

| Difference | Why |
| --- | --- |
| Language switch in the header and the login top bar | Required language selection; excluded from parity screenshots via `data-parity-exclude` and tested separately |
| Newsletter button reads "শীঘ্রই চালু হচ্ছে" and the form is disabled | Owner decision O-3; the form's box is masked in the footer parity screenshot, layout still compared |
| Notice after a valid phone number on `/login` | Sign-in is not connected until Phase 1C; appears only after submitting |

## Parity method

Playwright runs two projects against the same Chromium build (headless shell
151.0.7922.34): `reference` serves the in-repo copy
`tests/e2e/parity/reference/` read-only (see the note at the top) and captures
each region; `parity` renders the Vue candidate in the same state and
compares with `maxDiffPixelRatio: 0.001` and `threshold: 0.2`.

Determinism: identical viewport and device-scale factor, fonts loaded (the
reference's Google Fonts requests are answered with the same self-hosted
files), images decoded, scroll-through to trigger reveals and lazy images, and
matched pointer/keyboard interactions so focus rings and hover states are
equivalent. Four harness rules came out of investigating the first run; none
changes the tolerance:

| Rule | Why |
| --- | --- |
| The page clock is installed **and paused**; time only moves through `clock.runFor()` | `clock.install()` alone lets fake time flow at real speed, so the slower side ran further into the demo autoplay |
| Each capture waits (in real time) until every finite animation and transition has finished | Scroll reveals run on the real clock; a transform still settling left text at a different sub-pixel offset |
| `[data-parity-exclude]` is also injected as a stylesheet before capturing | The screenshot `style` option alone did not reliably hide the language switch |
| Login captures scroll through the page and wait for every image to decode (both sides) | The art photo is lazy-loaded and below the first screen at narrow widths; 13 login captures failed intermittently because the reference had not loaded it yet (an empty panel in the expected image) |
| Login fixture states set mouse focus modality before the step focuses a control (mouse pressed on the back link, released elsewhere) | The reference reaches those states by clicking a focusable button, so its programmatic focus shows no ring; clicking empty space left the candidate in a state where Chromium drew one |
| The login art photo is masked in login captures (both sides) | Same reason as the impact photos: 1,063 of the differing pixels at 640 px were lossy-derivative detail inside it |
| The four impact-section photographs are masked in the `09-impact` capture (both sides) | They are served as the optimised WebP derivatives instead of the original JPEGs. At 760 px, 1,326 of the 1,328 differing pixels were inside the photos (limit 883); card borders, text and positions matched. A mask is drawn at each image's own box, so image position and size are still compared. The hero photo is not masked: text overlays it and it passes |
| Chromium runs with `--disable-lcd-text` in the two parity projects | Chromium picked subpixel (LCD) or grayscale text anti-aliasing from environment heuristics: the same reference DOM rendered LCD text when served from the candidate's origin and grayscale from its own, and swapping only the CSS packaging changed it again, with no computed-style difference. Grayscale on both sides compares layout, colour and glyph shapes |

The first run also found a real defect, fixed in the app: `<picture>` uses
`display: contents`, so its `<source>` children became flex items and added the
container's gap (the header logo sat 10 px to the right). `shared.css` now sets
`.vth-picture > source { display: none; }`.

Matrix: 14 homepage regions × 7 viewports (1440, 1100, 900, 760, 640, 420,
375) × light/dark, plus reduced motion at 1440/760/375; 7 login states ×
7 viewports × light/dark.

## Parity results

Final run: **230 passed** (115 reference captures, 115 comparisons; 238 homepage
region screenshots and 98 login screenshots), `maxDiffPixelRatio: 0.001`,
`threshold: 0.2`, unchanged throughout.

| Homepage width | Light | Dark | Reduced motion (light) |
| --- | --- | --- | --- |
| 1440 px | pass | pass | pass |
| 1100 px | pass | pass | — |
| 900 px | pass | pass | — |
| 760 px | pass | pass | pass |
| 640 px | pass | pass | — |
| 420 px | pass | pass | — |
| 375 px | pass | pass | pass |

| Login state (light / dark) | 1440 | 1100 | 900 | 760 | 640 | 420 | 375 |
| --- | --- | --- | --- | --- | --- | --- | --- |
| phone | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ |
| phone-error | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ |
| loading | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ |
| otp | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ |
| otp-error | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ |
| profile | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ |
| welcome | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ | ✓ / ✓ |

How it got there (every failure was inspected before anything changed):

1. First run: the header logo sat 10 px right (the `<source>` gap, fixed in
   the app); flowing fake time, unhidden switcher, settling reveals and LCD
   text anti-aliasing were harness issues (see the rules above).
2. 210 / 230: impact photos (lossy derivatives) and a reference art photo not
   yet loaded at capture.
3. 226 / 230: two approved spaces dropped by Vue whitespace condensing (fixed
   in the app), focus-modality mismatch in fixture driving, art photo detail.
4. 230 / 230.

Screenshots are written to the git-ignored `storage/playwright/` and are
regenerated from the reference copy on every run; no baselines are committed.
