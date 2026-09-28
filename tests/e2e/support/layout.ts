import type { Page } from '@playwright/test';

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
