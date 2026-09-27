import { type Mock, vi } from 'vitest';

import type {
    DeliveredBlock,
    DeliveredMedia,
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
            { variant: 'primary', blocks: everyBlock() },
            {
                variant: 'drawing',
                blocks: [
                    {
                        id: fixtureId('BK', 20),
                        lineage_id: fixtureId('BG', 20),
                        type: 'image',
                        decorative: false,
                        alt: 'আঁকা ছবি',
                        caption: null,
                        media: makeMedia({ id: fixtureId('MDA', 3) }),
                    },
                ],
            },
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
