import type {
    AssessmentProblem,
    AssessmentProblemCode,
    BankQuestion,
    ChildResultStatus,
    PaperMarkInput,
} from '@/api/assessments';
import { ApiError } from '@/api/errors';

import { errorMessageOf } from './apiErrors';
import { toLatinDigits } from './digits';

type Translate = (key: string, values?: Record<string, unknown>) => string;

/**
 * The staff error codes of the class-check pages (§9.5) and their wording
 * under `assessments.errors.*`. Only these codes reach a translation key; any
 * other code keeps the shared wording of `errorMessageOf`. The four
 * child-facing codes live in the learner map (`utils/learning.ts`).
 */
export const ASSESSMENT_ERROR_KEYS: ReadonlyMap<string, string> = new Map([
    ['assessment.invalid_transition', 'invalidTransition'],
    ['assessment.not_open', 'notOpen'],
    ['assessment.has_responses', 'hasResponses'],
    ['assessment.open_limit', 'openLimit'],
    ['assessment.incomplete', 'incomplete'],
    ['assessment.draft_limit', 'draftLimit'],
    ['resource.conflict', 'conflict'],
    ['curriculum_version.no_published', 'curriculumMissing'],
]);

/** The teacher's message for a failed request: a class-check code's own wording, else the shared one. */
export function assessmentErrorMessage(error: unknown, t: Translate): string {
    if (error instanceof ApiError) {
        const key = ASSESSMENT_ERROR_KEYS.get(error.code);

        if (key !== undefined) {
            return t(`assessments.errors.${key}`);
        }
    }

    return errorMessageOf(error, t);
}

/**
 * Refusals that mean the page shows an out-of-date check (another teacher of
 * the same class saved, published or closed it meanwhile): the page reloads
 * the check and keeps the explanation.
 */
export function isStaleAssessmentWrite(error: unknown): boolean {
    return (
        error instanceof ApiError &&
        (error.code === 'resource.conflict' || error.code === 'assessment.invalid_transition')
    );
}

const PROBLEM_CODES: readonly AssessmentProblemCode[] = [
    'items_too_few',
    'question_outdated',
    'question_unavailable',
    'window_missing',
    'opens_in_past',
    'curriculum_changed',
];

/** The problems a refused publish (`assessment.incomplete`) carries; unknown codes are left out. */
export function problemsOf(error: unknown): AssessmentProblem[] {
    if (!(error instanceof ApiError) || error.code !== 'assessment.incomplete') {
        return [];
    }

    const problems = error.details.problems;

    if (!Array.isArray(problems)) {
        return [];
    }

    return problems.flatMap((entry): AssessmentProblem[] => {
        if (typeof entry !== 'object' || entry === null) {
            return [];
        }

        const { code, position, current_question_id: current } = entry as Record<string, unknown>;

        return PROBLEM_CODES.includes(code as AssessmentProblemCode)
            ? [
                  {
                      code: code as AssessmentProblemCode,
                      position: typeof position === 'number' ? position : null,
                      current_question_id: typeof current === 'string' ? current : null,
                  },
              ]
            : [];
    });
}

/** In-app statuses, then paper ones, in the order the pages list them. */
export const IN_APP_STATUSES: readonly ChildResultStatus[] = [
    'submitted',
    'in_progress',
    'ended_unsubmitted',
    'not_started',
];
export const PAPER_STATUSES: readonly ChildResultStatus[] = ['entered', 'absent', 'not_entered'];

/**
 * A whole number typed by the teacher, in Bengali or Latin digits, with an
 * optional minus sign; null when it is not one.
 */
export function parseWholeNumber(value: string): number | null {
    const text = toLatinDigits(value.trim()).replace(/^[−–]/, '-');

    return /^-?\d{1,7}$/.test(text) ? Number(text) : null;
}

/** A mark as the teacher entered it, before it is sent. */
export interface MarkDraft {
    letter: string | null;
    number: string;
    noAnswer: boolean;
}

/** The mark sent for one item, or null while the item has no answer yet. */
export function markInput(
    itemId: string,
    type: 'choice' | 'blank' | 'number',
    draft: MarkDraft,
): PaperMarkInput | null {
    if (draft.noAnswer) {
        return { item_id: itemId, no_answer: true };
    }

    if (type === 'number') {
        const number = parseWholeNumber(draft.number);

        return number === null ? null : { item_id: itemId, number };
    }

    return draft.letter === 'A' || draft.letter === 'B' || draft.letter === 'C' || draft.letter === 'D'
        ? { item_id: itemId, option_letter: draft.letter }
        : null;
}

/** An item of the check builder while the teacher edits it (sent as `question_ids` in this order). */
export interface DraftItem {
    question: BankQuestion;
    outdated: boolean;
    current_question_id: string | null;
    voided: boolean;
}

/** The participation counts of a check's own delivery, in list order (every status, or only those with children). */
export function participationOf(
    delivery: 'in_app' | 'paper',
    participation: Record<ChildResultStatus, number>,
    withZero = false,
): { status: ChildResultStatus; count: number }[] {
    return (delivery === 'paper' ? PAPER_STATUSES : IN_APP_STATUSES)
        .map((status) => ({ status, count: participation[status] ?? 0 }))
        .filter((entry) => withZero || entry.count > 0);
}

/** A draft item from the server's item row. */
export function draftItemOf(item: {
    question: BankQuestion;
    outdated: boolean;
    current_question_id: string | null;
    voided: boolean;
}): DraftItem {
    return {
        question: item.question,
        outdated: item.outdated,
        current_question_id: item.current_question_id,
        voided: item.voided,
    };
}

/** The Phase 5 class tools and the teacher permission each needs (§9.2). */
const CLASS_TOOLS = [
    ['class_insights', 'institute.class_insights.view'],
    ['assessments', 'institute.assessments.manage'],
] as const;

/**
 * The Phase 5 class tools an institute has paused for this account (D-101):
 * features whose teacher permission `/me` reports in `paused_permissions`,
 * except a feature never switched on at the institute (`never_enabled_features`):
 * it has not been rolled out there (O-11), so nothing was paused and nothing is
 * announced. Explanation only; `permissions` are already effective.
 */
export function pausedClassTools(
    contexts: readonly {
        institute_id: string;
        paused_permissions?: string[] | null;
        never_enabled_features?: string[] | null;
    }[],
    instituteId: string,
): ('class_insights' | 'assessments')[] {
    const context = contexts.find((entry) => entry.institute_id.toLowerCase() === instituteId.toLowerCase());
    const paused = context?.paused_permissions ?? [];
    const notStarted = context?.never_enabled_features ?? [];

    return CLASS_TOOLS.filter(
        ([feature, permission]) => paused.includes(permission) && !notStarted.includes(feature),
    ).map(([feature]) => feature);
}
