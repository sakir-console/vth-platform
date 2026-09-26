import { describe, expect, it } from 'vitest';

import { FEATURE_KEYS } from '@/api/features';
import bn from '@/i18n/locales/bn/features.json';
import en from '@/i18n/locales/en/features.json';

describe('feature keys', () => {
    it('names and describes every feature in both languages', () => {
        expect(FEATURE_KEYS).toContain('academics');

        for (const messages of [bn, en]) {
            const names: Record<string, string> = messages.features.names;
            const descriptions: Record<string, string> = messages.features.descriptions;

            for (const key of FEATURE_KEYS) {
                expect(names[key], key).toBeTruthy();
                expect(descriptions[key], key).toBeTruthy();
            }
        }
    });
});
