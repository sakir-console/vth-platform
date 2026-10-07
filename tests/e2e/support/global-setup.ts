import { existsSync, rmSync } from 'node:fs';

/**
 * Preconditions for the browser tests:
 * - the candidate is served from the production build (no Vite dev server);
 * - the read-only design reference exists;
 * - reference captures from an earlier run are never reused.
 */
export default function globalSetup(): void {
    if (!existsSync('public/build/manifest.json')) {
        throw new Error('Run `npm run build` first: the browser tests serve the production build.');
    }

    if (existsSync('public/hot')) {
        throw new Error('public/hot exists: stop the Vite dev server so the production build is served.');
    }

    const reference = process.env.VTH_REFERENCE_DIR ?? 'tests/e2e/parity/reference';

    if (!existsSync(`${reference}/index.html`) || !existsSync(`${reference}/login.html`)) {
        throw new Error(`The design reference was not found at ${reference}.`);
    }

    rmSync('storage/playwright/parity', { recursive: true, force: true });
}
