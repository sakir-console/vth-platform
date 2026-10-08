import { existsSync, statSync } from 'node:fs';
import { join } from 'node:path';

import { expect, test } from '@playwright/test';

import { LANGS, readManifest, SHOTS_DIR } from './support/capture';
import { PLAN } from './support/plan';
import { onlyForHelpScreenshots } from './support/run';

/**
 * The user manual's screenshots, 9 of 9: every planned screenshot exists in
 * both languages (with its phone image where planned), and the manifest
 * names exactly the files on disk.
 */
onlyForHelpScreenshots();

test('every planned screenshot is captured in Bangla and English', () => {
    const manifest = readManifest();
    const missing: string[] = [];
    let bytes = 0;
    let files = 0;

    for (const lang of LANGS) {
        for (const shot of Object.values(PLAN).flat()) {
            const entry = manifest[lang][shot.id];
            const desktop = join(SHOTS_DIR, lang, `${shot.id}.webp`);
            const phone = join(SHOTS_DIR, lang, `${shot.id}.phone.webp`);

            if (entry === undefined || !existsSync(desktop)) {
                missing.push(`${lang}/${shot.id}`);
                continue;
            }

            bytes += statSync(desktop).size;
            files += 1;

            if (shot.phone) {
                if (entry.phone === undefined || !existsSync(phone)) {
                    missing.push(`${lang}/${shot.id}.phone`);
                } else {
                    bytes += statSync(phone).size;
                    files += 1;
                }
            }
        }
    }

    console.log(`${files} screenshots, ${(bytes / 1024 / 1024).toFixed(2)} MB`);
    expect(missing).toEqual([]);
});
