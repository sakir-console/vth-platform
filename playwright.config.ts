import { resolve } from 'node:path';

import { defineConfig } from '@playwright/test';

/**
 * Browser tests for the public site.
 *
 * - reference: captures the approved static design (tests/e2e/parity/reference,
 *   the in-repo copy of D:\VTH-Frontend with the owner-approved wording; served
 *   read-only) into storage/playwright/parity.
 * - parity:    renders the Vue candidate in the same states and compares each
 *   screenshot against the reference capture.
 * - e2e:       interaction, keyboard and accessibility tests on the candidate.
 *
 * Run through `npm run test:e2e`, which keeps browsers inside node_modules.
 * The candidate is served from the production build (`npm run build`).
 */
export const REFERENCE_URL = 'http://127.0.0.1:5190';
export const CANDIDATE_URL = 'http://127.0.0.1:8010';

/**
 * Chromium chooses between subpixel (LCD) and grayscale text anti-aliasing
 * from raster heuristics that depend on the document origin and how CSS is
 * packaged, not on the design: the same reference DOM rendered LCD text from
 * one origin and grayscale from another. Both parity projects use grayscale
 * text so screenshots compare layout, colour and glyph shapes, not that choice.
 */
const PARITY_LAUNCH_OPTIONS = { args: ['--disable-lcd-text'] };

export default defineConfig({
    testDir: 'tests/e2e',
    outputDir: 'storage/playwright/results',
    snapshotPathTemplate: 'storage/playwright/parity/{arg}{ext}',
    globalSetup: './tests/e2e/support/global-setup.ts',
    // A missing reference capture must fail the comparison, never become a baseline.
    updateSnapshots: 'none',
    fullyParallel: false,
    workers: 1,
    retries: 0,
    timeout: 120_000,
    reporter: [['list'], ['json', { outputFile: 'storage/playwright/report.json' }]],
    expect: {
        timeout: 15_000,
        toHaveScreenshot: {
            maxDiffPixelRatio: 0.001,
            threshold: 0.2,
            animations: 'disabled',
            caret: 'hide',
            scale: 'css',
        },
    },
    use: {
        browserName: 'chromium',
        deviceScaleFactor: 1,
        locale: 'bn-BD',
        timezoneId: 'Asia/Dhaka',
        colorScheme: 'light',
        trace: 'retain-on-failure',
    },
    projects: [
        {
            name: 'reference',
            testMatch: /parity\/.*\.spec\.ts/,
            use: { baseURL: REFERENCE_URL, launchOptions: PARITY_LAUNCH_OPTIONS },
        },
        {
            name: 'parity',
            testMatch: /parity\/.*\.spec\.ts/,
            dependencies: ['reference'],
            use: { baseURL: CANDIDATE_URL, launchOptions: PARITY_LAUNCH_OPTIONS },
        },
        {
            name: 'e2e',
            testMatch: /(interactions|a11y|routes)\/.*\.spec\.ts/,
            use: { baseURL: CANDIDATE_URL },
        },
        {
            // Migrates vth_platform_test and resets the test-only accounts (guarded command).
            name: 'auth-setup',
            testMatch: /auth\/auth\.setup\.ts/,
        },
        {
            // Full-stack password sign-in against the test database.
            name: 'auth',
            testMatch: /auth\/.*\.spec\.ts/,
            dependencies: ['auth-setup'],
            use: { baseURL: CANDIDATE_URL },
        },
        {
            // Full-stack institute registration, review and both panels against the test database.
            name: 'panels',
            testMatch: /panels\/.*\.spec\.ts/,
            dependencies: ['auth-setup'],
            use: { baseURL: CANDIDATE_URL },
        },
        {
            // The in-app user manual's screenshots (public/help-shots) from an example world built on the test
            // database. Skipped unless VTH_HELP_SHOTS=1, which `npm run help:screenshots` sets.
            name: 'manual',
            testMatch: /manual\/.*\.spec\.ts/,
            dependencies: ['auth-setup'],
            use: { baseURL: CANDIDATE_URL },
        },
    ],
    webServer: [
        {
            command: 'node tests/e2e/support/reference-server.mjs',
            url: `${REFERENCE_URL}/index.html`,
            reuseExistingServer: false,
            env: { PORT: '5190', VTH_REFERENCE_DIR: process.env.VTH_REFERENCE_DIR ?? 'tests/e2e/parity/reference' },
        },
        {
            command: 'php artisan serve --host=127.0.0.1 --port=8010',
            url: `${CANDIDATE_URL}/up`,
            reuseExistingServer: false,
            // The candidate only ever uses the test database; sessions are stored there.
            env: {
                APP_ENV: 'testing',
                DB_DATABASE: 'vth_platform_test',
                DB_URL: '',
                SESSION_DRIVER: 'database',
                SANCTUM_STATEFUL_DOMAINS: '127.0.0.1:8010,localhost:8010',
                // Repeated local runs register from the same address; uploads stay out of the application storage.
                VTH_INSTITUTE_REGISTRATIONS_PER_HOUR: '1000',
                VTH_INSTRUCTOR_REGISTRATIONS_PER_HOUR: '1000',
                VTH_GUARDIAN_REGISTRATIONS_PER_HOUR: '1000',
                VTH_INSTITUTE_DOCUMENTS_ROOT: resolve('storage/playwright/institute-documents'),
                // The fixture content staff keep their ids across runs, so their limiters would carry over.
                VTH_CONTENT_MEDIA_ROOT: resolve('storage/playwright/content-media'),
                VTH_CONTENT_STAFF_ACCOUNTS_PER_HOUR: '1000',
                VTH_CONTENT_MEDIA_UPLOADS_PER_HOUR: '1000',
                // The learner flow and repeated runs make many learner requests from one account a minute.
                VTH_LEARNING_WRITES_PER_MINUTE: '1000',
                VTH_LEARNING_WRITES_PER_DAY: '100000',
                VTH_LEARNING_READS_PER_MINUTE: '2000',
                // The class-check and insight flows make many teacher requests from one account a minute.
                VTH_ASSESSMENT_WRITES_PER_MINUTE: '1000',
                VTH_ANALYTICS_READS_PER_MINUTE: '2000',
            },
            timeout: 60_000,
        },
    ],
});
