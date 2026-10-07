import { expect, type Locator, type Page, type TestInfo } from '@playwright/test';
import { readFileSync } from 'node:fs';
import { basename } from 'node:path';

/** Deterministic wall clock for timers, counters and the footer year. */
export const FIXED_TIME = new Date('2026-09-14T10:00:00+06:00');

export const VIEWPORTS = [1440, 1100, 900, 760, 640, 420, 375] as const;
export const VIEWPORT_HEIGHT = 900;
export const THEMES = ['light', 'dark'] as const;

export type Theme = (typeof THEMES)[number];

export const isReference = (testInfo: TestInfo): boolean => testInfo.project.name === 'reference';

/**
 * Elements added by the migration on purpose (the language switch). They are
 * removed from layout in parity screenshots only, so the rest of the page is
 * compared exactly; they are checked separately by the e2e tests.
 */
export const PARITY_STYLE = '[data-parity-exclude] { display: none !important; }';

const FONT_DIR = 'resources/fonts/hind-siliguri';

/**
 * The static reference loads Hind Siliguri from Google Fonts. Answer those
 * requests with the self-hosted copies of the same WOFF2 files and the same
 * @font-face rules, so reference and candidate render identical fonts and the
 * tests never depend on the network.
 */
export async function routeGoogleFonts(page: Page): Promise<void> {
    const css = readFileSync('resources/css/base/fonts.css', 'utf8').replace(
        /url\('\.\.\/\.\.\/fonts\/hind-siliguri\/([^']+)'\)/g,
        "url('https://fonts.gstatic.com/vth/$1')",
    );

    await page.route('https://fonts.googleapis.com/**', (route) =>
        route.fulfill({ status: 200, contentType: 'text/css; charset=utf-8', body: css }),
    );

    await page.route('https://fonts.gstatic.com/vth/**', (route) =>
        route.fulfill({
            status: 200,
            contentType: 'font/woff2',
            headers: { 'Access-Control-Allow-Origin': '*' },
            body: readFileSync(`${FONT_DIR}/${basename(new URL(route.request().url()).pathname)}`),
        }),
    );
}

export interface PrepareOptions {
    width: number;
    theme: Theme;
    reducedMotion?: boolean;
}

export async function preparePage(page: Page, { width, theme, reducedMotion = false }: PrepareOptions): Promise<void> {
    await page.setViewportSize({ width, height: VIEWPORT_HEIGHT });
    await page.emulateMedia({ colorScheme: theme, reducedMotion: reducedMotion ? 'reduce' : 'no-preference' });
    await page.addInitScript((selected) => {
        try {
            window.localStorage.setItem('vth-theme', selected);
            window.localStorage.setItem('vth-locale', 'bn');
        } catch {
            // ignore
        }
    }, theme);
    await routeGoogleFonts(page);
    await page.clock.install({ time: FIXED_TIME });
    // install() alone lets fake time flow at real speed, so a slower page would run
    // further ahead. Paused, page time only moves through clock.runFor().
    await page.clock.pauseAt(FIXED_TIME);
}

/** Poll with real Node timers; page timers stay paused (see preparePage). */
export async function waitUntil(page: Page, predicate: () => boolean, timeout = 20_000): Promise<void> {
    const started = Date.now();

    while (Date.now() - started < timeout) {
        if (await page.evaluate(predicate)) {
            return;
        }

        await page.waitForTimeout(50);
    }

    throw new Error(`Timed out waiting for: ${predicate.toString()}`);
}

/**
 * The hero counters start counting only when their IntersectionObserver reports the stats strip,
 * which a slow first page can deliver after the clock has already been run, so a capture could
 * land mid-count. Step the paused clock until every counter shows its final number (the
 * reference's data-count, the Vue page's screen-reader value), then top up to `budget` ms so both
 * pages always end at the same page time (the demo's countdown keeps ticking on that clock).
 */
export async function settleCounters(page: Page, budget: number): Promise<void> {
    let spent = 0;

    while (
        !(await page.evaluate(() => {
            const digits = (text: string) =>
                text.replace(/[০-৯]/g, (digit) => String('০১২৩৪৫৬৭৮৯'.indexOf(digit))).replace(/[^0-9]/g, '');
            const counters = Array.from(document.querySelectorAll<HTMLElement>('.stat__num'));

            return (
                counters.length > 0 &&
                counters.every((counter) => {
                    const target =
                        counter.dataset.count ??
                        digits(counter.parentElement?.querySelector('.sr-only')?.textContent ?? '');

                    return target !== '' && digits(counter.textContent ?? '') === target;
                })
            );
        }))
    ) {
        if (spent >= budget) {
            throw new Error(`The hero counters did not reach their final numbers within ${budget} ms of page time`);
        }

        await page.waitForTimeout(50); // real time: lets a late IntersectionObserver deliver its entry
        await page.clock.runFor(100);
        spent += 100;
    }

    if (spent < budget) {
        await page.clock.runFor(budget - spent);
    }
}

