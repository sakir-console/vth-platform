import { existsSync } from 'node:fs';

import { test } from '@playwright/test';

import { onlyForHelpScreenshots } from './support/run';
import { buildWorld, loadWorld, WORLD_PATH } from './support/world';

/**
 * The user manual's screenshots, 1 of 9: the example world (an invented
 * school, its people, lessons and checks) is built through the real API on
 * vth_platform_test. VTH_HELP_REUSE_WORLD=1 reuses the last saved world, for
 * re-capturing single screens.
 */
onlyForHelpScreenshots();

test('the example world is prepared', async ({ page }) => {
    test.setTimeout(900_000);

    if (process.env.VTH_HELP_REUSE_WORLD === '1' && existsSync(WORLD_PATH)) {
        loadWorld();

        return;
    }

    await page.emulateMedia({ colorScheme: 'light', reducedMotion: 'reduce' });
    await page.setViewportSize({ width: 1280, height: 800 });
    await buildWorld(page);
});
