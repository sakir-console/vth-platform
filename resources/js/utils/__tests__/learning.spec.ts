import { describe, expect, it } from 'vitest';

import { ApiError, CLIENT_ERROR_CODES } from '@/api/errors';
import { createAppI18n } from '@/i18n';
import {
    addDays,
    isStaleLearnerWrite,
    LEARNING_ERROR_KEYS,
    learningErrorMessage,
    practiceNotOfferedReason,
    relativeDay,
    starsFor,
} from '@/utils/learning';

const error = (status: number, code: string, message = '', details: Record<string, unknown> = {}) =>
    new ApiError(status, code, message, {}, undefined, details);

describe('learning utilities', () => {
    it('maps the learner codes of §8.4 and Phase 5 §9.5 to camelCase keys that exist in both languages', () => {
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
            ['assessment.not_open', 'assessmentNotOpen'],
            ['assessment.attempt_closed', 'attemptClosed'],
            ['assessment.item_answered', 'itemAnswered'],
            ['assessment.item_unavailable', 'itemUnavailable'],
            ['learning_practice.not_offered', 'practiceNotOffered'],
        ]);

        for (const locale of ['bn', 'en'] as const) {
            const { te } = createAppI18n(locale).global;

            for (const key of LEARNING_ERROR_KEYS.values()) {
                // practiceNotOffered is a group: one calm text per reason.
                const paths =
                    key === 'practiceNotOffered'
                        ? ['not_recurring', 'practised_today', 'daily_limit'].map((reason) => `${key}.${reason}`)
                        : [key];

                for (const path of paths) {
                    expect(te(`learning.errors.${path}`, locale), `${locale} ${path}`).toBe(true);
                }
            }
        }
    });

    it('words the child-facing check codes gently and a practice not offered by its reason, calmly', () => {
        const { t } = createAppI18n('bn').global;
        const notOffered = (details: Record<string, unknown> = {}) =>
            error(409, 'learning_practice.not_offered', '', details);

        expect(learningErrorMessage(error(409, 'assessment.item_answered'), t)).toBe(
            'এই প্রশ্নের উত্তর তুমি আগেই দিয়েছ।',
        );
        expect(learningErrorMessage(error(409, 'assessment.not_open'), t)).toBe('এই যাচাইটি এখন খোলা নেই।');
        expect(learningErrorMessage(notOffered({ reason: 'practised_today' }), t)).toBe(
            'আজকের অনুশীলন হয়ে গেছে — কাল আবার দেখব',
        );
        expect(learningErrorMessage(notOffered({ reason: 'daily_limit' }), t)).toBe('আজ অনেক অনুশীলন হলো!');
        // An unknown or missing reason reads as not_recurring.
        expect(learningErrorMessage(notOffered({ reason: 'later' }), t)).toBe(
            'এই অনুশীলনটা এখন খোলা নেই। পরে আবার দেখো।',
        );
        expect(learningErrorMessage(notOffered(), t)).toBe('এই অনুশীলনটা এখন খোলা নেই। পরে আবার দেখো।');
        expect(practiceNotOfferedReason(error(409, 'learning.no_material'))).toBeNull();
        expect(practiceNotOfferedReason(new Error('boom'))).toBeNull();
    });

    it('reloads a check that changed under the child, but not one that is simply not open', () => {
        expect(isStaleLearnerWrite(error(409, 'assessment.item_answered'))).toBe(true);
        expect(isStaleLearnerWrite(error(409, 'assessment.item_unavailable'))).toBe(true);
        expect(isStaleLearnerWrite(error(409, 'assessment.attempt_closed'))).toBe(true);
        expect(isStaleLearnerWrite(error(409, 'assessment.not_open'))).toBe(false);
        expect(isStaleLearnerWrite(error(409, 'learning_practice.not_offered'))).toBe(false);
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
