/**
 * Studio wording for API refusals and submission problems (spec §9.5).
 * Codes map to message keys only through the allow-lists below: a code this
 * build does not know falls back to the shared `errorMessageOf` (the server's
 * localized message) or to `studio.problems.unknown`, never to a raw key.
 */
import type { LocalizedText } from '@/api/contentTypes';
import { ApiError } from '@/api/errors';
import { errorMessageOf } from '@/utils/apiErrors';

type Translate = (key: string, values?: Record<string, unknown>) => string;

/** `curriculum_version.open_exists` → `curriculumVersionOpenExists`. */
export function camelCode(code: string): string {
    return code
        .split(/[._]/)
        .filter((part) => part !== '')
        .map((part, index) => (index === 0 ? part : `${part.charAt(0).toUpperCase()}${part.slice(1)}`))
        .join('');
}

/**
 * Every Phase 3 error code (§6.4) except `platform_role.target_ineligible`
 * (worded by the staff page), plus the two existing codes the studio words
 * itself.
 */
export const STUDIO_ERROR_CODES = [
    'curriculum.duplicate',
    'curriculum_version.open_exists',
    'curriculum_version.invalid_transition',
    'curriculum_version.author_only',
    'curriculum_version.self_review_forbidden',
    'curriculum_version.incomplete',
    'curriculum_version.prerequisite_cycle',
    'curriculum_version.document_changed',
    'curriculum_version.no_published',
    'content_version.open_exists',
    'content_version.invalid_transition',
    'content_version.author_only',
    'content_version.self_review_forbidden',
    'content_version.incomplete',
    'content_version.curriculum_outdated',
    'content_version.anchor_unavailable',
    'content_version.document_changed',
    'media.unavailable',
    'media.storage_failed',
    'academic_structure.subject_not_offered',
    'resource.conflict',
] as const;

/** Every submission problem code of curriculum (§5.4) and content (§5.5) versions, with Phase 5's (§5.1, §5.2). */
export const STUDIO_PROBLEM_CODES = [
    'textbook_title_missing',
    'no_chapters',
    'chapter_title_missing',
    'chapter_pages_missing',
    'chapter_without_topics',
    'topic_title_missing',
    'topic_pages_missing',
    'topic_outside_chapter',
    'topic_without_concepts',
    'exercise_outside_topic',
    'pages_beyond_page_count',
    'no_taught_concepts',
    'concept_name_missing',
    'taught_concept_not_introduced',
    'foundation_level_missing',
    'english_incomplete',
    'title_missing',
    'concepts_required',
    'pages_outside_topic',
    'primary_variant_empty',
    'primary_variant_not_explaining',
    'variant_requirement_unmet',
    'block_text_missing',
    'alt_missing',
    'transcript_missing',
    'audio_missing',
    'refresher_variants_not_allowed',
    'refresher_too_long',
    'refresher_minutes_required',
    'curriculum_outdated',
    // Phase 4 §5.3: check questions (11), mini-games (4) and pre-made slides (4).
    'checks_required',
    'checks_too_few',
    'checks_too_many',
    'check_prompt_missing',
    'check_explanation_missing',
    'check_hint_missing',
    'check_options_too_few',
    'check_answer_missing',
    'check_option_text_missing',
    'check_feedback_missing',
    'check_concept_missing',
    'check_items_too_few',
    'check_item_text_missing',
    'check_blank_marker',
    'check_texts_duplicate',
    'slide_alt_missing',
    'slide_transcript_missing',
    'slide_audio_missing',
    'slide_hold_missing',
    // Phase 5 §5.1 and §5.2: the misconception catalogue, wrong-answer links, practice sets and question sets.
    'misconception_texts_missing',
    'check_trap_equals_answer',
    'check_misconception_concept',
    'question_set_empty',
    'practice_target_missing',
    'practice_question_count',
    'practice_concept_mismatch',
    'practice_links_too_few',
    'practice_variants_not_allowed',
    'practice_too_long',
    'practice_minutes_required',
    // Interactive PowerPoint slides (O-16): a stored scene that no longer passes the current rules.
    'scene_invalid',
] as const;

