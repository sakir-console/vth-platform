/**
 * The editable copy of a lesson document. Every block keeps its text as the
 * author typed it, in one body per language (English only once the author
 * adds it), and is converted into the typed `BlockInput` of the API only when
 * the document is sent. Blocks, list items and spans are sent in the order
 * shown and never dropped, so the index in a server error path
 * (`variants.primary.3.translations.bn.spans.0.text`) is the index on screen.
 * Check questions (with their options and items) and pre-made slides follow
 * the same rule (`check_questions.2.options.1.translations.en.feedback`,
 * `slides.drawing.0.translations.bn.alt`), and the Studio always sends both
 * lists (Phase 4 §5.1).
 *
 * Phase 5 (D-202, D-203): a wrong option or tile, and a wrong number, may
 * name the misconception it comes from, and a practice set names its target.
 * A link or target whose misconception is not in the version's
 * `available_misconceptions` (the current edition dropped it) stays in the
 * draft, is shown as "will be dropped on save", and is sent as null (a wrong
 * number is left out), so a save never meets `misconception_unknown` for it.
 * A question set sends no explanation and no minutes.
 */
import { markRaw } from 'vue';

import type {
    BlockInput,
    CheckItemInput,
    CheckOptionInput,
    CheckQuestionInput,
    CheckQuestionType,
    ContentDocumentInput,
    ContentVersionDetail,
    EditorBlock,
    EditorCheckQuestion,
    EditorSlide,
    SlideInput,
    SlideTexts,
    SlideType,
} from '@/api/content';
import type { BlockType, CalloutTone, ContentKind, Locale, LocalizedText, Variant } from '@/api/contentTypes';
import { VARIANTS } from '@/api/contentTypes';
import { type DraftText, parseNumber, uid } from '@/components/curriculum/draft';
import { type ConversionNote, SCENE_LIMITS, type Scene, type SceneSlide } from '@/components/slides/scene/types';
import { toLatinDigits } from '@/utils/digits';

export { move, uid } from '@/components/curriculum/draft';
export type { DraftText } from '@/components/curriculum/draft';

export const BLOCK_TYPES: readonly BlockType[] = [
    'heading',
    'paragraph',
    'steps',
    'example',
    'image',
    'audio',
    'callout',
];
/** A lesson names at most ten concepts (§5.5). */
export const MAX_CONCEPTS = 10;
export const CALLOUT_TONES: readonly CalloutTone[] = ['tip', 'remember', 'real_life', 'careful'];

export interface DraftItem {
    uid: string;
    text: string;
}
export interface DraftSpan {
    uid: string;
    text: string;
    strong: boolean;
}
/** The fields of every block type in one shape; each type sends only its own (§5.6). */
export interface DraftBody {
    text: string;
    spans: DraftSpan[];
    items: DraftItem[];
    problem: string;
    steps: DraftItem[];
    answer: string;
    alt: string;
    caption: string;
    transcript: string;
    audio_media_id: string;
}
export interface DraftBlock {
    uid: string;
    id: string | null;
    type: BlockType;
    /** Image settings: an image that only decorates has no alternative text. */
    decorative: boolean;
    /** Callout settings. */
    tone: CalloutTone;
    image_media_id: string;
    bn: DraftBody;
    /** Null until the author adds English. */
    en: DraftBody | null;
}
export interface LessonDraft {
    title: DraftText;
    summary: DraftText;
    curriculum_topic_id: string;
    curriculum_exercise_id: string;
    learning_concept_ids: string[];
    page_start: string;
    page_end: string;
    estimated_minutes: string;
    variants: Record<Variant, DraftBlock[]>;
    check_questions: CheckDraft[];
    slides: Record<Variant, SlideDraft[]>;
    /** Whether each way of explaining is written as blocks or as pre-made slides (never sent). */
    sources: Record<Variant, DeckSource>;
    /** The content's kind (never sent): a question set sends no minutes, and only a practice set a target. */
    kind: ContentKind;
    /** A practice set's target misconception, '' for none (Phase 5). */
    practice_target: string;
    /** The misconceptions a link or target may name now (never sent: the version's `available_misconceptions`). */
    available_misconception_ids: string[];
}

export const item = (text = ''): DraftItem => ({ uid: uid(), text });
export const span = (text = '', strong = false): DraftSpan => ({ uid: uid(), text, strong });

/** An empty body with the one list entry a new block of its type starts with. */
export function emptyBody(type: BlockType): DraftBody {
    return {
        text: '',
        spans: type === 'paragraph' ? [span()] : [],
        items: type === 'steps' ? [item()] : [],
        problem: '',
        steps: [],
        answer: '',
        alt: '',
        caption: '',
        transcript: '',
        audio_media_id: '',
    };
}

