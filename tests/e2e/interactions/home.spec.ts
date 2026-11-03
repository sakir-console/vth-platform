import AxeBuilder from '@axe-core/playwright';
import { expect, type Page, test } from '@playwright/test';

import { FIXED_TIME, VIEWPORTS } from '../support/browser';

async function scrollToBottomAndBack(page: Page): Promise<void> {
    await page.evaluate(async () => {
        const height = document.documentElement.scrollHeight;

        for (let y = 0; y < height; y += 500) {
            window.scrollTo({ top: y, behavior: 'instant' });
            await new Promise((resolve) => setTimeout(resolve, 25));
        }

        window.scrollTo({ top: 0, behavior: 'instant' });
    });
}

test.describe('homepage', () => {
    test.beforeEach(async ({ page }) => {
        await page.setViewportSize({ width: 1440, height: 900 });
    });

    test('renders cleanly at every viewport: no console errors, broken images, overflow or external requests', async ({
        page,
    }) => {
        const problems: string[] = [];
        const external = new Set<string>();

        page.on('console', (message) => message.type() === 'error' && problems.push(`console: ${message.text()}`));
        page.on('pageerror', (error) => problems.push(`page error: ${error.message}`));
        page.on(
            'response',
            (response) => response.status() >= 400 && problems.push(`${response.status()} ${response.url()}`),
        );
        page.on('request', (request) => {
            const url = new URL(request.url());

            if (url.protocol.startsWith('http') && url.hostname !== '127.0.0.1') {
                external.add(url.origin);
            }
        });

        for (const width of VIEWPORTS) {
            await page.setViewportSize({ width, height: 900 });
            await page.goto('/');
            await page.locator('#faq').waitFor();
            await scrollToBottomAndBack(page);

            await expect
                .poll(() =>
                    page.evaluate(() =>
                        Array.from(document.images)
                            .filter((image) => !(image.complete && image.naturalWidth > 0))
                            .map((image) => image.currentSrc || image.src),
                    ),
                )
                .toEqual([]);

            const overflow = await page.evaluate(
                () => document.documentElement.scrollWidth - document.documentElement.clientWidth,
            );
            expect(overflow, `horizontal overflow at ${width}px`).toBeLessThanOrEqual(0);
        }

        expect(problems).toEqual([]);
        expect([...external], 'no runtime dependency on external hosts such as Google Fonts').toEqual([]);
    });

    test('keeps the approved section order and anchors', async ({ page }) => {
        await page.goto('/');

        const ids = await page.evaluate(() =>
            Array.from(document.querySelectorAll('main > section[id], main > div[id]')).map((node) => node.id),
        );

        expect(ids).toEqual([
            'circulars',
            'how',
            'categories',
            'features',
            'demo',
            'packages',
            'mentors',
            'guideline',
            'stories',
            'faq',
            'download',
        ]);
    });

    test('credits the technical partner and the patron above the footer, with their logos, in both languages', async ({
        page,
    }) => {
        await page.goto('/');
        const strip = page.locator('main > section.partners');
        await strip.scrollIntoViewIfNeeded();

        await expect(strip.locator('.partner__role')).toHaveText(['কারিগরি সহায়তায়:', 'পৃষ্ঠপোষকতায়:']);
        await expect(strip.locator('.partner__name')).toHaveText([
            'ডিপার্টমেন্ট অফ ইনফরমেশন এণ্ড কমিউনিকেশন ইন্জিনিয়ারিং, ডিআইইউ',
            'Consumers Association of Bangladesh (CAB)',
        ]);
        await expect(strip.locator('a, button')).toHaveCount(0);

        // Both logos load and sit on a white tile, beside their text, between the download section and the footer.
        const logos = await strip.locator('.partner__logo img').evaluateAll((images) =>
            images.map((image) => ({
                loaded: (image as HTMLImageElement).complete && (image as HTMLImageElement).naturalWidth > 0,
                width: image.getBoundingClientRect().width,
                tile: getComputedStyle(image.closest('.partner__logo')!).backgroundColor,
            })),
        );
        expect(logos).toHaveLength(2);
        expect(logos.every((logo) => logo.loaded && logo.width >= 60 && logo.tile === 'rgb(255, 255, 255)')).toBe(true);

        const order = await page.evaluate(() => {
            const strip = document.querySelector('main > section.partners')!;
            const download = document.querySelector('#download')!;
            const footer = document.querySelector('footer.footer')!;

            return {
                afterDownload: download.nextElementSibling === strip,
                beforeFooter: strip.getBoundingClientRect().bottom <= footer.getBoundingClientRect().top + 1,
                columns: getComputedStyle(strip.querySelector('.partners__list')!).gridTemplateColumns.split(' ')
                    .length,
            };
        });
        expect(order).toEqual({ afterDownload: true, beforeFooter: true, columns: 2 });

        // On a phone the two credits stack and nothing scrolls sideways.
        await page.setViewportSize({ width: 375, height: 800 });
        await strip.scrollIntoViewIfNeeded();
        const phone = await page.evaluate(() => ({
            columns: getComputedStyle(document.querySelector('.partners__list')!).gridTemplateColumns.split(' ').length,
            overflow: document.documentElement.scrollWidth - document.documentElement.clientWidth,
        }));
        expect(phone).toEqual({ columns: 1, overflow: 0 });
        await page.setViewportSize({ width: 1440, height: 900 });

        // In both themes the strip has no accessibility violations.
        for (const theme of ['light', 'dark']) {
            await page.evaluate((value) => document.documentElement.setAttribute('data-theme', value), theme);
            const results = await new AxeBuilder({ page })
                .include('.partners')
                .withTags(['wcag2a', 'wcag2aa', 'wcag21a', 'wcag21aa'])
                .analyze();
            expect(
                results.violations.map((violation) => violation.id),
                `axe, ${theme} theme`,
            ).toEqual([]);
        }

        // English: the same two credits with the English wording and logos that still load.
        await page.evaluate(() => localStorage.setItem('vth-locale', 'en'));
        await page.reload();
        const english = page.locator('main > section.partners');
        await english.scrollIntoViewIfNeeded();
        await expect(english.locator('.partner__role')).toHaveText(['Technical support:', 'Under the patronage of:']);
        await expect(english.locator('.partner__name')).toHaveText([
            'Department of Information and Communication Engineering, DIU',
            'Consumers Association of Bangladesh (CAB)',
        ]);
        await expect(english.locator('.partner__logo img').first()).toHaveAttribute('alt', /Department of Information/);
    });

    test('remembers the theme across reloads', async ({ page }) => {
        await page.emulateMedia({ colorScheme: 'light' });
        await page.goto('/');

        const html = page.locator('html');
        await expect(html).toHaveAttribute('data-theme', 'light');

        await page.locator('#header').getByRole('button', { name: 'থিম পরিবর্তন করুন' }).click();
        await expect(html).toHaveAttribute('data-theme', 'dark');
        expect(await page.evaluate(() => localStorage.getItem('vth-theme'))).toBe('dark');

        await page.reload();
        await expect(html).toHaveAttribute('data-theme', 'dark');
    });

    test('is Bangla by default; English can be selected and persists, updating lang and metadata', async ({ page }) => {
        await page.goto('/');

        const html = page.locator('html');
        await expect(html).toHaveAttribute('lang', 'bn');
        await expect(page).toHaveTitle('ভিটিএইচ — ক্লাসে যা বোঝেনি, ঘরে বসেই বুঝে নিক');

        await page.getByRole('button', { name: 'Switch to English' }).click();

        await expect(html).toHaveAttribute('lang', 'en');
        await expect(page).toHaveTitle("VTH — Didn't get it in class? Let them get it at home");
        await expect(page.locator('meta[name="description"]')).toHaveAttribute(
            'content',
            /Virtual Tutorial Home \(VTH\)/,
        );
        await expect(page.locator('meta[property="og:locale"]')).toHaveAttribute('content', 'en_GB');
        await expect(page.getByRole('heading', { level: 1 })).toContainText("Didn't get it in class?");
        await expect(page.locator('.pack__now').nth(1)).toHaveText('৳49');

        await page.reload();
        await expect(html).toHaveAttribute('lang', 'en');

        await page.getByRole('button', { name: 'বাংলায় দেখুন' }).click();
        await expect(html).toHaveAttribute('lang', 'bn');
        await expect(page.locator('.pack__now').nth(1)).toHaveText('৳৪৯');
    });

    test('mega dropdowns work with the keyboard', async ({ page }) => {
        await page.goto('/');

        const trigger = page
            .getByRole('navigation', { name: 'প্রধান মেনু' })
            .getByRole('button', { name: 'ভিটিএইচ কী' });
        const links = page.locator(`#${await trigger.getAttribute('aria-controls')} a`);

        await trigger.focus();
        await page.keyboard.press('ArrowDown');
        await expect(trigger).toHaveAttribute('aria-expanded', 'true');
        await expect(links.nth(0)).toBeFocused();

        await page.keyboard.press('ArrowDown');
        await expect(links.nth(1)).toBeFocused();
        await page.keyboard.press('End');
        await expect(links.nth(2)).toBeFocused();

        await page.keyboard.press('Escape');
        await expect(trigger).toHaveAttribute('aria-expanded', 'false');
        await expect(trigger).toBeFocused();

        await page.keyboard.press('Enter');
        await expect(trigger).toHaveAttribute('aria-expanded', 'true');
        await page.keyboard.press('ArrowDown');
        for (let index = 0; index < 3; index += 1) {
            await page.keyboard.press('Tab');
        }
        await expect(trigger).toHaveAttribute('aria-expanded', 'false');
    });

    test('mega dropdowns open on hover and close on an outside click', async ({ page }) => {
        await page.goto('/');

        const trigger = page.getByRole('navigation', { name: 'প্রধান মেনু' }).getByRole('button', { name: 'পাঠ্যবই' });
        await trigger.hover();
        await expect(trigger).toHaveAttribute('aria-expanded', 'true');

        await page.mouse.click(700, 600);
        await expect(trigger).toHaveAttribute('aria-expanded', 'false');
    });

    test('search dialog opens with "/" or the button, traps focus and closes with Escape', async ({ page }) => {
        await page.goto('/');

        const openButton = page.getByRole('button', { name: 'সার্চ করুন' });
        const panel = page.locator('#searchPanel');

        await expect(panel).toHaveAttribute('inert');
        await openButton.click();

        const input = page.getByRole('searchbox');
        await expect(input).toBeFocused();
        await expect(panel).toHaveAttribute('aria-modal', 'true');

        for (let index = 0; index < 10; index += 1) {
            await page.keyboard.press('Tab');
            expect(await panel.evaluate((node) => node.contains(document.activeElement))).toBe(true);
        }

        await page.getByRole('button', { name: 'ভগ্নাংশ' }).click();
        await expect(input).toHaveValue('ভগ্নাংশ');

        await page.keyboard.press('Escape');
        await expect(panel).toHaveAttribute('inert');
        await expect(openButton).toBeFocused();
        await expect(page.locator('body')).not.toHaveClass(/no-scroll/);

        await page.locator('body').click({ position: { x: 5, y: 400 } });
        await page.keyboard.press('/');
        await expect(input).toBeFocused();
    });

    test('mobile drawer traps focus, closes with Escape and is inert while closed', async ({ page }) => {
        await page.setViewportSize({ width: 375, height: 812 });
        await page.goto('/');

        const burger = page.getByRole('button', { name: 'মেনু', exact: true });
        const drawer = page.locator('#site-drawer');

        await expect(drawer).toHaveAttribute('inert');
        await burger.click();

        await expect(drawer).not.toHaveAttribute('inert');
        await expect(burger).toHaveAttribute('aria-expanded', 'true');
        await expect(page.getByRole('button', { name: 'মেনু বন্ধ করুন' })).toBeFocused();
        await expect(page.locator('body')).toHaveClass(/drawer-open/);

        for (let index = 0; index < 15; index += 1) {
            await page.keyboard.press('Tab');
            expect(await drawer.evaluate((node) => node.contains(document.activeElement))).toBe(true);
        }

        await page.keyboard.press('Escape');
        await expect(drawer).toHaveAttribute('inert');
        await expect(burger).toBeFocused();
        await expect(page.locator('body')).not.toHaveClass(/drawer-open|no-scroll/);

        for (let index = 0; index < 40; index += 1) {
            await page.keyboard.press('Tab');
            expect(await drawer.evaluate((node) => node.contains(document.activeElement))).toBe(false);
        }
    });

    test('drawer links close the drawer and navigate to their section', async ({ page }) => {
        await page.setViewportSize({ width: 375, height: 812 });
        await page.goto('/');

        await page.getByRole('button', { name: 'মেনু', exact: true }).click();
        await page.locator('#site-drawer').getByRole('link', { name: 'যোগাযোগ' }).click();

        await expect(page).toHaveURL(/#faq$/);
        await expect(page.locator('#site-drawer')).toHaveAttribute('inert');
    });

    test('guideline tabs support arrow keys, Home and End', async ({ page }) => {
        await page.goto('/');

        const tabs = page.getByRole('tablist', { name: 'বিষয় বেছে নিন' }).getByRole('tab');
        await tabs.first().focus();

        await page.keyboard.press('ArrowRight');
        await expect(tabs.nth(1)).toBeFocused();
        await expect(tabs.nth(1)).toHaveAttribute('aria-selected', 'true');
        await expect(page.getByRole('tabpanel', { name: 'গণিত' })).toBeVisible();

        await page.keyboard.press('End');
        await expect(tabs.last()).toHaveAttribute('aria-selected', 'true');
        await page.keyboard.press('Home');
        await expect(tabs.first()).toHaveAttribute('aria-selected', 'true');
        await expect(page.getByRole('tabpanel', { name: 'বাংলা' })).toBeVisible();
    });

    test('FAQ keeps a single answer open', async ({ page }) => {
        await page.goto('/');

        const questions = page.locator('.acc__btn');
        await questions.nth(2).click();

        await expect(questions.nth(2)).toHaveAttribute('aria-expanded', 'true');
        await expect(questions.nth(0)).toHaveAttribute('aria-expanded', 'false');
        await expect(page.locator('.acc__item.is-open')).toHaveCount(1);
    });

    test('the lesson ticker can be paused', async ({ page }) => {
        await page.goto('/');

        const pause = page.locator('#tickerPause');
        const track = page.locator('.ticker__track');

        await pause.click();
        await expect(pause).toHaveAttribute('aria-pressed', 'true');
        expect(await track.evaluate((node) => getComputedStyle(node).animationPlayState)).toBe('paused');

        await pause.click();
        await expect(pause).toHaveAttribute('aria-pressed', 'false');
    });

    test('the features carousel navigates with its buttons and dots', async ({ page }) => {
        await page.goto('/');

        const track = page.locator('#fcarTrack');
        await track.scrollIntoViewIfNeeded();

        await expect(page.locator('.fcar__nav--prev')).toHaveClass(/is-off/);
        await expect(page.locator('.fcar__dots button')).toHaveCount(5);

        await page.getByRole('button', { name: 'পরের ফিচার' }).click();
        await expect.poll(() => track.evaluate((node) => node.scrollLeft)).toBeGreaterThan(0);
        await expect(page.locator('.fcar__dots button.is-active')).toHaveAttribute('aria-label', 'ফিচার ২');

        await page.locator('.fcar__dots button').last().click();
        await expect(page.locator('.fcar__nav--next')).toHaveClass(/is-off/);
    });

    test('the demo assessment grades a clicked answer', async ({ page }) => {
        await page.goto('/');

        const options = page.locator('.exam__opts .opt');
        await options.first().click();

        await expect(options.first()).toHaveClass(/is-wrong/);
        await expect(options.nth(1)).toHaveClass(/is-correct/);
        await expect(page.locator('.exam__why')).toContainText('কেন?');
    });

    test('stat counters reach their final values', async ({ page }) => {
        await page.clock.install({ time: FIXED_TIME });
        await page.goto('/');
        await page.waitForTimeout(250);
        await page.clock.runFor(2000);

        await expect(page.locator('.stat__num')).toHaveText(['৬ বিষয়', '৪ ভাবে', '৫ মিনিট', '২০ মিনিট']);
    });

    test('back to top appears after scrolling and returns to the top', async ({ page }) => {
        await page.emulateMedia({ reducedMotion: 'reduce' });
        await page.goto('/');

        // Hidden (visibility: hidden) until the page is scrolled, so it is located by id.
        const button = page.locator('#toTop');
        await expect(button).toHaveAttribute('aria-label', 'উপরে যান');
        await expect(button).not.toHaveClass(/is-on/);

        await page.evaluate(() => window.scrollTo({ top: 2000, behavior: 'instant' }));
        await expect(button).toHaveClass(/is-on/);

        await button.click();
        await expect.poll(() => page.evaluate(() => window.scrollY)).toBe(0);
    });

    test('unavailable links never navigate or jump', async ({ page }) => {
        await page.goto('/');

        expect(await page.locator('a[href="#"]').count()).toBe(0);

        const link = page.locator('.pack__more [data-coming-soon]').first();
        await link.scrollIntoViewIfNeeded();
        const url = page.url();
        const scrollY = await page.evaluate(() => window.scrollY);

        // aria-disabled makes Playwright treat the link as not clickable (as intended),
        // so the click is dispatched directly to prove it still does nothing.
        await expect(link).toHaveAttribute('aria-disabled', 'true');
        await link.dispatchEvent('click');
        await link.focus();
        await page.keyboard.press('Enter');

        expect(page.url()).toBe(url);
        expect(await page.evaluate(() => window.scrollY)).toBe(scrollY);
    });

    test('the newsletter form is visible but disabled', async ({ page }) => {
        await page.goto('/');

        const form = page.locator('.news-form');
        await form.scrollIntoViewIfNeeded();

        await expect(form).toBeVisible();
        await expect(form.getByRole('textbox')).toBeDisabled();
        await expect(form.getByRole('button')).toBeDisabled();
        await expect(form.getByRole('button')).toHaveText('শীঘ্রই চালু হচ্ছে');
    });

    test('reduced motion shows final states without autoplay', async ({ page }) => {
        await page.emulateMedia({ reducedMotion: 'reduce' });
        await page.goto('/');

        await expect(page.locator('.stat__num')).toHaveText(['৬ বিষয়', '৪ ভাবে', '৫ মিনিট', '২০ মিনিট']);
        await expect(page.locator('.exam__why')).toBeVisible();
        expect(await page.locator('.reveal:not(.is-in)').count()).toBe(0);

        const timer = await page.locator('[data-testid="exam-timer"]').textContent();
        await page.waitForTimeout(1500);
        await expect(page.locator('[data-testid="exam-timer"]')).toHaveText(timer ?? '');
    });

    test('in-page links scroll to their sections', async ({ page }) => {
        await page.goto('/');

        await page.locator('#header').getByRole('link', { name: 'যোগাযোগ' }).click();

        await expect(page).toHaveURL(/#faq$/);
        await expect(page.locator('#faq')).toBeInViewport();
    });
});
