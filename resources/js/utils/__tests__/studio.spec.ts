import { describe, expect, it } from 'vitest';

import { ApiError } from '@/api/errors';
import { createAppI18n, SUPPORTED_LOCALES } from '@/i18n';
import {
    camelCode,
    messageLengthValid,
    SCENE_INVALID_REASONS,
    STUDIO_ERROR_CODES,
    STUDIO_PROBLEM_CODES,
    studioErrorKey,
    studioErrorMessage,
    studioProblemKey,
    studioProblemText,
    studioSceneReasonKey,
    textOf,
} from '@/utils/studio';

// The server's own list of reasons is read from its source: a code it gains must be worded here too. The app's
// TypeScript has no Node types by design, so the file is read with Node's own loader, from the project root.
const nodeFs = 'node:fs';
const { readFileSync } = (await import(/* @vite-ignore */ nodeFs)) as {
    readFileSync: (path: string, encoding: 'utf8') => string;
};
const root = (globalThis as unknown as { process: { cwd: () => string } }).process.cwd();
const validator = readFileSync(`${root}/app/Modules/Content/Slides/SceneValidator.php`, 'utf8');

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

    describe('the PowerPoint problem that blocks a submit or a publish (scene_invalid)', () => {
        it('is allow-listed, so it is worded and not the generic sentence', () => {
            expect(STUDIO_PROBLEM_CODES).toContain('scene_invalid');
            expect(studioProblemKey('scene_invalid')).toBe('studio.problems.sceneInvalid');
        });

        it('words every reason the server can give, in both languages, and nothing else', () => {
            // SceneValidator::CODES, then the two rules of the slide row itself (the poster and the alt text).
            const block = /public const CODES = \[([\s\S]*?)\];/.exec(validator)?.[1] ?? '';
            const codes = [...block.matchAll(/'([a-z_]+)'/g)].map((match) => match[1]!);

            expect(codes.length).toBeGreaterThan(30);
            expect([...SCENE_INVALID_REASONS].sort()).toEqual([...codes, 'poster', 'alt'].sort());

            for (const locale of SUPPORTED_LOCALES) {
                const { te, t } = createAppI18n(locale).global;
                const keys = [
                    ...SCENE_INVALID_REASONS.map((reason) => studioSceneReasonKey(reason)),
                    'studio.sceneReasons.other',
                ];

                expect(new Set(keys).size).toBe(keys.length);
                expect(keys.filter((key) => !te(key, locale) || t(key) === key)).toEqual([]);
            }
        });

        it('falls back to a sentence of its own for a reason it does not know', () => {
            expect(studioSceneReasonKey('a_reason_from_the_future')).toBe('studio.sceneReasons.other');
            expect(studioSceneReasonKey(undefined)).toBe('studio.sceneReasons.other');
            expect(studioSceneReasonKey('alt')).toBe('studio.sceneReasons.alt');
            expect(studioSceneReasonKey('text_markup')).toBe('studio.sceneReasons.textMarkup');
        });

        it('says in a sentence what is wrong and what to do, for a rule of the scene, the poster and the alt text', () => {
            const { t } = createAppI18n('en').global;

            expect(studioProblemText({ code: 'scene_invalid', reason: 'limit_hotspots' }, t)).toBe(
                'The PowerPoint slides are no longer valid. A slide has more buttons than the limit. Choose the file again and save.',
            );
            expect(studioProblemText({ code: 'scene_invalid', reason: 'poster' }, t)).toContain(
                'The first picture of the lesson does not match the picture of the first slide.',
            );
            expect(studioProblemText({ code: 'scene_invalid', reason: 'alt' }, t)).toContain(
                'The text read aloud for the first slide does not match the first slide.',
            );
            expect(studioProblemText({ code: 'scene_invalid' }, t)).toContain('A part no longer follows the rules.');
            expect(studioProblemText({ code: 'scene_invalid', reason: 'alt' }, t)).not.toMatch(/\{reason\}|studio\./);
        });

        it('says it in Bangla too, and leaves the other problems as they were', () => {
            const { t } = createAppI18n('bn').global;
            const text = studioProblemText({ code: 'scene_invalid', reason: 'media_ref' }, t);

            expect(text).toBe(
                'PowerPoint-এর স্লাইডগুলো এখন আর ঠিক নেই। একটি ছবি আপলোড করা ছবিগুলোর মধ্যে নেই। ফাইলটি আবার বেছে নিয়ে সংরক্ষণ করুন।',
            );
            expect(studioProblemText({ code: 'no_chapters' }, t)).toBe('কোনো অধ্যায় নেই।');
            // A reason on another problem is not shown.
            expect(studioProblemText({ code: 'no_chapters', reason: 'alt' }, t)).toBe('কোনো অধ্যায় নেই।');
        });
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