export function emptyBlock(type: BlockType): DraftBlock {
    return {
        uid: uid(),
        id: null,
        type,
        decorative: false,
        tone: 'tip',
        image_media_id: '',
        bn: emptyBody(type),
        en: null,
    };
}

const text = (value: LocalizedText | null | undefined): DraftText => ({ bn: value?.bn ?? '', en: value?.en ?? '' });
const numberText = (value: number | null): string => (value === null ? '' : String(value));

function bodyFrom(block: EditorBlock, locale: Locale): DraftBody | null {
    const body = emptyBody(block.type);
    body.spans = [];
    body.items = [];

    switch (block.type) {
        case 'heading': {
            const source = block.translations[locale];

            return source === null ? null : { ...body, text: source.text ?? '' };
        }
        case 'paragraph': {
            const source = block.translations[locale];

            return source === null
                ? null
                : { ...body, spans: source.spans.map((entry) => span(entry.text, entry.strong)) };
        }
        case 'steps': {
            const source = block.translations[locale];

            return source === null ? null : { ...body, items: source.items.map((entry) => item(entry)) };
        }
        case 'example': {
            const source = block.translations[locale];

            return source === null
                ? null
                : {
                      ...body,
                      problem: source.problem ?? '',
                      steps: source.steps.map((entry) => item(entry)),
                      answer: source.answer ?? '',
                  };
        }
        case 'image': {
            const source = block.translations[locale];

            return source === null ? null : { ...body, alt: source.alt ?? '', caption: source.caption ?? '' };
        }
        case 'audio': {
            const source = block.translations[locale];

            return source === null
                ? null
                : { ...body, transcript: source.transcript ?? '', audio_media_id: source.audio_media_id };
        }
        case 'callout': {
            const source = block.translations[locale];

            return source === null ? null : { ...body, text: source.text ?? '' };
        }
    }
}

export function blockFrom(block: EditorBlock): DraftBlock {
    return {
        uid: uid(),
        id: block.id,
        type: block.type,
        decorative: block.type === 'image' ? block.settings.decorative : false,
        tone: block.type === 'callout' ? block.settings.tone : 'tip',
        image_media_id: block.type === 'image' ? block.image_media_id : '',
        bn: bodyFrom(block, 'bn') ?? emptyBody(block.type),
        en: bodyFrom(block, 'en'),
    };
}

export function draftFromVersion(version: ContentVersionDetail): LessonDraft {
    const variants = {} as Record<Variant, DraftBlock[]>;

    for (const [variant, blocks] of Object.entries(version.variants) as [Variant, EditorBlock[]][]) {
        variants[variant] = blocks.map(blockFrom);
    }

    for (const variant of VARIANTS) {
        variants[variant] ??= [];
    }

    const slides = slidesFrom(version);

    return {
        title: text(version.title),
        summary: text(version.summary),
        curriculum_topic_id: version.topic?.id ?? '',
        curriculum_exercise_id: version.exercise?.id ?? '',
        learning_concept_ids: version.concepts.map((concept) => concept.learning_concept_id),
        page_start: numberText(version.page_start),
        page_end: numberText(version.page_end),
        estimated_minutes: numberText(version.estimated_minutes),
        variants,
        check_questions: checksFrom(version),
        slides,
        sources: sourcesOf(slides),
        kind: version.kind,
        practice_target: version.practice_target?.learning_misconception_id ?? '',
        available_misconception_ids: (version.available_misconceptions ?? []).map(
            (entry) => entry.learning_misconception_id,
        ),
    };
}

/** Whether a misconception may be linked now; a link to any other is dropped on save. */
export function isAvailable(draft: Pick<LessonDraft, 'available_misconception_ids'>, id: string): boolean {
    return id !== '' && draft.available_misconception_ids.includes(id);
}

const orNull = (value: string): string | null => (value.trim() === '' ? null : value.trim());
const localized = (value: DraftText): LocalizedText => ({ bn: orNull(value.bn), en: orNull(value.en) });
const texts = (list: DraftItem[]): string[] => list.map((entry) => entry.text.trim());

function isEmptyAudio(body: DraftBody): boolean {
    return body.audio_media_id === '' && body.transcript.trim() === '';
}

