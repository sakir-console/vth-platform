import { type Mock, vi } from 'vitest';

import type {
    DeliveredBlock,
    DeliveredDeck,
    DeliveredMedia,
    DeliveredSlide,
    DeliveredVariantEntry,
    LessonDelivery,
    LibraryApi,
    LibraryClassSubjectRow,
    LibraryLessonSummary,
    LibrarySubject,
} from '@/api/library';

/**
 * A fixture ULID: `01JK`, a readable tag and a number, padded to 26 Crockford
 * characters (no I, L, O or U), so it passes the routes' ULID patterns.
 */
export function fixtureId(tag: string, n = 1): string {
    const id = `01JK${tag}${String(n).padStart(26 - 4 - tag.length, '0')}`;

    if (!/^[0-9A-HJKMNP-TV-Z]{26}$/.test(id)) {
        throw new Error(`Invalid fixture ULID ${id}`);
    }

    return id;
}

export const LIBRARY_CLASS_SUBJECT_ID = fixtureId('CSVBJ');
export const LIBRARY_ASSIGNMENT_ID = fixtureId('ASGN');
export const LIBRARY_SESSION_ID = fixtureId('SESS');
export const LESSON_CONTENT_ID = fixtureId('CNTNT');
export const LESSON_VERSION_ID = fixtureId('CNTVR');
export const LIBRARY_CURRICULUM_ID = fixtureId('CVRR');
export const LIBRARY_VERSION_ID = fixtureId('CVRRV');
export const CHAPTER_ID = fixtureId('CHAP');
export const TOPIC_ID = fixtureId('TPC');
export const TOPIC_TWO_ID = fixtureId('TPC', 2);
export const EXERCISE_ID = fixtureId('EXR');
export const CONCEPT_ID = fixtureId('CNCPT');

const LEVEL = {
    id: fixtureId('GRADE'),
    key: 'nctb_class_3',
    level_number: 3,
    name: 'তৃতীয় শ্রেণি',
    name_en: 'Class 3',
};
const MATHS = { id: fixtureId('MATH'), key: 'mathematics', name: 'গণিত', name_en: 'Mathematics' };

export function makeMedia(overrides: Partial<DeliveredMedia> = {}): DeliveredMedia {
    return {
        id: fixtureId('MDA'),
        kind: 'image',
        mime_type: 'image/webp',
        size_bytes: 2048,
        width: 64,
        height: 48,
        duration_ms: null,
        url: `/api/v1/institutes/x/content-library/class-subjects/y/lessons/z/media/${fixtureId('MDA')}`,
        ...overrides,
    };
}

/** One block of every type, in the order an author would write them. */
export function everyBlock(): DeliveredBlock[] {
    const base = (n: number) => ({ id: fixtureId('BK', n), lineage_id: fixtureId('BG', n) });

    return [
        { ...base(1), type: 'heading', text: 'পরীক্ষামূলক গুণ' },
        {
            ...base(2),
            type: 'paragraph',
            spans: [
                { text: 'গুণ মানে ', strong: false },
                { text: 'বারবার যোগ', strong: true },
                { text: '।\nনতুন লাইন', strong: false },
            ],
        },
        { ...base(3), type: 'steps', items: ['প্রথম ধাপ', 'দ্বিতীয় ধাপ'] },
        { ...base(4), type: 'example', problem: '৩ × ২ = ?', steps: ['৩ + ৩'], answer: '৬' },
        {
            ...base(5),
            type: 'image',
            decorative: false,
            alt: 'তিনটি আপেলের দুটি সারি',
            caption: 'ছবির ক্যাপশন',
            media: makeMedia(),
        },
        {
            ...base(6),
            type: 'image',
            decorative: true,
            alt: '',
            caption: null,
            media: makeMedia({ id: fixtureId('MDA', 2) }),
        },
        {
            ...base(7),
            type: 'audio',
            transcript: 'অডিওর লিখিত রূপ',
            media: makeMedia({
                id: fixtureId('AVD'),
                kind: 'audio',
                mime_type: 'audio/mpeg',
                width: null,
                height: null,
                url: '/api/v1/admin/media/audio/file',
            }),
        },
        { ...base(8), type: 'callout', tone: 'tip', text: 'মনে রাখার কৌশল' },
    ];
}

