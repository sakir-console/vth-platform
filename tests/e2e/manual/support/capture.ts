import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, join, resolve } from 'node:path';

import { expect, type Locator, type Page } from '@playwright/test';

import { call } from '../../support/full-stack';

/**
 * Screenshot capture for the in-app user manual (/help): every screen is
 * staged once per language, cropped to its useful region, converted to WebP
 * in the browser (canvas, no packages) and recorded in the manifest
 * resources/js/help/shots.json that the help pages read.
 *
 *   public/help-shots/<lang>/<id>.webp        desktop, 1280 px wide
 *   public/help-shots/<lang>/<id>.phone.webp  phone, 390 px wide (when planned)
 *
 * Before every capture, mobile numbers and EIINs on the page are blanked, and
 * the visible region is checked: no test markers, no password of the example
 * world, no mobile number and no EIIN, in text or in any non-password field.
 */
export type Lang = 'bn' | 'en';

export const LANGS: readonly Lang[] = ['bn', 'en'];
export const DESKTOP = { width: 1280, height: 800 } as const;
export const PHONE = { width: 390, height: 844 } as const;
export const MAX_HEIGHT = 1400;
/** Space kept below the last element when a capture ends at an element. */
const END_GAP = 16;
export const SHOTS_DIR = resolve('public/help-shots');
export const MANIFEST_PATH = resolve('resources/js/help/shots.json');

const TARGET_BYTES = 120 * 1024;
const QUALITIES = [0.82, 0.74, 0.66, 0.58, 0.5];

/** Text that must never appear in a manual screenshot. */
const FORBIDDEN: readonly RegExp[] = [
    /\be2e\b/i,
    /ই-টু-ই/,
    /test only/i,
    /\.invalid\b/i,
    /পরীক্ষামূলক/,
    /\btest(s|ing)?\b/i,
];

/** The fixture Global Admin's test-only display name, shown on a real admin page as the example admin's name. */
const FIXTURE_NAMES: Record<string, string> = {
    'Test Global Admin (test only)': 'ফারহানা ইসলাম',
};

export interface ShotSize {
    w: number;
    h: number;
}

export interface ManifestEntry extends ShotSize {
    phone?: ShotSize;
}

export type Manifest = Record<Lang, Record<string, ManifestEntry>>;

export interface Shot {
    /** The planned screenshot id (file name and manifest key). */
    id: string;
    /** Also capture a phone image. */
    phone?: boolean;
    /** Signs in (or out) and brings the page to the screen in the current language. Called once per language. */
    stage: (page: Page, lang: Lang) => Promise<void>;
    /** The region to capture (phone: the phone width); by default the panel body, the sign-in form or main. */
    region?: (page: Page, phone: boolean) => Locator;
    /** Space kept around a chosen region, in CSS pixels (default 16; none for the default region). */
    pad?: number;
    /** The tallest capture, in CSS pixels (default 1400). */
    maxHeight?: number;
    /** The tallest phone capture, when it differs from `maxHeight`. */
    phoneMaxHeight?: number;
    /** The capture ends just below this element (what follows it is not part of the step). */
    until?: (page: Page, phone: boolean) => Locator;
    /** When the height limit cuts the page, it ends below the last whole element matching this selector instead. */
    snap?: string;
    /** Runs right before each capture, after the page settled (both widths). */
    tidy?: (page: Page) => Promise<void>;
    /**
     * Stage once, in Bangla, then switch to English with the page's own
     * language button: for a state a reload would not show again (an answer
     * just given). The lesson's own words stay Bangla, as in the app.
     */
    switchInPage?: boolean;
}

export interface Captured {
    id: string;
    lang: Lang;
    file: string;
    bytes: number;
    width: number;
    height: number;
}

/**
 * The panel body (menu and page); on a sign-in screen its form side only, at
 * both widths (the brand panel beside it is decoration, and its points are
 * not features of the app); else main.
 */
function defaultRegion(page: Page): Locator {
    // In document order the panel body comes before the main element inside it.
    return page.locator('.panel-body, main.auth .auth__panel, main:not(.auth)').first();
}

/**
 * A Bangladeshi mobile number (01, then 3 to 9, then 8 digits) in Latin or
 * Bangla digits: 01712345678, +8801712345678, +880 1712-345678 or
 * 01712 345678. The example world's numbers are random but valid, so they
 * could belong to real people: none may appear in a published screenshot.
 */
const MOBILE_SOURCE = '(?<![0-9০-৯])(?:\\+?[8৮][8৮][0০][ -]?|[0০])[1১][3-9৩-৯][0-9০-৯]{2}[ -]?[0-9০-৯]{6}(?![0-9০-৯])';

