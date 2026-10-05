import { describe, expect, it } from 'vitest';

import { ApiError, CLIENT_ERROR_CODES } from '@/api/errors';
import { createAppI18n } from '@/i18n';
import { bankQuestionId, makeParticipation } from '@/test-utils/assessments';
import {
    ASSESSMENT_ERROR_KEYS,
    assessmentErrorMessage,
    isStaleAssessmentWrite,
    markInput,
    parseWholeNumber,
    participationOf,
    pausedClassTools,
    problemsOf,
} from '@/utils/assessments';

const error = (status: number, code: string, message = '', details: Record<string, unknown> = {}) =>
    new ApiError(status, code, message, {}, undefined, details);

describe('assessment utilities', () => {
    it('maps the staff codes of §9.5 to camelCase keys that exist in both languages', () => {
        expect([...ASSESSMENT_ERROR_KEYS]).toEqual([
            ['assessment.invalid_transition', 'invalidTransition'],
            ['assessment.not_open', 'notOpen'],
            ['assessment.has_responses', 'hasResponses'],
            ['assessment.open_limit', 'openLimit'],
            ['assessment.incomplete', 'incomplete'],
            ['assessment.draft_limit', 'draftLimit'],
            ['resource.conflict', 'conflict'],
            ['curriculum_version.no_published', 'curriculumMissing'],
        ]);

        for (const locale of ['bn', 'en'] as const) {
            const { te } = createAppI18n(locale).global;

            for (const key of ASSESSMENT_ERROR_KEYS.values()) {
                expect(te(`assessments.errors.${key}`, locale), `${locale} ${key}`).toBe(true);
                expect(key).not.toContain('.');
            }
        }
    });

    it('words a mapped code in the staff tone and falls back to the shared message otherwise', () => {
        const { t } = createAppI18n('bn').global;

        expect(assessmentErrorMessage(error(409, 'assessment.has_responses'), t)).toBe(
            'শিক্ষার্থীরা উত্তর দিয়েছে বা নম্বর তোলা হয়েছে, তাই বাতিল করা যাবে না। বন্ধ করুন।',
        );
        expect(assessmentErrorMessage(error(422, 'assessment.draft_limit', '', { max: 20 }), t)).toBe(
            'এই শ্রেণি ও বিষয়ে আর খসড়া রাখা যায় না। আগে কোনো খসড়া প্রকাশ বা বাতিল করুন।',
        );
        // The child-facing codes stay in the learner map; here they keep the server's message.
        expect(assessmentErrorMessage(error(409, 'assessment.attempt_closed', 'server says'), t)).toBe('server says');
        expect(assessmentErrorMessage(error(0, CLIENT_ERROR_CODES.network), t)).toBe(t('errors.network'));
        expect(assessmentErrorMessage(new Error('boom'), t)).toBe(t('errors.unexpected'));
    });

    it('treats a conflict or an invalid transition as a stale screen', () => {
        expect(isStaleAssessmentWrite(error(409, 'resource.conflict'))).toBe(true);
        expect(isStaleAssessmentWrite(error(409, 'assessment.invalid_transition'))).toBe(true);
        expect(isStaleAssessmentWrite(error(422, 'assessment.incomplete'))).toBe(false);
        expect(isStaleAssessmentWrite(new Error('x'))).toBe(false);
    });

    it('reads the problems of a refused publish and drops unknown codes', () => {
        const refused = error(422, 'assessment.incomplete', '', {
            problems: [
                { code: 'items_too_few', position: null, current_question_id: null },
                { code: 'question_outdated', position: 2, current_question_id: bankQuestionId(9) },
                { code: 'something_new', position: 1 },
                'garbage',
            ],
        });

        expect(problemsOf(refused)).toEqual([
            { code: 'items_too_few', position: null, current_question_id: null },
            { code: 'question_outdated', position: 2, current_question_id: bankQuestionId(9) },
        ]);
        expect(problemsOf(error(409, 'resource.conflict'))).toEqual([]);
    });

    it('reads whole numbers in Bengali or Latin digits', () => {
        expect(parseWholeNumber('৪')).toBe(4);
        expect(parseWholeNumber(' 12 ')).toBe(12);
        expect(parseWholeNumber('-৩')).toBe(-3);
        expect(parseWholeNumber('১.৫')).toBeNull();
        expect(parseWholeNumber('')).toBeNull();
        expect(parseWholeNumber('abc')).toBeNull();
    });

    it('builds exactly one answer per mark', () => {
        expect(markInput('I', 'choice', { letter: 'B', number: '', noAnswer: false })).toEqual({
            item_id: 'I',
            option_letter: 'B',
        });
        expect(markInput('I', 'number', { letter: null, number: '২', noAnswer: false })).toEqual({
            item_id: 'I',
            number: 2,
        });
        expect(markInput('I', 'blank', { letter: 'A', number: '', noAnswer: true })).toEqual({
            item_id: 'I',
            no_answer: true,
        });
        expect(markInput('I', 'choice', { letter: null, number: '', noAnswer: false })).toBeNull();
        expect(markInput('I', 'number', { letter: null, number: 'x', noAnswer: false })).toBeNull();
    });

    it('lists participation of the check’s own delivery', () => {
        const counts = makeParticipation({ submitted: 2, not_started: 10, entered: 9 });

        expect(participationOf('in_app', counts)).toEqual([
            { status: 'submitted', count: 2 },
            { status: 'not_started', count: 10 },
        ]);
        expect(participationOf('paper', counts, true)).toEqual([
            { status: 'entered', count: 9 },
            { status: 'absent', count: 0 },
            { status: 'not_entered', count: 0 },
        ]);
    });

    it('names the paused class tools of an institute (D-101)', () => {
        const contexts = [
            {
                institute_id: '01JABCDEFGHJKMNPQRSTVWXYZ1',
                paused_permissions: ['institute.assessments.manage', 'institute.learning.use'],
            },
        ];

        expect(pausedClassTools(contexts, '01jabcdefghjkmnpqrstvwxyz1')).toEqual(['assessments']);
        expect(pausedClassTools(contexts, '01JABCDEFGHJKMNPQRSTVWXYZ2')).toEqual([]);
    });
});