/** Visible text of a block for the generation rule's hold time (alt text and transcripts excluded). */
function visibleChars(block: DeliveredBlock): number {
    const count = (text: string | null) => [...(text ?? '')].length;

    switch (block.type) {
        case 'heading':
        case 'callout':
            return count(block.text);
        case 'paragraph':
            return block.spans.reduce((sum, span) => sum + count(span.text), 0);
        case 'steps':
            return block.items.reduce((sum, item) => sum + count(item), 0);
        case 'example':
            return count(block.problem) + block.steps.reduce((sum, step) => sum + count(step), 0) + count(block.answer);
        case 'image':
            return count(block.caption);
        default:
            return 0;
    }
}

interface SlideDraft {
    blocks: DeliveredBlock[];
    narration: DeliveredBlock | null;
}

/**
 * The deck the server generates from a variant's blocks (D-186), for fixtures: a heading starts a slide, an audio
 * block becomes the slide's narration (a second one starts a new slide), and any other block joins the slide
 * unless it already holds 3 content blocks or the block is a second picture.
 */
export function blocksDeck(blocks: DeliveredBlock[]): DeliveredDeck {
    const drafts: SlideDraft[] = [];
    const fresh = (): SlideDraft => {
        const draft: SlideDraft = { blocks: [], narration: null };
        drafts.push(draft);

        return draft;
    };
    const content = (draft: SlideDraft) => draft.blocks.filter((block) => block.type !== 'heading').length;

    for (const block of blocks) {
        const slide = drafts.at(-1) ?? fresh();

        if (block.type === 'heading') {
            (slide.blocks.length === 0 && slide.narration === null ? slide : fresh()).blocks.push(block);
        } else if (block.type === 'audio') {
            (slide.narration === null ? slide : fresh()).narration = block;
        } else if (
            content(slide) >= 3 ||
            (block.type === 'image' && slide.blocks.some((candidate) => candidate.type === 'image'))
        ) {
            fresh().blocks.push(block);
        } else {
            slide.blocks.push(block);
        }
    }

    return {
        source: 'blocks',
        slides: drafts.map((draft, index): DeliveredSlide => {
            const chars = draft.blocks.reduce((sum, block) => sum + visibleChars(block), 0);
            const images = draft.blocks.filter((block) => block.type === 'image').length;
            const first = draft.blocks[0] ?? draft.narration;

            return {
                kind: 'blocks',
                index: index + 1,
                key: first?.lineage_id ?? '',
                hold_ms: Math.min(60, Math.max(6, 5 + Math.ceil(chars / 6) + 4 * images)) * 1000,
                block_lineage_ids: draft.blocks.map((block) => block.lineage_id),
                narration_lineage_id: draft.narration?.lineage_id ?? null,
            };
        }),
    };
}

/** A delivered variant made of blocks, with its generated deck. */
export function blocksVariant(
    variant: DeliveredVariantEntry['variant'],
    blocks: DeliveredBlock[],
): DeliveredVariantEntry {
    return { variant, blocks, deck: blocksDeck(blocks) };
}

export function makeLottieMedia(overrides: Partial<DeliveredMedia> = {}): DeliveredMedia {
    return makeMedia({
        id: fixtureId('ANM'),
        kind: 'lottie',
        mime_type: 'application/json',
        size_bytes: 18350,
        width: 512,
        height: 512,
        duration_ms: 2000,
        url: `/api/v1/admin/media/${fixtureId('ANM')}/file`,
        ...overrides,
    });
}

export function makeNarrationMedia(n = 1, overrides: Partial<DeliveredMedia> = {}): DeliveredMedia {
    return makeMedia({
        id: fixtureId('NRR', n),
        kind: 'audio',
        mime_type: 'audio/mpeg',
        size_bytes: 40321,
        width: null,
        height: null,
        url: `/api/v1/admin/media/${fixtureId('NRR', n)}/file`,
        ...overrides,
    });
}

