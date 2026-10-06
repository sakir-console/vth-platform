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

/**
 * At 375 px a `.data-table--cards` table is stacked into one card per row
 * instead of scrolling sideways: its wrapper has no horizontal overflow, every
 * given cell or control lies wholly inside the wrapper's visible box, and each
 * labelled cell shows its column name before the value. The previous viewport
 * is restored afterwards.
 */
export async function expectStackedOnPhone(page: Page, table: Locator, targets: Locator[]): Promise<void> {
    const previous = page.viewportSize();
    await page.setViewportSize({ width: 375, height: 812 });

    try {
        await expect(table).toHaveClass(/\bdata-table--cards\b/);
        const wrap = table.locator('xpath=..');
        await expect
            .poll(() => wrap.evaluate((element) => element.scrollWidth - element.clientWidth), {
                message: 'the table does not scroll sideways at 375 px',
            })
            .toBeLessThanOrEqual(1);
        await expect(wrap).not.toHaveAttribute('data-more-end', '');

        for (const target of targets) {
            const placement = await target.evaluate((element) => {
                const box = element.getBoundingClientRect();
                const outer = element.closest('.data-table-wrap')!.getBoundingClientRect();
                const cell = element.closest('td[data-label], th[data-label]');

                return {
                    inside: box.width > 0 && box.left >= outer.left - 0.5 && box.right <= outer.right + 0.5,
                    label: cell === null ? null : getComputedStyle(cell, '::before').content,
                    text: (element.textContent ?? '').trim().slice(0, 40),
                };
            });
            expect(placement.inside, `“${placement.text}” lies inside the table at 375 px`).toBe(true);

            if (placement.label !== null) {
                expect(placement.label, `the cell of “${placement.text}” names its column`).not.toBe('none');
            }
        }
    } finally {
        if (previous !== null) {
            await page.setViewportSize(previous);
        }
    }
}

/**
 * At 1440 and 375 px every fieldset's legend lies inside the fieldset's box,
 * below its top border, however many lines a long legend wraps to (a legend
 * on the border would let wrapped text cross the card's edge). The previous
 * viewport is restored afterwards.
 */
export async function expectLegendsInside(page: Page, fieldsets: Locator): Promise<void> {
    const previous = page.viewportSize();

    try {
        for (const width of [1440, 375]) {
            await page.setViewportSize({ width, height: 900 });
            const placements = await fieldsets.evaluateAll((elements) =>
                elements.map((fieldset) => {
                    const outer = fieldset.getBoundingClientRect();
                    const legend = fieldset.querySelector(':scope > legend')!.getBoundingClientRect();
                    const border = parseFloat(getComputedStyle(fieldset).borderTopWidth) || 0;

                    return {
                        text: (fieldset.querySelector(':scope > legend')!.textContent ?? '').trim().slice(0, 40),
                        inside:
                            legend.top >= outer.top + border - 0.5 &&
                            legend.bottom <= outer.bottom + 0.5 &&
                            legend.left >= outer.left - 0.5 &&
                            legend.right <= outer.right + 0.5,
                    };
                }),
            );
            expect(placements.length).toBeGreaterThan(0);

            for (const placement of placements) {
                expect(placement.inside, `the legend “${placement.text}” lies inside its card at ${width}px`).toBe(
                    true,
                );
            }
        }
    } finally {
        if (previous !== null) {
            await page.setViewportSize(previous);
        }
    }
}

/**
 * At 1440 and 375 px no word in the given elements is split across lines (a
 * squeezed column that breaks Bangla words, even inside a conjunct, or an
 * identifier such as a misconception key). Each whitespace-separated word's
 * line boxes must share one line. The previous viewport is restored afterwards.
 */
export async function expectWordsWhole(page: Page, elements: Locator): Promise<void> {
    const previous = page.viewportSize();

    try {
        for (const width of [1440, 375]) {
            await page.setViewportSize({ width, height: 900 });
            const split = await elements.evaluateAll((nodes) => {
                const broken: string[] = [];

                for (const element of nodes) {
                    const walker = document.createTreeWalker(element, NodeFilter.SHOW_TEXT);

                    for (let node = walker.nextNode(); node !== null; node = walker.nextNode()) {
                        const text = node.textContent ?? '';

                        for (const match of text.matchAll(/\S+/g)) {
                            const range = document.createRange();
                            range.setStart(node, match.index);
                            range.setEnd(node, match.index + match[0].length);
                            const tops = [...range.getClientRects()]
                                .filter((rect) => rect.width > 0)
                                .map((rect) => rect.top)
                                .sort((a, b) => a - b);
                            const lines = tops.filter((top, index) => index === 0 || top - tops[index - 1]! > 4);

                            if (lines.length > 1) {
                                broken.push(match[0]);
                            }
                        }
                    }
                }

                return broken;
            });
            expect(split, `words split across lines at ${width}px`).toEqual([]);
        }
    } finally {
        if (previous !== null) {
            await page.setViewportSize(previous);
        }
    }
}