/**
 * A six-digit EIIN of the example world. eiin() invents them all from 9,
 * outside the range issued to real schools, but they still look real, so
 * every one on screen is blanked as well.
 */
const EIIN_SOURCE = '(?<![0-9০-৯])[9৯][0-9০-৯]{5}(?![0-9০-৯])';

/**
 * Visibly blanks every mobile number and EIIN shown on the page, in text and
 * in form fields: a mobile number keeps only its operator (017••••••••), an
 * EIIN becomes ••••••.
 */
async function maskNumbers(page: Page): Promise<void> {
    await page.evaluate(
        ([mobileSource, eiinSource]) => {
            const lastEight = (number: string) => {
                let left = 8;

                return [...number]
                    .reverse()
                    .map((character) => {
                        if (left > 0 && /[0-9০-৯]/.test(character)) {
                            left -= 1;

                            return '•';
                        }

                        return character;
                    })
                    .reverse()
                    .join('');
            };
            const mask = (value: string) =>
                value.replace(new RegExp(mobileSource, 'g'), lastEight).replace(new RegExp(eiinSource, 'g'), '••••••');
            const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);

            for (let node = walker.nextNode(); node !== null; node = walker.nextNode()) {
                const masked = mask(node.nodeValue ?? '');

                if (masked !== node.nodeValue) {
                    node.nodeValue = masked;
                }
            }

            for (const field of document.querySelectorAll<HTMLInputElement | HTMLTextAreaElement>('input, textarea')) {
                if (
                    !(field instanceof HTMLInputElement && field.type === 'password') &&
                    field.value !== mask(field.value)
                ) {
                    field.value = mask(field.value);
                }
            }
        },
        [MOBILE_SOURCE, EIIN_SOURCE] as const,
    );
}

export function readManifest(): Manifest {
    if (!existsSync(MANIFEST_PATH)) {
        return { bn: {}, en: {} };
    }

    const parsed = JSON.parse(readFileSync(MANIFEST_PATH, 'utf8')) as Partial<Manifest>;

    return { bn: parsed.bn ?? {}, en: parsed.en ?? {} };
}

function sorted<T>(record: Record<string, T>): Record<string, T> {
    return Object.fromEntries(
        Object.keys(record)
            .sort()
            .map((key) => [key, record[key]!]),
    );
}

function writeManifest(manifest: Manifest): void {
    mkdirSync(dirname(MANIFEST_PATH), { recursive: true });
    writeFileSync(MANIFEST_PATH, `${JSON.stringify({ bn: sorted(manifest.bn), en: sorted(manifest.en) }, null, 4)}\n`);
}

function record(lang: Lang, id: string, entry: ManifestEntry): void {
    const manifest = readManifest();
    manifest[lang][id] = entry;
    writeManifest(manifest);
}

/** Sets the interface language (browser storage, and the account's preference when signed in) and the light theme. */
export async function setLanguage(page: Page, lang: Lang): Promise<void> {
    if (!page.url().startsWith('http://127.0.0.1:8010')) {
        await page.goto('/up');
    }

    await page.evaluate((selected) => {
        localStorage.setItem('vth-locale', selected);
        localStorage.setItem('vth-theme', 'light');
    }, lang);

    if ((await call(page, 'GET', '/api/v1/me')).status() === 200) {
        const saved = await call(page, 'PATCH', '/api/v1/me/preferences', { locale: lang });
        expect(saved.ok(), `the account's language is set to ${lang} (${saved.status()})`).toBeTruthy();
    }
}

/** Network quiet, no loading notice, fonts and pictures ready, two frames drawn. */
export async function settle(page: Page): Promise<void> {
    await page.waitForLoadState('networkidle').catch(() => undefined);
    await expect(page.locator('p.p-empty[role="status"]')).toHaveCount(0, { timeout: 20_000 });
    // Pictures that load when they come into view (slides, the media library) are scrolled past once.
    await page.evaluate(async () => {
        const start = window.scrollY;
        const end = Math.min(document.documentElement.scrollHeight, start + 2400);

        for (let y = start; y < end; y += Math.max(200, window.innerHeight - 100)) {
            window.scrollTo(0, y);
            await new Promise((done) => setTimeout(done, 120));
        }

        window.scrollTo(0, start);
    });
    await page.waitForLoadState('networkidle').catch(() => undefined);
    await page.evaluate(async () => {
        for (const image of document.images) {
            image.loading = 'eager';
        }

        await document.fonts.ready;
        await Promise.race([
            Promise.all(
                [...document.images]
                    .filter((image) => !image.complete)
                    .map((image) => new Promise((done) => image.addEventListener('load', done, { once: true }))),
            ),
            new Promise((done) => setTimeout(done, 4000)),
        ]);
        await new Promise<void>((done) => requestAnimationFrame(() => requestAnimationFrame(() => done())));
    });
    await page.waitForLoadState('networkidle').catch(() => undefined);
}