/** The block as the API expects it (§5.6); settings and media belong to the block, bodies to a language. */
export function blockInput(block: DraftBlock): BlockInput {
    const base = { id: block.id };

    switch (block.type) {
        case 'heading': {
            const body = (source: DraftBody) => ({ text: orNull(source.text) });

            return {
                ...base,
                type: 'heading',
                settings: {},
                image_media_id: null,
                translations: { bn: body(block.bn), en: block.en ? body(block.en) : null },
            };
        }
        case 'paragraph': {
            const body = (source: DraftBody) => ({
                spans: source.spans.map((entry) => ({ text: entry.text, strong: entry.strong })),
            });

            return {
                ...base,
                type: 'paragraph',
                settings: {},
                image_media_id: null,
                translations: { bn: body(block.bn), en: block.en ? body(block.en) : null },
            };
        }
        case 'steps': {
            const body = (source: DraftBody) => ({ items: texts(source.items) });

            return {
                ...base,
                type: 'steps',
                settings: {},
                image_media_id: null,
                translations: { bn: body(block.bn), en: block.en ? body(block.en) : null },
            };
        }
        case 'example': {
            const body = (source: DraftBody) => ({
                problem: orNull(source.problem),
                steps: texts(source.steps),
                answer: orNull(source.answer),
            });

            return {
                ...base,
                type: 'example',
                settings: {},
                image_media_id: null,
                translations: { bn: body(block.bn), en: block.en ? body(block.en) : null },
            };
        }
        case 'image': {
            const body = (source: DraftBody) => ({
                alt: block.decorative ? null : orNull(source.alt),
                caption: orNull(source.caption),
            });

            return {
                ...base,
                type: 'image',
                settings: { decorative: block.decorative },
                image_media_id: block.image_media_id,
                translations: { bn: body(block.bn), en: block.en ? body(block.en) : null },
            };
        }
        case 'audio': {
            // A language with neither audio nor transcript has no translation row (the problem list says
            // `audio_missing`); a transcript without audio is still sent, so the server points at the missing audio.
            const body = (source: DraftBody | null) =>
                source === null || isEmptyAudio(source)
                    ? null
                    : { transcript: orNull(source.transcript), audio_media_id: source.audio_media_id };

            return {
                ...base,
                type: 'audio',
                settings: {},
                image_media_id: null,
                translations: { bn: body(block.bn), en: body(block.en) },
            };
        }
        case 'callout': {
            const body = (source: DraftBody) => ({ text: orNull(source.text) });

            return {
                ...base,
                type: 'callout',
                settings: { tone: block.tone },
                image_media_id: null,
                translations: { bn: body(block.bn), en: block.en ? body(block.en) : null },
            };
        }
    }
}

/** The document as PUT /document expects it. */
export function documentInput(draft: LessonDraft, version: number): ContentDocumentInput {
    const input: ContentDocumentInput = {
        version,
        title: localized(draft.title),
        summary: localized(draft.summary),
        curriculum_topic_id: draft.curriculum_topic_id === '' ? null : draft.curriculum_topic_id,
        curriculum_exercise_id: draft.curriculum_exercise_id === '' ? null : draft.curriculum_exercise_id,
        learning_concept_ids: [...draft.learning_concept_ids],
        page_start: parseNumber(draft.page_start),
        page_end: parseNumber(draft.page_end),
        // A question set has no minutes (the API prohibits them); its explanation lists stay empty.
        estimated_minutes: draft.kind === 'question_set' ? null : parseNumber(draft.estimated_minutes),
        variants: {
            primary: draft.variants.primary.map(blockInput),
            simpler_words: draft.variants.simpler_words.map(blockInput),
            drawing: draft.variants.drawing.map(blockInput),
            real_life: draft.variants.real_life.map(blockInput),
            small_steps: draft.variants.small_steps.map(blockInput),
        },
        check_questions: checksInput(draft),
        slides: slidesInput(draft),
    };

    if (draft.kind === 'practice') {
        input.practice_target = isAvailable(draft, draft.practice_target)
            ? { learning_misconception_id: draft.practice_target }
            : null;
    }

    return input;
}

/** What the saved document looks like, for unsaved-change detection. */
export function fingerprint(draft: LessonDraft): string {
    return JSON.stringify(documentInput(draft, 0));
}

/**
 * Number fields that are not whole numbers, by their API path, refused before sending: pages and minutes,
 * every slide's time on screen and every number question's answer (a sign and up to five digits).
 */
