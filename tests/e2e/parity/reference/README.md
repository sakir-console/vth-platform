# ভিটিএইচ (Virtual Tutorial Home) — Landing Page

A responsive Bengali landing page for Virtual Tutorial Home (VTH) — a learning-support
layer over the NCTB primary textbook, built for low-data, offline and shared-phone use.
Static HTML, CSS and vanilla JavaScript — no build step, no dependencies.

## Running it

Any static server works:

```bash
npx serve -l 5175 .
```

Then open <http://localhost:5175>. A `.claude/launch.json` config is included for the
built-in preview runner.

## Structure

```
index.html                 Whole page + inline SVG icon sprite
assets/css/tokens.css      Design tokens (colour, type, spacing, motion) + dark theme
assets/css/base.css        Reset, buttons, chips, cards, section headers, utilities
assets/css/header.css      Sticky header, mega dropdowns, search overlay, mobile drawer
assets/css/hero.css        Hero (full-bleed art + scrim), stat strip, live ticker
assets/css/sections.css    Steps, categories, feature carousel, demo exam
assets/css/sections2.css   Packages, mentors, guideline tabs, stories, FAQ, CTA, footer
assets/css/partners.css    Credit strip (owner request 2026-10-27, added in this copy only)
assets/js/main.js          All behaviour, one guarded IIFE per feature
```

## Design system

Everything is driven by custom properties in `tokens.css`. **No component hard-codes a
colour** — dark mode is purely a token override block, so re-theming means editing one
file.

- Brand `#3730ff`, accent `#ff6a00`, gold `#ffc400`
- Surfaces alternate `--bg` → `--bg-alt` → `--bg-muted` down the page, with two
  full-dark sections (`--ink-bg`) for the demo exam and the download CTA
- Type scale is fluid (`clamp()`), so there are no font-size media queries
- Spacing scale `--sp-1` … `--sp-24`; sections use `--section-y`
- Font: Hind Siliguri (Google Fonts), with a Bengali-capable system fallback stack

## Behaviour

| Feature | Notes |
|---|---|
| Theme toggle | Persists to `localStorage`, honours `prefers-color-scheme`, applied pre-paint to avoid a flash |
| Sticky header | Shrinks and gains a border past 24px, scroll handler is rAF-throttled |
| Mega dropdowns | Hover with a close delay on pointer, click-toggle for keyboard/touch, closes on outside click and Escape |
| Mobile drawer | Slide-in panel with scrim, accordion sub-nav, body scroll lock, auto-closes past 1100px |
| Search overlay | Opens via the icon or the `/` key, Escape to close |
| Scroll reveal | `IntersectionObserver`, staggered via `--reveal-delay` |
| Stat counters | Count up on first view, output in Bengali numerals |
| Circular ticker | Track is duplicated in JS for a seamless loop; pauses on hover and via a pause button (`aria-pressed`); the clone is `aria-hidden` |
| Feature carousel | Scroll-snap rail with arrow nav and dot pagination; card step and per-view count are measured from the DOM, so CSS stays the source of truth and dots recompute on resize |
| Demo exam | Auto-plays through 4 questions and grades clicks; live countdown timer |
| Tabs / FAQ | Guideline tabs and a single-open FAQ accordion, both grid-row animated |

## Responsive

Breakpoints at 1180 / 1100 / 1024 / 900 / 820 / 760 / 640 / 420 / 380px.

- Desktop nav collapses to the burger drawer at 1100px
- Feature carousel shows 3 cards → 2 → 1; arrows hide below 900px
- The package row becomes a horizontal snap-scroll rail below 760px
- Hero scrim is side-weighted on desktop, uniform once the copy centres below 900px

## Accessibility

Skip link, focus-visible rings, `aria-expanded` on every disclosure, `aria-modal` on the
search dialog, labelled icon buttons, and a full `prefers-reduced-motion` block that
disables autoplay, counters and reveal animations.

## Notes

Content is placeholder copy written for this template. Links point at `#` — wire them to
real routes. Mentor photos are initial-based gradient tiles; swap in real images by
replacing `.mentor__photo`.
