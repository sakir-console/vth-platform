#!/usr/bin/env node
/**
 * Captures the in-app user manual's screenshots: runs the Playwright
 * `manual` project (tests/e2e/manual) with VTH_HELP_SHOTS=1, through
 * scripts/playwright.mjs, so it works the same on Windows and POSIX shells
 * without extra packages. Writes public/help-shots/{bn,en}/*.webp and
 * resources/js/help/shots.json. Needs a production build (`npm run build`).
 *
 *   npm run help:screenshots
 *   npm run help:screenshots -- tests/e2e/manual/60-student.spec.ts
 */
import { spawn } from 'node:child_process';
import { fileURLToPath } from 'node:url';

process.env.VTH_HELP_SHOTS = '1';

const playwright = fileURLToPath(new URL('./playwright.mjs', import.meta.url));
const child = spawn(process.execPath, [playwright, 'test', '--project=manual', ...process.argv.slice(2)], {
    stdio: 'inherit',
    env: process.env,
});

child.on('exit', (code, signal) => {
    process.exit(signal ? 1 : (code ?? 1));
});