export function numberErrors(
    draft: LessonDraft,
    message: string,
    messages: { answer?: string; hold?: string } = {},
): Record<string, string> {
    const errors: Record<string, string> = {};

    for (const field of ['page_start', 'page_end', 'estimated_minutes'] as const) {
        const value = toLatinDigits(draft[field].trim());

        if (value !== '' && !/^\d{1,4}$/.test(value)) {
            errors[field] = message;
        }
    }

    draft.check_questions.forEach((question, index) => {
        if (question.type === 'number' && parseAnswer(question.number_answer) === undefined) {
            errors[`check_questions.${index}.number_answer`] = messages.answer ?? message;
        }

        if (question.type === 'number') {
            const sent = sentWrongNumbers(draft, question);

            // By the row's place on screen, where the error is shown.
            question.wrong_numbers.forEach((row, n) => {
                if (sent.includes(row) && typeof parseAnswer(row.value) !== 'number') {
                    errors[`check_questions.${index}.wrong_numbers.${n}.value`] = messages.answer ?? message;
                }
            });
        }
    });

    for (const variant of VARIANTS) {
        draft.slides[variant].forEach((slide, index) => {
            const value = toLatinDigits(slide.hold_seconds.trim());

            if (value !== '' && !/^\d{1,2}$/.test(value)) {
                errors[`slides.${variant}.${index}.hold_seconds`] = messages.hold ?? message;
            }
        });
    }

    return errors;
}

// ——— Check questions (Phase 4 §5.1, D-150, D-191) ———

export const CHECK_TYPES: readonly CheckQuestionType[] = ['choice', 'number', 'match', 'order', 'blank'];
/** A version holds at most eight questions (`vth.content.checks.max_per_version`). */
export const MAX_CHECKS = 8;
/** A question set holds up to twenty (`vth.assessment.question_set_questions_max`, Phase 5). */
export const MAX_QUESTION_SET_CHECKS = 20;
/** A number question names at most three wrong numbers (`vth.misconceptions.wrong_numbers_max`). */
export const MAX_WRONG_NUMBERS = 3;
/** A practice set runs one to five minutes (`vth.practice.set_minutes_max`). */
export const PRACTICE_MINUTES_MAX = 5;

export function maxChecksFor(kind: ContentKind): number {
    return kind === 'question_set' ? MAX_QUESTION_SET_CHECKS : MAX_CHECKS;
}
/** Choice and blank questions: 2–4 options (tiles), exactly one correct. */
export const OPTION_LIMITS = { min: 2, max: 4 } as const;
/** Match: 3–4 pairs; order: 3–5 items. */
export const ITEM_LIMITS = { match: { min: 3, max: 4 }, order: { min: 3, max: 5 } } as const;
/** How many options, pairs or items a new question starts with (the recommended minimum). */
const STARTING_ENTRIES = 3;

export const usesOptions = (type: CheckQuestionType): boolean => type === 'choice' || type === 'blank';
export const usesItems = (type: CheckQuestionType): type is 'match' | 'order' => type === 'match' || type === 'order';
/** A hint is written only for number, match and order questions (D-152). */
export const usesHint = (type: CheckQuestionType): boolean => type === 'number' || usesItems(type);

export interface CheckQuestionBody {
    prompt: string;
    explanation: string;
    hint: string;
}
export interface CheckOptionBody {
    text: string;
    feedback: string;
}
export interface CheckItemBody {
    text: string;
    match_text: string;
    feedback: string;
}
export interface DraftCheckOption {
    uid: string;
    id: string | null;
    is_correct: boolean;
    bn: CheckOptionBody;
    en: CheckOptionBody;
    /** The misconception a wrong option or tile comes from, '' for none (never sent for the correct one). */
    misconception: string;
}
/** A wrong number of a number question and the misconception it comes from (Phase 5). */
export interface DraftWrongNumber {
    uid: string;
    value: string;
    misconception: string;
}
export interface DraftCheckItem {
    uid: string;
    id: string | null;
    bn: CheckItemBody;
    en: CheckItemBody;
}
/**
 * One check question. Its options and items keep both language bodies; the English ones are sent only
 * while the question has English (`en` is not null), so turning English off and on again keeps the text.
 */
export interface CheckDraft {
    uid: string;
    id: string | null;
    type: CheckQuestionType;
    learning_concept_id: string;
    number_answer: string;
    bn: CheckQuestionBody;
    /** Null until the author adds English. */
    en: CheckQuestionBody | null;
    /** Choice and blank. Kept while another type is chosen for an unsaved question, but not sent. */
    options: DraftCheckOption[];
    /** Match (the pairs, in left order) and order (the items, in their correct order). */
    items: DraftCheckItem[];
    /** Number questions: up to three wrong numbers, each with its misconception. */
    wrong_numbers: DraftWrongNumber[];
}

const questionBody = (): CheckQuestionBody => ({ prompt: '', explanation: '', hint: '' });
const optionBody = (): CheckOptionBody => ({ text: '', feedback: '' });
const itemBody = (): CheckItemBody => ({ text: '', match_text: '', feedback: '' });

