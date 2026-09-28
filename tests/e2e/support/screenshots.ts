import { existsSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { join, resolve } from 'node:path';

import type { Page } from '@playwright/test';

import { horizontalOverflow, type OverflowReport } from './layout';

/**
 * Review screenshots for a phase, kept under storage/playwright/screenshots
 * (gitignored) so a person can cross-check each surface after a run. Every
 * capture is saved at a desktop and a phone width with a manifest entry, and
 * writeIndex() turns the manifest into a self-contained index.html that
 * works from file://. Not a parity comparison: nothing is asserted here.
 */
export const SCREENSHOT_ROOT = resolve('storage/playwright/screenshots');
export const SCREENSHOT_WIDTHS = [1440, 375] as const;
export const SCREENSHOT_HEIGHT = 900;

export interface CaptureOptions {
    phase: number;
    /** Short identifier, turned into the file slug. */
    name: string;
    /** What the screenshot shows, for the caption. */
    title: string;
    /** Who is looking at the page (Institute Admin, Instructor, Student, Guardian, …). */
    role: string;
}

export interface ManifestEntry {
    seq: number;
    file: string;
    title: string;
    role: string;
    url: string;
    width: number;
}

/** The horizontal overflow measured at one review width, for the caller to assert. */
export interface CaptureMeasurement extends OverflowReport {
    width: number;
}

export function phaseDir(phase: number): string {
    return join(SCREENSHOT_ROOT, `phase-${phase}`);
}

function manifestPath(phase: number): string {
    return join(phaseDir(phase), 'manifest.json');
}

export function readManifest(phase: number): ManifestEntry[] {
    const path = manifestPath(phase);

    return existsSync(path) ? (JSON.parse(readFileSync(path, 'utf8')) as ManifestEntry[]) : [];
}

function slugify(name: string): string {
    const slug = name
        .toLowerCase()
        .replace(/[^a-z0-9]+/g, '-')
        .replace(/^-+|-+$/g, '');

    return slug === '' ? 'screen' : slug.slice(0, 60);
}

/** Clears this phase's folder only, at the start of a run. */
export function resetPhase(phase: number): void {
    rmSync(phaseDir(phase), { recursive: true, force: true });
    mkdirSync(phaseDir(phase), { recursive: true });
}

async function settle(page: Page): Promise<void> {
    await page.waitForLoadState('networkidle');
    await page.evaluate(async () => {
        await document.fonts.ready;
        await new Promise<void>((done) => requestAnimationFrame(() => requestAnimationFrame(() => done())));
    });
}

const UNSTUCK = 'data-capture-unstuck';

/**
 * A full-page capture keeps the layout viewport, so an element stuck to the
 * bottom of the viewport (a sticky save bar) is drawn once at the first
 * screen's bottom edge, over whatever sits there in the long image. For the
 * capture only, every bottom-stuck sticky element is returned to its place in
 * the flow (position: static); restoreBottomBars() puts the page back.
 * Fixed overlays are left alone: they have no place in the flow.
 */
async function releaseBottomBars(page: Page): Promise<void> {
    await page.evaluate((marker) => {
        for (const element of document.querySelectorAll<HTMLElement>('body *')) {
            const style = getComputedStyle(element);

            if (style.position === 'sticky' && style.bottom !== 'auto' && style.top === 'auto') {
                const previous = element.style.getPropertyValue('position');
                const priority = element.style.getPropertyPriority('position');
                element.setAttribute(marker, JSON.stringify([previous, priority]));
                element.style.setProperty('position', 'static', 'important');
            }
        }
    }, UNSTUCK);
}

async function restoreBottomBars(page: Page): Promise<void> {
    await page.evaluate((marker) => {
        for (const element of document.querySelectorAll<HTMLElement>(`[${marker}]`)) {
            const [previous, priority] = JSON.parse(element.getAttribute(marker) ?? '["",""]') as [string, string];
            element.removeAttribute(marker);

            if (previous === '') {
                element.style.removeProperty('position');
            } else {
                element.style.setProperty('position', previous, priority);
            }
        }
    }, UNSTUCK);
}

/**
 * Saves full-page PNGs of the current page at each review width, as
 * phase-<N>/<NN>-<slug>-<width>.png, then restores the previous viewport.
 * Returns the horizontal overflow measured at each width (asserted by the caller).
 */
export async function capture(page: Page, options: CaptureOptions): Promise<CaptureMeasurement[]> {
    const dir = phaseDir(options.phase);
    mkdirSync(dir, { recursive: true });

    const manifest = readManifest(options.phase);
    const seq = manifest.reduce((highest, entry) => Math.max(highest, entry.seq), 0) + 1;
    const prefix = `${String(seq).padStart(2, '0')}-${slugify(options.name)}`;
    const previous = page.viewportSize();
    const url = new URL(page.url()).pathname;
    const measurements: CaptureMeasurement[] = [];

    try {
        for (const width of SCREENSHOT_WIDTHS) {
            await page.setViewportSize({ width, height: SCREENSHOT_HEIGHT });
            // Park the pointer in the top-left corner (outside every
            // control) so no hover state from the last click is captured.
            await page.mouse.move(0, 0);
            await settle(page);
            measurements.push({ width, ...(await horizontalOverflow(page)) });
            await releaseBottomBars(page);

            const file = `${prefix}-${width}.png`;
            await page.screenshot({ path: join(dir, file), fullPage: true, animations: 'disabled', caret: 'hide' });
            manifest.push({ seq, file, title: options.title, role: options.role, url, width });
        }
    } finally {
        await restoreBottomBars(page);

        if (previous !== null) {
            await page.setViewportSize(previous);
        }
    }

    writeFileSync(manifestPath(options.phase), `${JSON.stringify(manifest, null, 4)}\n`);

    return measurements;
}

/** The widths at which a captured page scrolled horizontally, naming the elements wider than the viewport. */
export function overflowProblems(measurements: CaptureMeasurement[]): string[] {
    return measurements
        .filter((measurement) => measurement.overflow > 0)
        .map(
            (measurement) =>
                `${measurement.overflow}px overflow at ${measurement.width}px: ${measurement.offenders.join(', ')}`,
        );
}

function escapeHtml(value: string): string {
    return value
        .replace(/&/g, '&amp;')
        .replace(/</g, '&lt;')
        .replace(/>/g, '&gt;')
        .replace(/"/g, '&quot;')
        .replace(/'/g, '&#39;');
}

/** Writes phase-<N>/index.html from the manifest: one figure per image, relative sources only. */
export function writeIndex(phase: number, heading: string): void {
    const entries = [...readManifest(phase)].sort((a, b) => a.seq - b.seq || b.width - a.width);
    const figures = entries
        .map((entry) => {
            const caption = [String(entry.seq).padStart(2, '0'), entry.title, entry.role, entry.url, `${entry.width}px`]
                .map(escapeHtml)
                .join(' · ');
            const file = escapeHtml(entry.file);

            return [
                `<figure class="shot shot--w${entry.width}">`,
                `<a href="${file}"><img src="${file}" alt="${escapeHtml(entry.title)} (${entry.width}px)" loading="lazy"></a>`,
                `<figcaption>${caption}</figcaption>`,
                '</figure>',
            ].join('');
        })
        .join('\n');

    const html = `<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width, initial-scale=1">
<title>${escapeHtml(heading)}</title>
<style>
:root { color-scheme: light dark; --bg: #f6f7f9; --card: #fff; --text: #1d2330; --muted: #5b6474; --line: #d9dde4; }
@media (prefers-color-scheme: dark) { :root { --bg: #14171c; --card: #1d2129; --text: #e8eaee; --muted: #a2a9b6; --line: #333a46; } }
* { box-sizing: border-box; }
body { margin: 0; padding: 24px 16px 48px; background: var(--bg); color: var(--text); font: 15px/1.5 system-ui, "Segoe UI", "Noto Sans Bengali", sans-serif; }
header { max-width: 1400px; margin: 0 auto 24px; }
h1 { margin: 0 0 4px; font-size: 1.5rem; }
header p { margin: 0; color: var(--muted); }
main { max-width: 1400px; margin: 0 auto; display: grid; gap: 20px; grid-template-columns: repeat(auto-fill, minmax(min(100%, 420px), 1fr)); align-items: start; }
.shot { margin: 0; background: var(--card); border: 1px solid var(--line); border-radius: 10px; overflow: hidden; }
.shot a { display: block; max-height: 520px; overflow: hidden; border-bottom: 1px solid var(--line); background: #fff; }
.shot--w375 a { max-width: 260px; margin: 0 auto; border-left: 1px solid var(--line); border-right: 1px solid var(--line); }
.shot img { display: block; width: 100%; height: auto; }
figcaption { padding: 10px 12px; font-size: 0.875rem; color: var(--muted); overflow-wrap: anywhere; }
</style>
</head>
<body>
<header>
<h1>${escapeHtml(heading)}</h1>
<p>Generated at ${escapeHtml(new Date().toISOString())} · ${entries.length} images · click an image to open it at full size</p>
</header>
<main>
${figures}
</main>
</body>
</html>
`;

    mkdirSync(phaseDir(phase), { recursive: true });
    writeFileSync(join(phaseDir(phase), 'index.html'), html);
}