export async function waitForContent(page: Page, selector: string): Promise<void> {
    await page.locator(selector).first().waitFor({ state: 'attached' });
    await page.evaluate(() => document.fonts.ready.then(() => true));
}

/** Scroll through the page (triggers reveals and lazy images), then return to the top. */
export async function scrollThrough(page: Page): Promise<void> {
    const height = await page.evaluate(() => document.documentElement.scrollHeight);
    const step = Math.floor(VIEWPORT_HEIGHT * 0.6);

    for (let y = 0; y <= height; y += step) {
        await page.evaluate((top) => window.scrollTo({ top, behavior: 'instant' }), y);
        await page.waitForTimeout(40);
    }

    await page.evaluate(() => window.scrollTo({ top: 0, behavior: 'instant' }));
    await page.waitForTimeout(40);
}

/**
 * Wait (in real time) until every finite CSS animation and transition has finished.
 * Scroll reveals run on the real clock, not page.clock, so a capture taken while a
 * transform is still settling lands at a slightly different sub-pixel offset on
 * each side. Infinite animations are ignored.
 */
export async function waitForAnimationsToFinish(page: Page): Promise<void> {
    await waitUntil(page, () =>
        document
            .getAnimations()
            .every(
                (animation) =>
                    !Number.isFinite(Number(animation.effect?.getComputedTiming().endTime)) ||
                    animation.playState === 'finished',
            ),
    );
}

export async function waitForImages(page: Page): Promise<void> {
    await waitUntil(page, () => Array.from(document.images).every((image) => image.complete && image.naturalWidth > 0));
}

export interface CaptureOptions {
    mask?: string[];
}

/**
 * Reference project: write the approved design's capture.
 * Parity project: compare the candidate against that capture with the
 * configured tolerance (maxDiffPixelRatio 0.001, threshold 0.2).
 */
export async function capture(
    page: Page,
    testInfo: TestInfo,
    name: string,
    target: Locator,
    { mask = [] }: CaptureOptions = {},
): Promise<void> {
    const options = {
        animations: 'disabled' as const,
        caret: 'hide' as const,
        scale: 'css' as const,
        style: PARITY_STYLE,
        mask: mask.map((selector) => page.locator(selector)),
    };

    // Also injected as a stylesheet: the screenshot style option alone did not
    // reliably hide excluded elements in toHaveScreenshot captures.
    await page.addStyleTag({ content: PARITY_STYLE });
    await target.scrollIntoViewIfNeeded();
    await waitForAnimationsToFinish(page);

    if (isReference(testInfo)) {
        await target.screenshot({ ...options, path: testInfo.snapshotPath(`${name}.png`) });

        return;
    }

    await expect.soft(target).toHaveScreenshot(`${name}.png`, options);
}

export interface Section {
    name: string;
    selector: string;
    mask?: string[];
}

/** Homepage regions in the approved order; selectors exist in both reference and candidate. */
export const HOME_SECTIONS: Section[] = [
    { name: '01-header', selector: '#header' },
    { name: '02-hero', selector: '.hero' },
    { name: '03-ticker', selector: '#circulars' },
    { name: '04-how', selector: '#how' },
    { name: '05-subjects', selector: '#categories' },
    { name: '06-features', selector: '#features' },
    { name: '07-demo', selector: '#demo' },
    { name: '08-packages', selector: '#packages' },
    // Photos are lossy WebP derivatives of the original JPEGs; their boxes are still compared.
    { name: '09-impact', selector: '#mentors', mask: ['.mentor__photo img'] },
    { name: '10-guidelines', selector: '#guideline' },
    { name: '11-testimonials', selector: '#stories' },
    { name: '12-faq', selector: '#faq' },
    { name: '13-download', selector: '#download' },
    // The newsletter button intentionally reads "Coming soon": its box is masked, the layout is still compared.
    { name: '14-footer', selector: '.footer', mask: ['.news-form'] },
];