export function emptyOption(isCorrect = false): DraftCheckOption {
    return { uid: uid(), id: null, is_correct: isCorrect, bn: optionBody(), en: optionBody(), misconception: '' };
}

export function emptyWrongNumber(misconception = ''): DraftWrongNumber {
    return { uid: uid(), value: '', misconception };
}

export function emptyItem(): DraftCheckItem {
    return { uid: uid(), id: null, bn: itemBody(), en: itemBody() };
}

/** Gives a question the options or items its type needs, when it has none yet. */
export function fillEntries(question: CheckDraft): void {
    if (usesOptions(question.type) && question.options.length === 0) {
        question.options = Array.from({ length: STARTING_ENTRIES }, () => emptyOption());
    }

    if (usesItems(question.type) && question.items.length === 0) {
        question.items = Array.from({ length: STARTING_ENTRIES }, emptyItem);
    }
}

export function emptyCheck(type: CheckQuestionType, conceptId = ''): CheckDraft {
    const question: CheckDraft = {
        uid: uid(),
        id: null,
        type,
        learning_concept_id: conceptId,
        number_answer: '',
        bn: questionBody(),
        en: null,
        options: [],
        items: [],
        wrong_numbers: [],
    };
    fillEntries(question);

    return question;
}

const str = (value: string | null | undefined): string => value ?? '';

export function checkFrom(question: EditorCheckQuestion): CheckDraft {
    const { bn, en } = question.translations;

    return {
        uid: uid(),
        id: question.id,
        type: question.type,
        learning_concept_id: question.learning_concept_id ?? '',
        number_answer: question.number_answer === null ? '' : String(question.number_answer),
        bn: { prompt: str(bn?.prompt), explanation: str(bn?.explanation), hint: str(bn?.hint) },
        en: en === null ? null : { prompt: str(en.prompt), explanation: str(en.explanation), hint: str(en.hint) },
        options: [...question.options]
            .sort((a, b) => a.position - b.position)
            .map((option) => ({
                uid: uid(),
                id: option.id,
                is_correct: option.is_correct,
                bn: { text: str(option.translations.bn?.text), feedback: str(option.translations.bn?.feedback) },
                en: { text: str(option.translations.en?.text), feedback: str(option.translations.en?.feedback) },
                misconception: option.learning_misconception_id ?? '',
            })),
        items: [...question.items]
            .sort((a, b) => a.position - b.position)
            .map((entry) => ({
                uid: uid(),
                id: entry.id,
                bn: {
                    text: str(entry.translations.bn?.text),
                    match_text: str(entry.translations.bn?.match_text),
                    feedback: str(entry.translations.bn?.feedback),
                },
                en: {
                    text: str(entry.translations.en?.text),
                    match_text: str(entry.translations.en?.match_text),
                    feedback: str(entry.translations.en?.feedback),
                },
            })),
        wrong_numbers: (question.wrong_numbers ?? []).map((row) => ({
            uid: uid(),
            value: String(row.value),
            misconception: row.learning_misconception_id,
        })),
    };
}

export function checksFrom(version: ContentVersionDetail): CheckDraft[] {
    return [...(version.check_questions ?? [])].sort((a, b) => a.position - b.position).map(checkFrom);
}

/**
 * A number answer as sent: null when empty, the integer when it is one (Bengali digits accepted), and
 * `undefined` when it is not a whole number of at most five digits.
 */
export function parseAnswer(value: string): number | null | undefined {
    const text = toLatinDigits(value.trim()).replace(/^[−–]/, '-');

    if (text === '') {
        return null;
    }

    return /^-?\d{1,5}$/.test(text) ? Number(text) : undefined;
}

/**
 * The wrong numbers a number question sends: no empty row, and no row whose misconception the version can no
 * longer link (the current edition dropped it), so a save never meets `misconception_unknown` for it.
 */
export function sentWrongNumbers(
    draft: Pick<LessonDraft, 'available_misconception_ids'>,
    question: CheckDraft,
): DraftWrongNumber[] {
    return question.wrong_numbers.filter((row) =>
        row.misconception === '' ? row.value.trim() !== '' : isAvailable(draft, row.misconception),
    );
}

