import { execFileSync } from 'node:child_process';

import { test as setup } from '@playwright/test';

/**
 * Prepares vth_platform_test for the full-stack sign-in tests: runs the
 * (non-destructive) migrations and resets the deterministic test-only
 * accounts. The artisan command refuses to run unless APP_ENV=testing and the
 * database name ends in "_test".
 */
setup('prepare the test database and test-only accounts', () => {
    const env = { ...process.env, APP_ENV: 'testing', DB_DATABASE: 'vth_platform_test', DB_URL: '' };

    execFileSync('php', ['artisan', 'migrate', '--no-interaction'], { env, stdio: 'pipe' });
    execFileSync('php', ['artisan', 'vth:testing:auth-accounts', '--no-interaction'], { env, stdio: 'pipe' });
});
