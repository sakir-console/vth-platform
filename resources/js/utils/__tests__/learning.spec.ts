import { describe, expect, it } from 'vitest';

import { ApiError, CLIENT_ERROR_CODES } from '@/api/errors';
import { createAppI18n } from '@/i18n';
import {
    addDays,
    isStaleLearnerWrite,
    LEARNING_ERROR_KEYS,
    learningErrorMessage,
    relativeDay,
    starsFor,
} from '@/utils/learning';

const error = (status: number, code: string, message = '') => new ApiError(status, code, message);

describe('learning utilities', () => {
    it('maps the nine learner codes of §8.4 to camelCase keys that exist in both languages', () => {
        expect([...LEARNING_ERROR_KEYS]).toEqual([
            ['learning_run.unavailable', 'runUnavailable'],
            ['learning_run.invalid_step', 'runInvalidStep'],
            ['learning_run.question_answered', 'questionAnswered'],
            ['learning.key_reused', 'keyReused'],
            ['learning.no_material', 'noMaterial'],
            ['learning_review.not_due', 'reviewNotDue'],
            ['learning_remediation.not_needed', 'remediationNotNeeded'],
            ['learning_remediation.active_exists', 'remediationActiveExists'],
            ['learning_remediation.inactive', 'remediationInactive'],
        ]);

        for (const locale of ['bn', 'en'] as const) {
            const { te } = createAppI18n(locale).global;

            for (const key of LEARNING_ERROR_KEYS.values()) {
                expect(te(`learning.errors.${key}`, locale), `${locale} ${key}`).toBe(true);
            }
        }
    });

    it('words a learner code gently and falls back to errorMessageOf for any other code', () => {
        const { t } = createAppI18n('bn').global;

        expect(learningErrorMessage(error(409, 'learning_run.invalid_step'), t)).toBe(
            'পাতাটা একটু পুরোনো হয়ে গিয়েছিল, তাই নতুন করে দেখাচ্ছি।',
        );
        expect(learningErrorMessage(error(409, 'learning_review.not_due'), t)).toBe('এই ঝালাইটা পরে করবে।');
        // Unknown code: the server's localized message, as errorMessageOf gives it.
        expect(learningErrorMessage(error(409, 'learning.something_new', 'সার্ভারের বার্তা'), t)).toBe(
            'সার্ভারের বার্তা',
        );
        expect(learningErrorMessage(error(0, CLIENT_ERROR_CODES.network), t)).toBe(t('errors.network'));
        expect(learningErrorMessage(new Error('boom'), t)).toBe(t('errors.unexpected'));
    });

    it('treats only refusals of an out-of-date screen as stale', () => {
        expect(isStaleLearnerWrite(error(409, 'learning_run.invalid_step'))).toBe(true);
        expect(isStaleLearnerWrite(error(409, 'learning_run.question_answered'))).toBe(true);
        // A reused key can never succeed under that key again: the record is reloaded instead.
        expect(isStaleLearnerWrite(error(422, 'learning.key_reused'))).toBe(true);
        expect(isStaleLearnerWrite(error(409, 'learning.no_material'))).toBe(false);
        expect(isStaleLearnerWrite(error(0, CLIENT_ERROR_CODES.network))).toBe(false);
    });

    it('computes calendar days and relative due dates', () => {
        expect(addDays('2026-12-31', 1)).toBe('2027-01-01');
        expect(relativeDay('2026-10-03', '2026-10-03')).toBe('today');
        expect(relativeDay('2026-10-04', '2026-10-03')).toBe('tomorrow');
        expect(relativeDay('2026-10-09', '2026-10-03')).toBe('other');
        expect(
            starsFor(
                [
                    { reason: 'correct_answer', amount: 1 },
                    { reason: 'lesson_finished', amount: 3 },
                ],
                'correct_answer',
            ),
        ).toBe(1);
    });
});
