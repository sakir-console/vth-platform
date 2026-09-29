import { expect, type Locator, type Page } from '@playwright/test';

export interface OverflowReport {
    /** Page scroll width minus the viewport width; positive means horizontal scrolling. */
    overflow: number;
    /** The innermost elements wider than the viewport, as `tag.class (width)`. */
    offenders: string[];
}

/**
 * Measures horizontal page overflow and names the elements causing it, so a
 * failure says which element is wider than the viewport instead of only by how much.
 */
export async function horizontalOverflow(page: Page): Promise<OverflowReport> {
    return page.evaluate(() => {
        const root = document.documentElement;
        const limit = root.clientWidth;
        const describe = (element: Element) => {
            const classes = [...element.classList].slice(0, 3).join('.');
            const width = Math.round(element.getBoundingClientRect().width);

            return `${element.tagName.toLowerCase()}${classes ? `.${classes}` : ''} (${width}px)`;
        };
        const wide = [...document.body.querySelectorAll('*')].filter((element) => {
            const box = element.getBoundingClientRect();

            return box.width > limit + 0.5;
        });
        // Innermost only: an element whose wide descendants are listed adds nothing.
        const innermost = wide.filter((element) => !wide.some((other) => other !== element && element.contains(other)));

        return { overflow: root.scrollWidth - limit, offenders: innermost.slice(0, 8).map(describe) };
    });
}

/**
 * At 375 px a wide table stays in its keyboard-scrollable region (Phase 1E),
 * and its row action must still be discoverable and reachable: the region
 * shows the end-edge scroll shadow while the action is out of view, and
 * arrow keys on the focused region bring the action into view. The region is
 * scrolled back and the previous viewport restored afterwards.
 */
export async function expectRowActionReachableOnPhone(page: Page, region: Locator, action: Locator): Promise<void> {
    const previous = page.viewportSize();
    await page.setViewportSize({ width: 375, height: 812 });

    try {
        await region.evaluate((element) => element.scrollTo({ left: 0 }));
        await region.scrollIntoViewIfNeeded();
        await expect(region, 'the table scrolls sideways at 375 px').toHaveAttribute('role', 'region');
        await expect(region).toHaveAttribute('data-more-end', '');
        await expect(action, 'the row action starts beyond the visible edge').not.toBeInViewport({ ratio: 1 });
        await expect.poll(() => region.evaluate((element) => getComputedStyle(element, '::after').opacity)).toBe('1');

        await region.focus();
        await expect(async () => {
            await page.keyboard.press('ArrowRight');
            // The action is a control inside a padded cell, never the cell itself: Chromium rounds a region's
            // scroll width to whole pixels, which can hide a fraction of a pixel at the table's very edge only.
            await expect(action).toBeInViewport({ ratio: 1, timeout: 250 });
        }, 'arrow keys bring the row action into view').toPass({ timeout: 10_000 });
        await expect(region).toHaveAttribute('data-more-start', '');
    } finally {
        await region.evaluate((element) => element.scrollTo({ left: 0 }));

        if (previous !== null) {
            await page.setViewportSize(previous);
        }
    }
}

export interface LottieBoxOptions {
    /** The canvas's expected height in px (the Studio thumbnail box is 10rem = 160 px). */
    height?: number;
    /** The widest the canvas may be, in px. */
    maxWidth?: number;
    /** The player's stage: a square no taller than 60vh. */
    square?: boolean;
}

/**
 * At 1440 and 375 px, a Lottie view keeps its animation inside its box: the
 * SVG lottie-web draws stays inside the canvas and keeps its aspect ratio
 * (`xMidYMid meet`), the canvas stays inside the view and the view inside its
 * container, and the page has no horizontal overflow. The previous viewport
 * is restored afterwards.
 */
export async function expectLottieContained(
    page: Page,
    view: Locator,
    container: Locator,
    options: LottieBoxOptions = {},
): Promise<void> {
    const previous = page.viewportSize();

    try {
        for (const width of [1440, 375]) {
            await page.setViewportSize({ width, height: 900 });
            await view.scrollIntoViewIfNeeded();
            const canvas = view.locator('.slide-anim__canvas');
            const svg = canvas.locator('svg').first();
            await expect(svg).toBeVisible();
            const [v, c, s, box] = await Promise.all([
                view.boundingBox(),
                canvas.boundingBox(),
                svg.boundingBox(),
                container.boundingBox(),
            ]);
            expect(v && c && s && box, `boxes at ${width}px`).toBeTruthy();
            const inside = (inner: typeof c, outer: typeof c) =>
                inner!.x >= outer!.x - 0.5 &&
                inner!.y >= outer!.y - 0.5 &&
                inner!.x + inner!.width <= outer!.x + outer!.width + 0.5 &&
                inner!.y + inner!.height <= outer!.y + outer!.height + 0.5;
            expect(inside(s, c), `the animation stays inside its canvas at ${width}px`).toBe(true);
            expect(inside(c, v), `the canvas stays inside the animation view at ${width}px`).toBe(true);
            expect(inside(v, box), `the animation view stays inside its container at ${width}px`).toBe(true);
            expect(await svg.getAttribute('preserveAspectRatio'), 'the animation is contained').toMatch(
                /^xMidYMid meet$/,
            );

            if (options.height !== undefined) {
                expect(Math.abs(c!.height - options.height), `canvas height at ${width}px`).toBeLessThanOrEqual(1);
            }

            if (options.maxWidth !== undefined) {
                expect(c!.width, `canvas width at ${width}px`).toBeLessThanOrEqual(options.maxWidth + 0.5);
            }

            if (options.square) {
                expect(Math.abs(c!.width - c!.height), `a square stage at ${width}px`).toBeLessThanOrEqual(1);
                expect(c!.height, `no taller than 60vh at ${width}px`).toBeLessThanOrEqual(900 * 0.6 + 0.5);
            }

            const overflow = await horizontalOverflow(page);
            expect(overflow.overflow, `horizontal overflow at ${width}px: ${overflow.offenders.join(', ')}`).toBe(0);
        }
    } finally {
        if (previous !== null) {
            await page.setViewportSize(previous);
        }
    }
}
