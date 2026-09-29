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
            // Chromium rounds a region's scroll width to whole pixels, so at the very end a table whose text makes
            // it a fraction of a pixel wider still hides that fraction (a ratio such as 0.996, varying with the
            // run's names). 0.99 allows under a pixel on a cell and still fails an action left out of view.
            await expect(action).toBeInViewport({ ratio: 0.99, timeout: 250 });
        }, 'arrow keys bring the row action into view').toPass({ timeout: 10_000 });
        await expect(region).toHaveAttribute('data-more-start', '');
    } finally {
        await region.evaluate((element) => element.scrollTo({ left: 0 }));

        if (previous !== null) {
            await page.setViewportSize(previous);
        }
    }
}