type ImageSlide = Extract<DeliveredSlide, { kind: 'image' }>;
type LottieSlide = Extract<DeliveredSlide, { kind: 'lottie' }>;

/** A pre-made picture slide (§9.3), without narration unless one is given. */
export function makeImageSlide(index = 1, overrides: Partial<ImageSlide> = {}): ImageSlide {
    return {
        kind: 'image',
        index,
        key: fixtureId('SDG', index),
        hold_ms: 6000,
        alt: `তিনটি সারিতে চারটি করে আম ${index}`,
        caption: '৩ × ৪',
        transcript: null,
        visual: makeMedia({
            id: fixtureId('SMD', index),
            width: 1280,
            height: 720,
            url: `/api/v1/admin/media/${fixtureId('SMD', index)}/file`,
        }),
        narration: null,
        ...overrides,
    };
}

/** A pre-made animation slide (§9.3): a 2 s animation held for 4 s, played once, still on its last frame. */
export function makeLottieSlide(index = 1, overrides: Partial<LottieSlide> = {}): LottieSlide {
    return {
        kind: 'lottie',
        index,
        key: fixtureId('SDG', index),
        hold_ms: 4000,
        alt: 'আমগুলো এক এক করে গোনা হচ্ছে',
        caption: null,
        transcript: null,
        visual: makeLottieMedia({
            id: fixtureId('ANM', index),
            url: `/api/v1/admin/media/${fixtureId('ANM', index)}/file`,
        }),
        narration: null,
        loop: false,
        still_frame: 'last',
        ...overrides,
    };
}

/** A variant with a pre-made deck (`blocks: []`). */
export function slidesVariant(
    variant: DeliveredVariantEntry['variant'],
    slides: DeliveredSlide[],
): DeliveredVariantEntry {
    return { variant, blocks: [], deck: { source: 'slides', slides } };
}

export function makeDelivery(overrides: Partial<LessonDelivery> = {}): LessonDelivery {
    return {
        content_id: LESSON_CONTENT_ID,
        version_id: LESSON_VERSION_ID,
        version_number: 1,
        document_sha256: 'a'.repeat(64),
        kind: 'lesson',
        anchor: 'topic',
        locale: 'bn',
        available_locales: ['bn'],
        title: 'পরীক্ষামূলক গুণের পাঠ',
        summary: 'গুণের একটি ছোট পরিচয়',
        estimated_minutes: 10,
        published_at: '2026-09-26T09:00:00+06:00',
        textbook: {
            curriculum_version_id: LIBRARY_VERSION_ID,
            textbook_title: 'পরীক্ষামূলক গণিত',
            textbook_edition: 'পরীক্ষা-১',
            section_term: 'chapter',
            chapter: { number: 4, title: 'পরীক্ষামূলক অধ্যায় ৪' },
            topic: {
                id: TOPIC_ID,
                lineage_id: fixtureId('TG'),
                title: 'পরীক্ষামূলক বিষয় ১',
                page_start: 26,
                page_end: 29,
            },
            exercise: { id: EXERCISE_ID, page_number: 28, label: '3' },
            page_start: 27,
            page_end: 28,
        },
        concepts: [{ learning_concept_id: CONCEPT_ID, key: 'test_multiplication', name: 'গুণ' }],
        variants: [
            blocksVariant('primary', everyBlock()),
            blocksVariant('drawing', [
                {
                    id: fixtureId('BK', 20),
                    lineage_id: fixtureId('BG', 20),
                    type: 'image',
                    decorative: false,
                    alt: 'আঁকা ছবি',
                    caption: null,
                    media: makeMedia({ id: fixtureId('MDA', 3) }),
                },
            ]),
        ],
        ...overrides,
    };
}

export function makeLessonSummary(overrides: Partial<LibraryLessonSummary> = {}): LibraryLessonSummary {
    return {
        content_id: LESSON_CONTENT_ID,
        kind: 'lesson',
        title: 'পরীক্ষামূলক গুণের পাঠ',
        page_start: 27,
        page_end: 28,
        exercise: { id: EXERCISE_ID, page_number: 28, label: '3' },
        variants: ['primary', 'drawing'],
        estimated_minutes: 10,
        ...overrides,
    };
}

