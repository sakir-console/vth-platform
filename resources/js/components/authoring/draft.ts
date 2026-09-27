/**
 * The editable copy of a lesson document. Every block keeps its text as the
 * author typed it, in one body per language (English only once the author
 * adds it), and is converted into the typed `BlockInput` of the API only when
 * the document is sent. Blocks, list items and spans are sent in the order
 * shown and never dropped, so the index in a server error path
 * (`variants.primary.3.translations.bn.spans.0.text`) is the index on screen.
 */
import type { BlockInput, ContentDocumentInput, ContentVersionDetail, EditorBlock } from '@/api/content';
import type { BlockType, CalloutTone, Locale, LocalizedText, Variant } from '@/api/contentTypes';
import { type DraftText, parseNumber, uid } from '@/components/curriculum/draft';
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

    for (const variant of ['primary', 'simpler_words', 'drawing', 'real_life', 'small_steps'] as const) {
        variants[variant] ??= [];
    }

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
    };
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
    return {
        version,
        title: localized(draft.title),
        summary: localized(draft.summary),
        curriculum_topic_id: draft.curriculum_topic_id === '' ? null : draft.curriculum_topic_id,
        curriculum_exercise_id: draft.curriculum_exercise_id === '' ? null : draft.curriculum_exercise_id,
        learning_concept_ids: [...draft.learning_concept_ids],
        page_start: parseNumber(draft.page_start),
        page_end: parseNumber(draft.page_end),
        estimated_minutes: parseNumber(draft.estimated_minutes),
        variants: {
            primary: draft.variants.primary.map(blockInput),
            simpler_words: draft.variants.simpler_words.map(blockInput),
            drawing: draft.variants.drawing.map(blockInput),
            real_life: draft.variants.real_life.map(blockInput),
            small_steps: draft.variants.small_steps.map(blockInput),
        },
    };
}

/** What the saved document looks like, for unsaved-change detection. */
export function fingerprint(draft: LessonDraft): string {
    return JSON.stringify(documentInput(draft, 0));
}

/** Page and minute fields that are not whole numbers, by their API path, refused before sending. */
export function numberErrors(draft: LessonDraft, message: string): Record<string, string> {
    const errors: Record<string, string> = {};

    for (const field of ['page_start', 'page_end', 'estimated_minutes'] as const) {
        const value = toLatinDigits(draft[field].trim());

        if (value !== '' && !/^\d{1,4}$/.test(value)) {
            errors[field] = message;
        }
    }

    return errors;
}
