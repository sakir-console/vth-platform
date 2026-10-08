import { expect, type Page, test } from '@playwright/test';

import { captureShot, type Lang, setLanguage, type Shot } from './capture';
import { plannedPhone } from './plan';
import { type Account, as, secrets } from './world';

/**
 * The manual's screenshot specs run only through `npm run help:screenshots`
 * (VTH_HELP_SHOTS=1); `npm run test:e2e` lists them as skipped.
 */
export function onlyForHelpScreenshots(): void {
    test.skip(process.env.VTH_HELP_SHOTS !== '1', 'Manual screenshots: run `npm run help:screenshots`.');
}

/** One test per planned screenshot, so one failing screen never stops the others. */
export function shotTest(shot: Shot): void {
    test(shot.id, async ({ page }) => {
        test.setTimeout(240_000);
        expect(shot.phone === true, `"${shot.id}" has a phone image exactly when the plan gives it one`).toBe(
            plannedPhone(shot.id),
        );
        await page.emulateMedia({ colorScheme: 'light', reducedMotion: 'reduce' });
        // Leaving an editor with unsaved changes asks first; the screens are left without saving.
        page.on('dialog', (dialog) => void dialog.accept());
        const converter = await page.context().newPage();
        const captured = await captureShot(page, converter, shot, secrets());

        for (const image of captured) {
            console.log(`${image.file} ${image.width}x${image.height} ${(image.bytes / 1024).toFixed(1)} KB`);
        }
    });
}

/** Signs in as the account (or out, for null) and switches the interface to the language. */
export async function enter(page: Page, who: Account | null, lang: Lang): Promise<void> {
    await as(page, who);
    await setLanguage(page, lang);
}

/** Opens a page of the application and waits for its main heading. */
export async function open(page: Page, path: string): Promise<void> {
    await page.goto(path);
    await expect(page.getByRole('heading', { level: 1 }).first()).toBeVisible();
}

/**
 * Hides the rows of a shared list (every institute's, every author's) that
 * do not belong to the example world, as a fresh installation would show
 * it; rows are kept when their markup names one of the markers (an id in a
 * link or a picture address, or a name).
 */
export async function keepOnly(page: Page, rows: string, markers: string[]): Promise<void> {
    await page.evaluate(
        ([selector, keep]) => {
            let hidden = 0;

            for (const row of document.querySelectorAll<HTMLElement>(selector)) {
                if (!keep.some((marker) => row.outerHTML.includes(marker))) {
                    row.style.setProperty('display', 'none', 'important');
                    hidden += 1;
                }
            }

            // Page counts would still count the hidden rows.
            if (hidden > 0) {
                for (const pages of document.querySelectorAll<HTMLElement>('main nav.p-pagination')) {
                    pages.style.setProperty('display', 'none', 'important');
                }
            }
        },
        [rows, markers] as const,
    );
}