/** The question as the API expects it (§5.1): only the fields and lists its type has. */
export function checkInput(
    question: CheckDraft,
    draft: Pick<LessonDraft, 'available_misconception_ids'> = { available_misconception_ids: [] },
): CheckQuestionInput {
    const english = question.en !== null;
    const hint = usesHint(question.type);
    const match = question.type === 'match';
    const texts = (body: CheckQuestionBody) => ({
        prompt: orNull(body.prompt),
        explanation: orNull(body.explanation),
        hint: hint ? orNull(body.hint) : null,
    });
    const option = (entry: DraftCheckOption): CheckOptionInput => ({
        id: entry.id,
        is_correct: entry.is_correct,
        translations: {
            bn: { text: orNull(entry.bn.text), feedback: orNull(entry.bn.feedback) },
            en: english ? { text: orNull(entry.en.text), feedback: orNull(entry.en.feedback) } : null,
        },
        // Only a wrong option names a misconception, and only one the version may link now.
        learning_misconception_id:
            !entry.is_correct && isAvailable(draft, entry.misconception) ? entry.misconception : null,
    });
    const itemTexts = (body: CheckItemBody) => ({
        text: orNull(body.text),
        match_text: match ? orNull(body.match_text) : null,
        feedback: match ? orNull(body.feedback) : null,
    });
    const item = (entry: DraftCheckItem): CheckItemInput => ({
        id: entry.id,
        translations: { bn: itemTexts(entry.bn), en: english ? itemTexts(entry.en) : null },
    });
    const answer = question.type === 'number' ? parseAnswer(question.number_answer) : null;
    const input: CheckQuestionInput = {
        id: question.id,
        type: question.type,
        learning_concept_id: question.learning_concept_id === '' ? null : question.learning_concept_id,
        // A value the editor cannot read is sent as typed, so the server names the field.
        number_answer: answer === undefined ? question.number_answer.trim() : answer,
        translations: { bn: texts(question.bn), en: question.en === null ? null : texts(question.en) },
        options: usesOptions(question.type) ? question.options.map(option) : [],
        items: usesItems(question.type) ? question.items.map(item) : [],
    };

    if (question.type === 'number') {
        input.wrong_numbers = sentWrongNumbers(draft, question).map((row) => {
            const value = parseAnswer(row.value);

            // A value the editor cannot read is sent as typed, so the server names the field.
            return {
                value: typeof value === 'number' ? value : row.value.trim(),
                learning_misconception_id: row.misconception,
            };
        });
    }

    return input;
}

export function checksInput(draft: LessonDraft): CheckQuestionInput[] {
    return draft.check_questions.map((question) => checkInput(question, draft));
}

/**
 * A blank question's prompt split at its one gap (`___`), as the child sees it; null unless it has exactly
 * one gap of three underscores and no other underscore.
 */
export function blankSentence(prompt: string): { before: string; after: string } | null {
    const parts = prompt.split('___');

    return parts.length === 2 && !parts.join('').includes('_') ? { before: parts[0]!, after: parts[1]! } : null;
}

// ——— Pre-made slides (Phase 4 §5.1, §5.7, D-185, D-187) ———

export type DeckSource = 'blocks' | 'slides';
/** At most 30 slides per way of explaining and 60 per version (D-185). */
export const MAX_SLIDES_PER_VARIANT = 30;
export const MAX_SLIDES_PER_VERSION = 60;
/** A refresher (and a practice set) has only a main explanation of at most 12 slides. */
export const MAX_REFRESHER_SLIDES = 12;

/** Refreshers and practice sets are explained by the main way only (Phase 5, D-206). */
export const primaryOnly = (kind: ContentKind): boolean => kind === 'refresher' || kind === 'practice';
/** `hold_seconds` is 3–60 (§5.1). */
export const HOLD_LIMITS = { min: 3, max: 60 } as const;

export interface SlideBody {
    visual_media_id: string;
    alt: string;
    caption: string;
    transcript: string;
    audio_media_id: string;
    /**
     * A scene row's interactive slides (O-16, docs/interactive-slides.md), null until a PowerPoint file has been
     * chosen. A scene is never edited in place, only replaced, so it is kept raw (not made reactive): it can be 200 KiB.
     */
    scene: Scene | null;
    /**
     * What the converter said about the file the scene came from (never sent, never saved): shown to the author
     * right after the file was chosen, gone after a reload. Kept raw like the scene.
     */
    sceneNotes: ConversionNote[];
}
export interface SlideDraft {
    uid: string;
    id: string | null;
    type: SlideType;
    hold_seconds: string;
    loop: boolean;
    still_frame: 'first' | 'last';
    bn: SlideBody;
    /** Null until the author adds English. */
    en: SlideBody | null;
    /** The English row shows the Bangla picture ("ইংরেজিতেও একই ছবি"). */
    same_visual: boolean;
}

export const emptySlideBody = (visual = ''): SlideBody => ({
    visual_media_id: visual,
    alt: '',
    caption: '',
    transcript: '',
    audio_media_id: '',
    scene: null,
    sceneNotes: [],
});