/**
 * Hides rows and list items of the test-only fixture accounts (never present
 * in production) and shows the fixture Global Admin under an example name.
 */
async function scrubFixtures(page: Page): Promise<void> {
    await page.evaluate((names) => {
        for (const element of document.querySelectorAll<HTMLElement>('tbody tr, li')) {
            const text = element.textContent ?? '';

            if (/\(test only\)|\.invalid\b/i.test(text) && !Object.keys(names).some((name) => text.includes(name))) {
                element.style.setProperty('display', 'none', 'important');
            }
        }

        const walker = document.createTreeWalker(document.body, NodeFilter.SHOW_TEXT);

        for (let node = walker.nextNode(); node !== null; node = walker.nextNode()) {
            for (const [from, to] of Object.entries(names)) {
                if (node.nodeValue?.includes(from)) {
                    node.nodeValue = node.nodeValue.split(from).join(to);
                }
            }
        }
    }, FIXTURE_NAMES);
}

/** Fails when the region shows a test marker or a password of the example world. */
async function guard(region: Locator, id: string, secrets: readonly string[]): Promise<void> {
    const seen = await region.evaluate((element) => {
        const fields = [...element.querySelectorAll<HTMLInputElement | HTMLTextAreaElement>('input, textarea')]
            .filter((field) => !(field instanceof HTMLInputElement && field.type === 'password'))
            .map((field) => field.value);

        return { text: (element as HTMLElement).innerText, fields };
    });
    const all = [seen.text, ...seen.fields].join('\n');

    for (const pattern of FORBIDDEN) {
        const match = pattern.exec(all);
        expect(match, `"${id}" shows the test marker "${match?.[0]}"`).toBeNull();
    }

    for (const secret of secrets) {
        expect(all.includes(secret), `"${id}" shows a password`).toBe(false);
    }

    const mobile = new RegExp(MOBILE_SOURCE).exec(all);
    expect(mobile, `"${id}" shows the mobile number "${mobile?.[0]}"`).toBeNull();

    const eiin = new RegExp(EIIN_SOURCE).exec(all);
    expect(eiin, `"${id}" shows the EIIN "${eiin?.[0]}"`).toBeNull();
}

const UNSTUCK = 'data-help-unstuck';

/** Bottom-stuck bars (a sticky save bar) go back into the flow for a full-page capture. */
async function releaseBottomBars(page: Page): Promise<void> {
    await page.evaluate((marker) => {
        for (const element of document.querySelectorAll<HTMLElement>('body *')) {
            const style = getComputedStyle(element);

            if (style.position === 'sticky' && style.bottom !== 'auto' && style.top === 'auto') {
                element.setAttribute(marker, element.style.getPropertyValue('position'));
                element.style.setProperty('position', 'static', 'important');
            }
        }
    }, UNSTUCK);
}

async function restoreBottomBars(page: Page): Promise<void> {
    await page.evaluate((marker) => {
        for (const element of document.querySelectorAll<HTMLElement>(`[${marker}]`)) {
            const previous = element.getAttribute(marker) ?? '';
            element.removeAttribute(marker);

            if (previous === '') {
                element.style.removeProperty('position');
            } else {
                element.style.setProperty('position', previous);
            }
        }
    }, UNSTUCK);
}

/** PNG to WebP with a canvas in a blank page of the same browser; the smallest quality step under the target. */
async function toWebp(converter: Page, png: Buffer): Promise<Buffer> {
    let best: Buffer | null = null;

    for (const quality of QUALITIES) {
        const dataUrl = await converter.evaluate(
            async ([base64, q]) => {
                const image = new Image();
                image.src = `data:image/png;base64,${base64}`;
                await image.decode();
                const canvas = document.createElement('canvas');
                canvas.width = image.naturalWidth;
                canvas.height = image.naturalHeight;
                canvas.getContext('2d')!.drawImage(image, 0, 0);

                return canvas.toDataURL('image/webp', q);
            },
            [png.toString('base64'), quality] as const,
        );
        expect(dataUrl.startsWith('data:image/webp;base64,'), 'the browser encodes WebP').toBe(true);
        best = Buffer.from(dataUrl.slice('data:image/webp;base64,'.length), 'base64');

        if (best.length <= TARGET_BYTES) {
            break;
        }
    }

    return best!;
}

