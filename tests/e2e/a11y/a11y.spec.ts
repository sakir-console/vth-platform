import AxeBuilder from '@axe-core/playwright';
import { expect, type Page, test, type TestInfo } from '@playwright/test';

import { routeGoogleFonts } from '../support/browser';

/**
 * Accessibility.
 *
 * 1. Every surface must pass all automated WCAG 2.1 A/AA rules (axe), except
 *    colour contrast.
 * 2. Colour contrast: some approved design tokens fall below 4.5:1 (reported
 *    for the owner's decision; the palette is not changed without approval).
 *    The migration must not introduce any contrast failure that the approved
 *    static design does not already have, in the same state.
 * 3. Keyboard and focus behaviour that automated rules cannot cover.
 *
 * Reduced motion is emulated so every revealed element is fully visible.
 */
const TAGS = ['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'];
const REFERENCE_URL = 'http://127.0.0.1:5190';

interface ContrastFailure {
    target: string;
    text: string;
    colours: string;
}

async function violations(page: Page, include?: string) {
    let builder = new AxeBuilder({ page }).withTags(TAGS).disableRules(['color-contrast']);

    if (include !== undefined) {
        builder = builder.include(include);
    }

    const results = await builder.analyze();

    return results.violations.map((violation) => ({
        id: violation.id,
        impact: violation.impact,
        help: violation.help,
        targets: violation.nodes.slice(0, 12).map((node) => node.target.join(' ')),
    }));
}

async function contrastFailures(page: Page, include?: string): Promise<ContrastFailure[]> {
    let builder = new AxeBuilder({ page }).withRules(['color-contrast']);

    if (include !== undefined) {
        builder = builder.include(include);
    }

    const results = await builder.analyze();

    return results.violations.flatMap((violation) =>
        violation.nodes.map((node) => {
            const data = (node.any[0]?.data ?? {}) as {
                fgColor?: string;
                bgColor?: string;
                contrastRatio?: number;
                fontSize?: string;
                fontWeight?: string;
            };

            return {
                target: node.target.join(' '),
                text: node.html
                    .replace(/<[^>]+>/g, ' ')
                    .replace(/\s+/g, ' ')
                    .trim()
                    .slice(0, 60),
                colours: `${data.fgColor} on ${data.bgColor} (${data.contrastRatio}:1, ${data.fontSize} ${data.fontWeight})`,
            };
        }),
    );
}

async function attach(testInfo: TestInfo, name: string, value: unknown): Promise<void> {
    await testInfo.attach(name, { body: JSON.stringify(value, null, 2), contentType: 'application/json' });
}

/** Candidate contrast failures must be a subset of the approved design's failures in the same state. */
async function expectNoNewContrastFailures(
    testInfo: TestInfo,
    candidate: ContrastFailure[],
    reference: ContrastFailure[],
): Promise<void> {
    await attach(testInfo, 'contrast-candidate.json', candidate);
    await attach(testInfo, 'contrast-reference.json', reference);

    const known = new Set(reference.map((failure) => `${failure.text}|${failure.colours}`));
    const introduced = candidate.filter((failure) => !known.has(`${failure.text}|${failure.colours}`));

    expect(introduced, 'contrast failures not present in the approved design').toEqual([]);
}

