import { type Page, test, type TestInfo } from '@playwright/test';

import {
    capture,
    HOME_SECTIONS,
    isReference,
    preparePage,
    type PrepareOptions,
    scrollThrough,
    settleCounters,
    THEMES,
    VIEWPORTS,
    waitForContent,
    waitForImages,
} from '../support/browser';

/**
 * Homepage parity: every region of the approved static page (reference) and
 * the Vue homepage (candidate) is captured in identical, frozen states and
 * compared per region.
 */
const REDUCED_MOTION_VIEWPORTS = [1440, 760, 375] as const;

async function openHome(page: Page, testInfo: TestInfo, options: PrepareOptions): Promise<void> {
    await preparePage(page, options);
    await page.goto(isReference(testInfo) ? '/index.html' : '/');
    await waitForContent(page, '#faq');
    await page.waitForTimeout(250); // let IntersectionObservers deliver their first entries
    await page.clock.runFor(3000); // counters finish; the demo reveals question 1's answer
    await settleCounters(page, 2000); // a late counter still finishes; both pages end at the same page time
    await scrollThrough(page); // scroll reveals and lazy images
    await waitForImages(page);
    await page.clock.runFor(100); // flush animation-frame work queued while scrolling
}

for (const width of VIEWPORTS) {
    for (const theme of THEMES) {
        test(`home ${width}px ${theme}`, async ({ page }, testInfo) => {
            await openHome(page, testInfo, { width, theme });

            for (const section of HOME_SECTIONS) {
                await capture(
                    page,
                    testInfo,
                    `home-${width}-${theme}-${section.name}`,
                    page.locator(section.selector),
                    {
                        mask: section.mask,
                    },
                );
            }
        });
    }
}

for (const width of REDUCED_MOTION_VIEWPORTS) {
    test(`home ${width}px light reduced-motion`, async ({ page }, testInfo) => {
        await openHome(page, testInfo, { width, theme: 'light', reducedMotion: true });

        for (const section of HOME_SECTIONS) {
            await capture(
                page,
                testInfo,
                `home-${width}-light-reduced-${section.name}`,
                page.locator(section.selector),
                { mask: section.mask },
            );
        }
    });
}
