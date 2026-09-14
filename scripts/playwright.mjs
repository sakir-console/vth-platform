#!/usr/bin/env node
/**
 * Runs the Playwright CLI with browsers kept inside node_modules
 * (PLAYWRIGHT_BROWSERS_PATH=0), so no global browser installation is used
 * or modified. Works the same on Windows and POSIX shells.
 *
 *   node scripts/playwright.mjs install --only-shell chromium
 *   node scripts/playwright.mjs test [args]
 */
import { spawn } from 'node:child_process';
import { createRequire } from 'node:module';

const require = createRequire(import.meta.url);

process.env.PLAYWRIGHT_BROWSERS_PATH ??= '0';

const cli = require.resolve('@playwright/test/cli');
const child = spawn(process.execPath, [cli, ...process.argv.slice(2)], {
    stdio: 'inherit',
    env: process.env,
});

child.on('exit', (code, signal) => {
    process.exit(signal ? 1 : (code ?? 1));
});