export function emptySlide(type: SlideType, visual = '', hold = ''): SlideDraft {
    return {
        uid: uid(),
        id: null,
        type,
        hold_seconds: hold,
        loop: false,
        still_frame: 'last',
        bn: emptySlideBody(visual),
        en: null,
        same_visual: true,
    };
}

/** The time on screen a new animation slide starts with: its length in whole seconds, within 3–60. */
export function holdFor(durationMs: number | null | undefined): string {
    if (durationMs === null || durationMs === undefined || !Number.isFinite(durationMs)) {
        return '';
    }

    return String(Math.max(HOLD_LIMITS.min, Math.min(HOLD_LIMITS.max, Math.ceil(durationMs / 1000))));
}

/** A copy of a scene that Vue never makes reactive: it is replaced as a whole, never edited. */
function rawScene(scene: Scene): Scene {
    return markRaw(JSON.parse(JSON.stringify(scene)) as Scene);
}

function slideBodyFrom(texts: SlideTexts | null): SlideBody | null {
    return texts === null
        ? null
        : {
              visual_media_id: texts.visual_media_id,
              alt: str(texts.alt),
              caption: str(texts.caption),
              transcript: str(texts.transcript),
              audio_media_id: str(texts.audio_media_id),
              scene: texts.scene ? rawScene(texts.scene) : null,
              sceneNotes: [],
          };
}

export function slideFrom(slide: EditorSlide): SlideDraft {
    const bn = slideBodyFrom(slide.translations.bn) ?? emptySlideBody();
    const en = slideBodyFrom(slide.translations.en);

    return {
        uid: uid(),
        id: slide.id,
        type: slide.type,
        hold_seconds: slide.hold_seconds === null ? '' : String(slide.hold_seconds),
        loop: slide.type === 'lottie' && slide.loop,
        still_frame: slide.still_frame ?? 'last',
        bn,
        en,
        same_visual: en === null || en.visual_media_id === bn.visual_media_id,
    };
}

export function slidesFrom(version: ContentVersionDetail): Record<Variant, SlideDraft[]> {
    const slides = {} as Record<Variant, SlideDraft[]>;

    for (const variant of VARIANTS) {
        slides[variant] = [...(version.slides?.[variant] ?? [])].sort((a, b) => a.position - b.position).map(slideFrom);
    }

    return slides;
}

function sourcesOf(slides: Record<Variant, SlideDraft[]>): Record<Variant, DeckSource> {
    const sources = {} as Record<Variant, DeckSource>;

    for (const variant of VARIANTS) {
        sources[variant] = slides[variant].length > 0 ? 'slides' : 'blocks';
    }

    return sources;
}

// ——— Scene decks: a PowerPoint turned into interactive slides (O-16, docs/interactive-slides.md) ———

/** A scene row's alt text is the start slide's, at most 250 characters (the slide row's own limit). */
const SCENE_POSTER_ALT_MAX = 250;

/** The slide a scene opens on: the one `start` names, else the first. */
function sceneStartSlide(scene: Scene | null): SceneSlide | null {
    if (scene === null) {
        return null;
    }

    return scene.slides.find((slide) => slide.key === scene.start) ?? scene.slides[0] ?? null;
}

/** The scene row's picture (the poster): the start slide's base picture, '' without a scene. */
export function sceneBaseOf(scene: Scene | null): string {
    return sceneStartSlide(scene)?.base ?? '';
}

/** The scene row's alt text: the start slide's alt cut at 250 characters (never inside a surrogate pair). */
export function sceneAltOf(scene: Scene | null): string {
    return [...(sceneStartSlide(scene)?.alt ?? '')].slice(0, SCENE_POSTER_ALT_MAX).join('').trim();
}

/**
 * Puts a converted scene, with what the converter said about the file, into one language of a scene row. The scene
 * is replaced as a whole (a copy that Vue does not watch); the row's picture and description follow the start slide.
 */
export function setScene(body: SlideBody, scene: Scene, notes: readonly ConversionNote[] = []): void {
    body.scene = rawScene(scene);
    body.sceneNotes = markRaw([...notes]);
    body.visual_media_id = sceneBaseOf(body.scene);
    body.alt = sceneAltOf(body.scene);
}

/** A new scene row (a whole PowerPoint deck), with its Bangla scene when there is one. */
export function sceneSlide(scene?: Scene, notes: readonly ConversionNote[] = []): SlideDraft {
    const slide = emptySlide('scene');

    if (scene !== undefined) {
        setScene(slide.bn, scene, notes);
    }

    return slide;
}