async function grab(
    page: Page,
    converter: Page,
    shot: Shot,
    phone: boolean,
    secrets: readonly string[],
): Promise<{ webp: Buffer; size: ShotSize }> {
    await settle(page);
    await page.mouse.move(0, 0);

    // No focus ring in the picture.
    await page.evaluate(() => (document.activeElement as HTMLElement | null)?.blur?.());

    await scrubFixtures(page);

    if (shot.tidy) {
        await shot.tidy(page);
    }

    await maskNumbers(page);

    const chosen = shot.region?.(page, phone);
    const region = chosen ?? defaultRegion(page);
    await expect(region, `the region of "${shot.id}"`).toBeVisible();
    await guard(region, shot.id, secrets);
    await releaseBottomBars(page);

    try {
        const box = await region.evaluate((element) => {
            const rect = element.getBoundingClientRect();

            return {
                x: rect.left + window.scrollX,
                y: rect.top + window.scrollY,
                width: rect.width,
                height: rect.height,
                pageWidth: document.documentElement.clientWidth,
                pageHeight: document.documentElement.scrollHeight,
            };
        });
        // A sticky header is drawn where the page is scrolled to; at the top it stays above the region.
        await page.evaluate(() => window.scrollTo(0, 0));
        const pad = chosen ? (shot.pad ?? 16) : 0;
        // Without padding the crop starts on the region's first whole pixel: no sliver of a neighbour (the sign-in
        // screens' brand panel) at the left edge.
        const x = Math.max(0, pad === 0 ? Math.ceil(box.x) : Math.floor(box.x - pad));
        const y = Math.max(0, Math.floor(box.y - pad));
        const right = Math.min(box.pageWidth, Math.ceil(box.x + box.width + pad));
        const cut = y + ((phone ? shot.phoneMaxHeight : undefined) ?? shot.maxHeight ?? MAX_HEIGHT);
        let bottom = Math.min(box.pageHeight, Math.ceil(box.y + box.height + pad), cut);

        if (shot.until) {
            const end = await shot
                .until(page, phone)
                .evaluate((element) => element.getBoundingClientRect().bottom + window.scrollY);
            bottom = Math.min(bottom, Math.ceil(end + END_GAP));
        }

        if (shot.snap && bottom === cut) {
            // The height limit cuts through the page: end below the last block that is still whole.
            const whole = await region.evaluate(
                (element, [selector, limit]) =>
                    Math.max(
                        0,
                        ...[...element.querySelectorAll(selector)]
                            .map((item) => item.getBoundingClientRect().bottom + window.scrollY)
                            .filter((end) => end <= limit),
                    ),
                [shot.snap, cut - END_GAP] as const,
            );

            if (whole > y) {
                bottom = Math.ceil(whole + END_GAP);
            }
        }

        const clip = { x, y, width: right - x, height: bottom - y };
        const png = await page.screenshot({
            fullPage: true,
            clip,
            animations: 'disabled',
            caret: 'hide',
            scale: 'css',
        });

        return { webp: await toWebp(converter, png), size: { w: clip.width, h: clip.height } };
    } finally {
        await restoreBottomBars(page);
    }
}

function save(lang: Lang, file: string, webp: Buffer): string {
    const path = join(SHOTS_DIR, lang, file);
    mkdirSync(dirname(path), { recursive: true });
    writeFileSync(path, webp);

    return path;
}

/**
 * Captures one planned screenshot in Bangla and English (desktop, and phone
 * when planned) and records it in the manifest.
 */
export async function captureShot(
    page: Page,
    converter: Page,
    shot: Shot,
    secrets: readonly string[],
): Promise<Captured[]> {
    const captured: Captured[] = [];

    for (const [index, lang] of LANGS.entries()) {
        await page.setViewportSize(DESKTOP);

        if (shot.switchInPage && index > 0) {
            await page.locator(`button.lang-switch[lang="${lang}"]`).first().click();
        } else {
            await shot.stage(page, lang);
        }

        await expect(page.locator('html'), `"${shot.id}" is shown in ${lang}`).toHaveAttribute('lang', lang);

        const desktop = await grab(page, converter, shot, false, secrets);
        save(lang, `${shot.id}.webp`, desktop.webp);
        captured.push({
            id: shot.id,
            lang,
            file: `${lang}/${shot.id}.webp`,
            bytes: desktop.webp.length,
            width: desktop.size.w,
            height: desktop.size.h,
        });
        const entry: ManifestEntry = { ...desktop.size };

        if (shot.phone) {
            await page.setViewportSize(PHONE);
            const phone = await grab(page, converter, shot, true, secrets);
            save(lang, `${shot.id}.phone.webp`, phone.webp);
            captured.push({
                id: `${shot.id}.phone`,
                lang,
                file: `${lang}/${shot.id}.phone.webp`,
                bytes: phone.webp.length,
                width: phone.size.w,
                height: phone.size.h,
            });
            entry.phone = phone.size;
            await page.setViewportSize(DESKTOP);
        }

        record(lang, shot.id, entry);
    }

    return captured;
}
