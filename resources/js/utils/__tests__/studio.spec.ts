import { describe, expect, it } from 'vitest';

import { ApiError } from '@/api/errors';
import { createAppI18n, SUPPORTED_LOCALES } from '@/i18n';
import {
    camelCode,
    messageLengthValid,
    STUDIO_ERROR_CODES,
    STUDIO_PROBLEM_CODES,
    studioErrorKey,
    studioErrorMessage,
    studioProblemKey,
    textOf,
} from '@/utils/studio';

describe('studio wording', () => {
    it('camel-cases codes into message key segments without dots', () => {
        expect(camelCode('curriculum_version.open_exists')).toBe('curriculumVersionOpenExists');
        expect(camelCode('media.unavailable')).toBe('mediaUnavailable');
        expect(camelCode('taught_concept_not_introduced')).toBe('taughtConceptNotIntroduced');
    });

    it('allow-lists every Phase 3 error code except the staff one, plus the two reused codes', () => {
        expect(STUDIO_ERROR_CODES).toHaveLength(21);
        expect(STUDIO_ERROR_CODES).toContain('academic_structure.subject_not_offered');
        expect(STUDIO_ERROR_CODES).toContain('resource.conflict');
        expect(studioErrorKey('platform_role.target_ineligible')).toBeNull();
        expect(studioErrorKey('validation.failed')).toBeNull();
    });

    it.each(SUPPORTED_LOCALES)('resolves every allow-listed error and problem key in %s', (locale) => {
        const i18n = createAppI18n(locale);
        const keys = [
            ...STUDIO_ERROR_CODES.map((code) => studioErrorKey(code)!),
            ...STUDIO_PROBLEM_CODES.map((code) => studioProblemKey(code)),
            'studio.problems.unknown',
        ];

        const missing = keys.filter((key) => !i18n.global.te(key, locale) || i18n.global.t(key) === key);

        expect(missing).toEqual([]);
        expect(new Set(keys).size).toBe(keys.length);
    });

    it('words a known refusal and falls back to the server message for any other code', () => {
        const { t } = createAppI18n('en').global;

        expect(
            studioErrorMessage(new ApiError(403, 'curriculum_version.self_review_forbidden', 'server text'), t),
        ).toBe('You cannot review or publish a version you wrote.');
        expect(studioErrorMessage(new ApiError(422, 'curriculum_version.brand_new_code', 'Server wording.'), t)).toBe(
            'Server wording.',
        );
        expect(studioErrorMessage(new ApiError(422, 'validation.failed', 'x'), t)).toBe(
            'Some information is not valid. Please check the highlighted fields.',
        );
        expect(studioErrorMessage(new Error('boom'), t)).toBe(t('errors.unexpected'));
    });

    it('falls back to a generic problem for an unknown problem code', () => {
        expect(studioProblemKey('a_problem_from_the_future')).toBe('studio.problems.unknown');
        expect(studioProblemKey('no_chapters')).toBe('studio.problems.noChapters');
    });

    it('reads localized staff text with a fallback to the other language', () => {
        expect(textOf('en', { bn: 'গণিত', en: 'Mathematics' })).toBe('Mathematics');
        expect(textOf('en', { bn: 'গণিত', en: null })).toBe('গণিত');
        expect(textOf('bn', { bn: null, en: 'Mathematics' })).toBe('Mathematics');
        expect(textOf('bn', null)).toBe('');
    });

    it('checks review messages for 10 to 2000 characters after trimming', () => {
        expect(messageLengthValid('   ছোট   ')).toBe(false);
        expect(messageLengthValid('দশটি অক্ষরের বার্তা')).toBe(true);
        expect(messageLengthValid('x'.repeat(2001))).toBe(false);
    });
});
