import { expect } from '@playwright/test';

import { enter, keepOnly, onlyForHelpScreenshots, open, shotTest } from './support/run';
import { loadWorld } from './support/world';

/** The user manual's screenshots, 5 of 9: the content team's guide (curricula, lessons, review). */
onlyForHelpScreenshots();

const draftPath = () => `/admin/content-versions/${loadWorld().content.draftVersion}`;

shotTest({
    id: 'content-curricula',
    stage: async (page, lang) => {
        await enter(page, loadWorld().author, lang);
        await open(page, '/admin/curricula');
    },
});

shotTest({
    id: 'content-curriculum-editor',
    stage: async (page, lang) => {
        await enter(page, loadWorld().author, lang);
        await open(page, `/admin/curriculum-versions/${loadWorld().curriculum.mathVersionId}`);
    },
});

shotTest({
    id: 'content-lesson-editor',
    stage: async (page, lang) => {
        await enter(page, loadWorld().author, lang);
        await open(page, draftPath());
        await expect(page.getByTestId('lesson-editor')).toBeVisible();
    },
});

/**
 * “Explaining with a real-life example” switched to “PowerPoint or ready-made
 * slides” (not saved): the one PowerPoint button, and the folded “Other
 * formats” opened to show the import menu for pictures, an animation or a PDF.
 * An empty deck starts with that disclosure closed (owner decision O-16), so
 * the stage opens it, as the author does.
 */
shotTest({
    id: 'content-slide-import',
    stage: async (page, lang) => {
        await enter(page, loadWorld().author, lang);
        await open(page, draftPath());
        await page.getByRole('tablist').first().getByRole('tab').nth(3).click();
        const deck = page.locator('[data-testid="slide-deck-editor"][data-variant="real_life"]');
        await expect(deck).toBeVisible();
        await deck.getByTestId('slide-source').getByRole('radio').nth(1).check();
        await expect(deck).toHaveAttribute('data-source', 'slides');
        await expect(deck.getByTestId('scene-start')).toBeVisible();
        const other = deck.getByTestId('other-formats');
        await expect(other).toBeVisible();

        if ((await other.getAttribute('open')) === null) {
            await other.locator('summary').click();
        }

        await expect(deck.getByTestId('slide-import')).toBeVisible();
    },
    region: (page) => page.locator('[data-testid="slide-deck-editor"][data-variant="real_life"]'),
});

shotTest({
    id: 'content-check-questions',
    stage: async (page, lang) => {
        await enter(page, loadWorld().author, lang);
        await open(page, draftPath());
        await page.getByTestId('check-questions-editor').scrollIntoViewIfNeeded();
    },
    region: (page) => page.getByTestId('check-questions-editor'),
});

shotTest({
    id: 'content-preview',
    stage: async (page, lang) => {
        await enter(page, loadWorld().reviewer, lang);
        await open(page, `/admin/content-versions/${loadWorld().content.reviewVersion}/preview`);
    },
});

shotTest({
    id: 'content-review-queue',
    stage: async (page, lang) => {
        await enter(page, loadWorld().reviewer, lang);
        await open(page, '/admin/review');
    },
    tidy: async (page) => {
        const { curriculum, content } = loadWorld();
        await keepOnly(page, 'main tbody tr', [curriculum.englishVersionId, content.reviewVersion]);
    },
});

shotTest({
    id: 'content-media',
    stage: async (page, lang) => {
        await enter(page, loadWorld().author, lang);
        await open(page, '/admin/media');
    },
    tidy: async (page) => {
        await keepOnly(page, 'li.authoring-media', loadWorld().media);
    },
});
