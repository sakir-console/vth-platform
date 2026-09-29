import { ApiError } from '@/api/errors';
import type { StarReason } from '@/api/learning';

import { errorMessageOf } from './apiErrors';

type Translate = (key: string, values?: Record<string, unknown>) => string;

/**
 * The nine learner error codes of §8.4 and their gentle wording under
 * `learning.errors.*` (§10.5). Only these codes reach a translation key; any
 * other code keeps the shared wording of `errorMessageOf`.
 */
export const LEARNING_ERROR_KEYS: ReadonlyMap<string, string> = new Map([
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

/** The learner's message for a failed request: a learner code's own wording, else the shared one. */
export function learningErrorMessage(error: unknown, t: Translate): string {
    if (error instanceof ApiError) {
        const key = LEARNING_ERROR_KEYS.get(error.code);

        if (key !== undefined) {
            return t(`learning.errors.${key}`);
        }
    }

    return errorMessageOf(error, t);
}

/**
 * Refusals that only a screen out of date can meet (a second tab, a late
 * duplicate): the page reloads the record and explains gently (§10.5). A
 * reused request key counts too: an action whose reply was lost and was then
 * changed can never succeed under its old key, so its keys are dropped and the
 * record is reloaded instead of refusing every retry.
 */
const STALE_CODES = new Set([
    'learning.key_reused',
    'learning_run.invalid_step',
    'learning_run.question_answered',
    'learning_run.unavailable',
    'learning_remediation.inactive',
]);

export function isStaleLearnerWrite(error: unknown): boolean {
    return error instanceof ApiError && STALE_CODES.has(error.code);
}

/** The Asia/Dhaka calendar date `days` after a `YYYY-MM-DD` date. */
export function addDays(date: string, days: number): string {
    const [year, month, day] = date.split('-').map(Number);
    const shifted = new Date(Date.UTC(year ?? 1970, (month ?? 1) - 1, (day ?? 1) + days));

    return shifted.toISOString().slice(0, 10);
}

/** Whether a due date is today, tomorrow or another day, as seen from the server's `today`. */
export function relativeDay(date: string, today: string): 'today' | 'tomorrow' | 'other' {
    if (date === today) {
        return 'today';
    }

    return date === addDays(today, 1) ? 'tomorrow' : 'other';
}

/** A `YYYY-MM-DD` Asia/Dhaka date as an instant at its local midnight, for date formatting. */
export function localDateInstant(date: string): string {
    return `${date}T00:00:00+06:00`;
}

/** The stars of one kind among the awards of a transaction or a run. */
export function starsFor(awards: { reason: StarReason; amount: number }[], reason: StarReason): number {
    return awards.filter((award) => award.reason === reason).reduce((sum, award) => sum + award.amount, 0);
}