export function makeLibrarySubject(overrides: Partial<LibrarySubject> = {}): LibrarySubject {
    return {
        class_subject: {
            id: LIBRARY_CLASS_SUBJECT_ID,
            session: { id: LIBRARY_SESSION_ID, name: '২০২৭', status: 'active' },
            level: LEVEL,
            subject: MATHS,
        },
        assignment: null,
        textbook_page: null,
        curriculum: {
            curriculum_id: LIBRARY_CURRICULUM_ID,
            version_id: LIBRARY_VERSION_ID,
            version_number: 1,
            textbook_title: 'পরীক্ষামূলক গণিত',
            textbook_edition: 'পরীক্ষা-১',
            section_term: 'chapter',
            published_at: '2026-09-26T09:00:00+06:00',
            locale: 'bn',
            chapters: [
                {
                    id: CHAPTER_ID,
                    lineage_id: fixtureId('CG'),
                    number: 4,
                    title: 'পরীক্ষামূলক অধ্যায় ৪',
                    page_start: 20,
                    page_end: 35,
                    topics: [
                        {
                            id: TOPIC_ID,
                            lineage_id: fixtureId('TG'),
                            position: 1,
                            title: 'পরীক্ষামূলক বিষয় ১',
                            page_start: 26,
                            page_end: 29,
                            exercises: [{ id: EXERCISE_ID, lineage_id: fixtureId('XG'), page_number: 28, label: '3' }],
                            concepts: [
                                {
                                    learning_concept_id: CONCEPT_ID,
                                    key: 'test_multiplication',
                                    name: 'গুণ',
                                    relation: 'introduces',
                                },
                            ],
                            lessons: [makeLessonSummary()],
                        },
                        {
                            id: TOPIC_TWO_ID,
                            lineage_id: fixtureId('TG', 2),
                            position: 2,
                            title: 'পরীক্ষামূলক বিষয় ২',
                            page_start: 30,
                            page_end: 35,
                            exercises: [],
                            concepts: [],
                            lessons: [],
                        },
                    ],
                },
            ],
            concept_lessons: [
                {
                    learning_concept_id: fixtureId('CNCPT', 2),
                    key: 'test_times_tables',
                    name: 'নামতা',
                    role: 'foundation',
                    level_number: 2,
                    lessons: [
                        makeLessonSummary({
                            content_id: fixtureId('CNTNT', 2),
                            kind: 'refresher',
                            title: 'নামতার ঝালাই',
                            exercise: null,
                            page_start: null,
                            page_end: null,
                            variants: ['primary'],
                        }),
                    ],
                },
            ],
        },
        ...overrides,
    };
}

export function makeLibraryRow(overrides: Partial<LibraryClassSubjectRow> = {}): LibraryClassSubjectRow {
    const subject = makeLibrarySubject();

    return {
        class_subject: subject.class_subject,
        curriculum: {
            curriculum_id: LIBRARY_CURRICULUM_ID,
            version_id: LIBRARY_VERSION_ID,
            textbook_title: 'পরীক্ষামূলক গণিত',
            textbook_edition: 'পরীক্ষা-১',
            published_at: '2026-09-26T09:00:00+06:00',
            lesson_count: 2,
        },
        ...overrides,
    };
}

export type FakeLibraryApi = { [Method in keyof LibraryApi]: Mock };

/** A library API whose calls are spies; unmocked calls reject. */
export function fakeLibraryApi(overrides: Partial<Record<keyof LibraryApi, Mock>> = {}): FakeLibraryApi & LibraryApi {
    const reject = () => vi.fn().mockRejectedValue(new Error('not mocked'));

    return {
        librarySubjects: reject(),
        librarySubject: reject(),
        libraryLesson: reject(),
        myClassCurriculum: reject(),
        myClassLesson: reject(),
        ...overrides,
    } as unknown as FakeLibraryApi & LibraryApi;
}