/**
 * Why a stored PowerPoint scene no longer passes (the `reason` of a `scene_invalid` problem): every code
 * SceneValidator can report (`SceneValidator::CODES`, guarded by studio.spec.ts), and the two rules of the
 * slide row itself — `poster` (the row's picture is not the first slide's) and `alt` (its text is not).
 */
export const SCENE_INVALID_REASONS = [
    'shape',
    'unknown_key',
    'required',
    'version',
    'size_range',
    'number_type',
    'number_range',
    'text_type',
    'text_length',
    'text_markup',
    'alt_empty',
    'label_empty',
    'bool_type',
    'enum',
    'key_pattern',
    'key_duplicate',
    'media_ref',
    'start_unknown',
    'jump_unknown',
    'jump_shape',
    'layer_unknown',
    'hotspot_inert',
    'box_small',
    'box_outside',
    'offsets_order',
    'offsets_edge',
    'by_shape',
    'keyframe_shape',
    'repeat',
    'cycle_short',
    // Motion safety (D-248): a picture that would flash, shake or be toggled too fast for a child's eyes.
    'flash_rate',
    'shake_rate',
    'steps_dense',
    'slides_empty',
    'keyframes_few',
    'limit_slides',
    'limit_layers',
    'limit_hotspots',
    'limit_steps',
    'limit_animations',
    'limit_keyframes',
    'limit_media',
    'limit_bytes',
    'poster',
    'alt',
] as const;

const ERROR_KEYS: ReadonlyMap<string, string> = new Map(
    STUDIO_ERROR_CODES.map((code) => [code, `studio.errors.${camelCode(code)}`]),
);
const PROBLEM_KEYS: ReadonlyMap<string, string> = new Map(
    STUDIO_PROBLEM_CODES.map((code) => [code, `studio.problems.${camelCode(code)}`]),
);
const SCENE_REASON_KEYS: ReadonlyMap<string, string> = new Map(
    SCENE_INVALID_REASONS.map((reason) => [reason, `studio.sceneReasons.${camelCode(reason)}`]),
);

/** The message key for an allow-listed code, or null. */
export function studioErrorKey(code: string): string | null {
    return ERROR_KEYS.get(code) ?? null;
}

export function studioProblemKey(code: string): string {
    return PROBLEM_KEYS.get(code) ?? 'studio.problems.unknown';
}

/** A problem as the API sends it: its code, and for `scene_invalid` the reason. */
export interface ReasonedProblem {
    code: string;
    reason?: string;
}

/** The message key of the reason of a `scene_invalid` problem; a reason this build does not know is `other`. */
export function studioSceneReasonKey(reason: string | undefined): string {
    return (reason === undefined ? undefined : SCENE_REASON_KEYS.get(reason)) ?? 'studio.sceneReasons.other';
}

/** The sentence for a problem: its code's wording, and for `scene_invalid` the reason in plain words inside it. */
export function studioProblemText(problem: ReasonedProblem, t: Translate): string {
    const key = studioProblemKey(problem.code);

    return problem.code === 'scene_invalid' ? t(key, { reason: t(studioSceneReasonKey(problem.reason)) }) : t(key);
}

/** A form-level message for a failed studio request. */
export function studioErrorMessage(error: unknown, t: Translate): string {
    const key = error instanceof ApiError ? studioErrorKey(error.code) : null;

    return key !== null ? t(key) : errorMessageOf(error, t);
}

export function isConflict(error: unknown): boolean {
    return error instanceof ApiError && error.code === 'resource.conflict';
}

/** Bangla or English text of a staff view, falling back to whichever exists. */
export function textOf(locale: string, text: LocalizedText | null | undefined): string {
    if (!text) {
        return '';
    }

    return (locale === 'en' ? (text.en ?? text.bn) : (text.bn ?? text.en)) ?? '';
}

/** The studio's review messages and reasons: 10–2000 characters after trimming (§6.3). */
export const MESSAGE_MIN = 10;
export const MESSAGE_MAX = 2000;

export function messageLengthValid(value: string): boolean {
    const length = value.trim().length;

    return length >= MESSAGE_MIN && length <= MESSAGE_MAX;
}
