import { expect } from '@playwright/test';

import { enter, keepOnly, onlyForHelpScreenshots, open, shotTest } from './support/run';
import { loadWorld, PEOPLE } from './support/world';

/** The user manual's screenshots, 4 of 9: the Global Admin's guide. */
onlyForHelpScreenshots();

shotTest({
    id: 'admin-institute-applications',
    stage: async (page, lang) => {
        await enter(page, loadWorld().admin, lang);
        // The default order (oldest first), as the guide describes it; on a fresh test database the
        // example world's two schools are on the first page.
        await open(page, '/admin/applications');
    },
    tidy: async (page) => {
        const { pending } = loadWorld();
        await keepOnly(page, 'main tbody tr', [pending.padmaApplicationId, pending.jamunaApplicationId]);
        await expect(page.locator('main tbody tr:visible'), 'both example schools are listed').toHaveCount(2);
    },
});

shotTest({
    id: 'admin-institute-application',
    stage: async (page, lang) => {
        await enter(page, loadWorld().admin, lang);
        await open(page, `/admin/applications/${loadWorld().pending.padmaApplicationId}`);
    },
});

shotTest({
    id: 'admin-content-staff',
    stage: async (page, lang) => {
        await enter(page, loadWorld().admin, lang);
        await open(page, '/admin/content-staff');
    },
    tidy: async (page) => {
        await keepOnly(page, 'main tbody tr', [PEOPLE.author, PEOPLE.reviewer]);
    },
});

shotTest({
    id: 'admin-features',
    stage: async (page, lang) => {
        await enter(page, loadWorld().admin, lang);
        await open(page, `/admin/institutes/${loadWorld().institute.id}`);
    },
    // The institute's features card (the one with a table).
    region: (page) =>
        page
            .locator('main section.panel-card')
            .filter({ has: page.locator('table') })
            .first(),
});