/** A scene row as the API expects it: no timing, loop, still frame, caption or narration; the scene itself. */
function sceneSlideInput(slide: SlideDraft): SlideInput {
    const texts = (body: SlideBody): SlideTexts => ({
        visual_media_id: sceneBaseOf(body.scene),
        alt: orNull(sceneAltOf(body.scene)),
        caption: null,
        transcript: null,
        audio_media_id: null,
        scene: body.scene,
    });

    return {
        id: slide.id,
        type: 'scene',
        hold_seconds: null,
        loop: false,
        still_frame: null,
        translations: { bn: texts(slide.bn), en: slide.en === null ? null : texts(slide.en) },
    };
}

export interface SceneMessages {
    /** A scene row must be the only slide of its way of explaining. */
    alone: string;
    /** The Bangla scene has no slides yet: no file was chosen. */
    empty: string;
    /** More slides than a scene may hold. */
    tooMany: string;
    /** English was added but has no scene (English is all or nothing, D-187). */
    english: string;
}

/**
 * The scene rules the server enforces that can be checked without the server, by API path, refused before sending
 * (docs/interactive-slides.md): a scene row stands alone in its way of explaining, holds at least one slide and at
 * most 40, and English is all or nothing. The scene's own contents are the converter's output and the server's check.
 */
export function sceneErrors(draft: LessonDraft, messages: SceneMessages): Record<string, string> {
    const errors: Record<string, string> = {};

    for (const variant of VARIANTS) {
        const rows = draft.slides[variant];

        if (!rows.some((row) => row.type === 'scene')) {
            continue;
        }

        if (rows.length > 1) {
            errors[`slides.${variant}`] = messages.alone;
        }

        rows.forEach((row, index) => {
            if (row.type !== 'scene') {
                return;
            }

            const check = (scene: Scene | null, lang: Locale, missing: string): void => {
                const path = `slides.${variant}.${index}.translations.${lang}.scene`;

                if (scene === null || scene.slides.length === 0) {
                    errors[path] = missing;
                } else if (scene.slides.length > SCENE_LIMITS.slides) {
                    errors[path] = messages.tooMany;
                }
            };

            check(row.bn.scene, 'bn', messages.empty);

            if (row.en !== null) {
                check(row.en.scene, 'en', messages.english);
            }
        });
    }

    return errors;
}

/** The slide as the API expects it: animation settings only on an animation slide, the scene on a scene row. */
export function slideInput(slide: SlideDraft): SlideInput {
    if (slide.type === 'scene') {
        return sceneSlideInput(slide);
    }

    const hold = toLatinDigits(slide.hold_seconds.trim());
    const lottie = slide.type === 'lottie';
    const texts = (body: SlideBody, visual: string): SlideTexts => ({
        visual_media_id: visual,
        alt: orNull(body.alt),
        caption: orNull(body.caption),
        // A transcript without narration is still sent, so the server points at the missing recording.
        transcript: orNull(body.transcript),
        audio_media_id: body.audio_media_id === '' ? null : body.audio_media_id,
    });

    return {
        id: slide.id,
        type: slide.type,
        hold_seconds: /^\d{1,2}$/.test(hold) ? Number(hold) : null,
        loop: lottie && slide.loop,
        still_frame: lottie ? slide.still_frame : null,
        translations: {
            bn: texts(slide.bn, slide.bn.visual_media_id),
            en:
                slide.en === null
                    ? null
                    : texts(slide.en, slide.same_visual ? slide.bn.visual_media_id : slide.en.visual_media_id),
        },
    };
}

export function slidesInput(draft: LessonDraft): Record<Variant, SlideInput[]> {
    const slides = {} as Record<Variant, SlideInput[]>;

    for (const variant of VARIANTS) {
        slides[variant] = draft.slides[variant].map(slideInput);
    }

    return slides;
}

/** How many slides a way of explaining shows the child: a PowerPoint row is all the slides of its Bangla scene. */
export function deckSlideCount(rows: readonly SlideDraft[]): number {
    return rows.reduce((sum, row) => sum + (row.type === 'scene' ? (row.bn.scene?.slides.length ?? 0) : 1), 0);
}

export function slideTotal(slides: Record<Variant, SlideDraft[]>): number {
    return VARIANTS.reduce((sum, variant) => sum + slides[variant].length, 0);
}

/**
 * How many slides one import may still add to a way of explaining:
 * `min(30, 30 − the variant's slides, 60 − the version's slides)` (D-189).
 */
export function slideCap(variantSlides: number, versionSlides: number): number {
    return Math.max(
        0,
        Math.min(
            MAX_SLIDES_PER_VARIANT,
            MAX_SLIDES_PER_VARIANT - variantSlides,
            MAX_SLIDES_PER_VERSION - versionSlides,
        ),
    );
}