test.describe('accessibility', () => {
    test.beforeEach(async ({ page }) => {
        await page.emulateMedia({ reducedMotion: 'reduce' });
        await page.setViewportSize({ width: 1440, height: 900 });
    });

    test('homepage', async ({ page }) => {
        await page.goto('/');
        await page.locator('#faq').waitFor();

        expect(await violations(page)).toEqual([]);
    });

    test('homepage in dark theme', async ({ page }) => {
        await page.emulateMedia({ reducedMotion: 'reduce', colorScheme: 'dark' });
        await page.addInitScript(() => localStorage.setItem('vth-theme', 'dark'));
        await page.goto('/');
        await page.locator('#faq').waitFor();

        expect(await violations(page)).toEqual([]);
    });

    test('mobile drawer (open)', async ({ page }) => {
        await page.setViewportSize({ width: 375, height: 812 });
        await page.goto('/');
        await page.getByRole('button', { name: 'মেনু', exact: true }).click();
        await page.getByRole('button', { name: 'ভিটিএইচ কী' }).click();

        expect(await violations(page, '#site-drawer')).toEqual([]);
    });

    test('search dialog (open)', async ({ page }) => {
        await page.goto('/');
        await page.getByRole('button', { name: 'সার্চ করুন' }).click();

        expect(await violations(page, '#searchPanel')).toEqual([]);
    });

    test('guideline tabs', async ({ page }) => {
        await page.goto('/');

        expect(await violations(page, '#guideline')).toEqual([]);
    });

    test('FAQ', async ({ page }) => {
        await page.goto('/');

        expect(await violations(page, '#faq')).toEqual([]);
    });

    for (const [name, url] of [
        ['login phone step', '/login'],
        ['OTP step fixture', '/__visual/login/otp'],
        ['OTP error fixture', '/__visual/login/otp-error'],
        ['profile picker fixture', '/__visual/login/profile'],
        ['welcome fixture', '/__visual/login/welcome'],
    ] as const) {
        test(name, async ({ page }) => {
            await page.goto(url);
            await page.locator('.auth').waitFor();

            expect(await violations(page)).toEqual([]);
        });
    }

    for (const theme of ['light', 'dark'] as const) {
        test(`homepage adds no colour-contrast failures beyond the approved design (${theme})`, async ({
            page,
        }, testInfo) => {
            await page.emulateMedia({ reducedMotion: 'reduce', colorScheme: theme });
            await page.addInitScript((selected) => localStorage.setItem('vth-theme', selected), theme);
            await routeGoogleFonts(page);

            await page.goto(`${REFERENCE_URL}/index.html`);
            await page.locator('#faq').waitFor();
            const reference = await contrastFailures(page);

            await page.goto('/');
            await page.locator('#faq').waitFor();
            const candidate = await contrastFailures(page);

            await expectNoNewContrastFailures(testInfo, candidate, reference);
        });
    }

    test('login error state adds no colour-contrast failures beyond the approved design', async ({
        page,
    }, testInfo) => {
        await routeGoogleFonts(page);

        await page.goto(`${REFERENCE_URL}/login.html`);
        await page.locator('#formPhone button[type="submit"]').click();
        const reference = await contrastFailures(page, '.auth__card');

        await page.goto('/__visual/login/phone-error');
        await page.locator('.auth').waitFor();
        const candidate = await contrastFailures(page, '.auth__card');

        await expectNoNewContrastFailures(testInfo, candidate, reference);
    });

    test('the page language is declared and follows the language switch', async ({ page }) => {
        await page.goto('/');
        await expect(page.locator('html')).toHaveAttribute('lang', 'bn');

        await page.getByRole('button', { name: 'Switch to English' }).click();
        await expect(page.locator('html')).toHaveAttribute('lang', 'en');
    });

    test('the first Tab reaches a visible skip link', async ({ page }) => {
        await page.goto('/');
        await page.keyboard.press('Tab');

        const skip = page.getByRole('link', { name: 'মূল কনটেন্টে যান' });
        await expect(skip).toBeFocused();
        await expect(skip).toBeInViewport();
    });

    test('keyboard focus is always visible', async ({ page }) => {
        await page.goto('/');

        for (let index = 0; index < 25; index += 1) {
            await page.keyboard.press('Tab');

            const style = await page.evaluate(() => {
                const element = document.activeElement as HTMLElement | null;

                if (element === null || element === document.body) {
                    return null;
                }

                const computed = getComputedStyle(element);

                return {
                    label: element.getAttribute('aria-label') ?? element.textContent?.trim().slice(0, 30),
                    outline: computed.outlineStyle !== 'none' && parseFloat(computed.outlineWidth) > 0,
                    shadow: computed.boxShadow !== 'none',
                };
            });

            expect(style, 'focus moved to an element').not.toBeNull();
            expect(style!.outline || style!.shadow, `visible focus on "${style!.label}"`).toBe(true);
        }
    });

    test('icon-only buttons have accessible names', async ({ page }) => {
        await page.goto('/');

        const unnamed = await page.evaluate(() =>
            Array.from(document.querySelectorAll('button'))
                .filter((button) => (button.textContent ?? '').trim() === '' && !button.getAttribute('aria-label'))
                .map((button) => button.outerHTML.slice(0, 80)),
        );

        expect(unnamed).toEqual([]);
    });
});
