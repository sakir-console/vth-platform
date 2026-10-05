import { type Mock, vi } from 'vitest';

import type {
    CurriculumApi,
    CurriculumCoverage,
    CurriculumDetail,
    CurriculumOffering,
    CurriculumVersionDetail,
    CurriculumVersionSummary,
    MisconceptionCatalogue,
    VersionMisconception,
} from '@/api/curriculum';

import { fixtureId } from './library';

export const CURRICULUM_ID = fixtureId('CVRR');
export const CURRICULUM_VERSION_ID = fixtureId('CVRRV');
export const CURRENT_VERSION_ID = fixtureId('CVRRV', 2);
export const CHAPTER_NODE_ID = fixtureId('CHAP');
export const TOPIC_NODE_ID = fixtureId('TPC');
export const TOPIC_NODE_TWO_ID = fixtureId('TPC', 2);
export const EXERCISE_NODE_ID = fixtureId('EXR');
export const CONCEPT_MULTIPLY_ID = fixtureId('CNCPT', 1);
export const CONCEPT_TABLES_ID = fixtureId('CNCPT', 2);
export const AUTHOR_ID = fixtureId('AVTHR');
/** Catalogued misconceptions (Phase 5): the first two under multiplication, the third under times tables. */
export const MISCONCEPTION_ONE_ID = fixtureId('MSCN', 1);
export const MISCONCEPTION_TWO_ID = fixtureId('MSCN', 2);
export const MISCONCEPTION_THREE_ID = fixtureId('MSCN', 3);

export const AUTHOR_KEYS = [
    'platform.curriculum.view',
    'platform.curriculum.author',
    'platform.content.view',
    'platform.content.author',
];
export const REVIEWER_KEYS = [
    'platform.curriculum.view',
    'platform.curriculum.review',
    'platform.content.view',
    'platform.content.review',
];

export const LEVEL = {
    id: fixtureId('GRADE'),
    key: 'nctb_class_3',
    level_number: 3,
    name: 'তৃতীয় শ্রেণি',
    name_en: 'Class 3',
};
export const MATHS = { id: fixtureId('MATH'), key: 'mathematics', name: 'গণিত', name_en: 'Mathematics' };

export function makeVersionSummary(overrides: Partial<CurriculumVersionSummary> = {}): CurriculumVersionSummary {
    return {
        id: CURRICULUM_VERSION_ID,
        version_number: 2,
        status: 'draft',
        textbook_edition: 'পরীক্ষা-১',
        textbook_title: { bn: 'পরীক্ষামূলক গণিত', en: null },
        section_term: 'chapter',
        author: { id: AUTHOR_ID, display_name: 'নাসরিন হক' },
        is_own: true,
        submitted_at: null,
        published_at: null,
        version: 3,
        ...overrides,
    };
}

/** The n-th catalogued misconception of a version (Bangla texts, no English). */
export function makeVersionMisconception(n = 1, overrides: Partial<VersionMisconception> = {}): VersionMisconception {
    const ids = [MISCONCEPTION_ONE_ID, MISCONCEPTION_TWO_ID, MISCONCEPTION_THREE_ID];
    const titles = ['গুণকে যোগ ভাবা', 'সারি আর কলাম গুলিয়ে ফেলা', 'নামতা বাদ দিয়ে গোনা'];

    return {
        learning_misconception_id: ids[n - 1] ?? fixtureId('MSCN', n),
        key: `test_mistake_${n}`,
        concept: n === 3 ? 'test_times_tables' : 'test_multiplication',
        position: n,
        title: { bn: titles[n - 1] ?? `পরীক্ষার ভুল ${n}`, en: null },
        learner_title: { bn: 'গুণ আর যোগ আলাদা করে চেনা', en: null },
        teacher_tip: { bn: 'বস্তু সাজিয়ে সারি গুনতে দিন।', en: null },
        guardian_tip: { bn: 'বাসায় চামচ সাজিয়ে গুনে দেখুন।', en: null },
        ...overrides,
    };
}

export function makeVersionDetail(overrides: Partial<CurriculumVersionDetail> = {}): CurriculumVersionDetail {
    return {
        ...makeVersionSummary(),
        curriculum: { id: CURRICULUM_ID, level: LEVEL, subject: MATHS },
        page_count: 120,
        source_version_id: CURRENT_VERSION_ID,
        published_by: null,
        document_sha256: null,
        chapters: [
            {
                id: CHAPTER_NODE_ID,
                lineage_id: fixtureId('CG'),
                number: 4,
                page_start: 20,
                page_end: 35,
                title: { bn: 'পরীক্ষামূলক অধ্যায় ৪', en: null },
                topics: [
                    {
                        id: TOPIC_NODE_ID,
                        lineage_id: fixtureId('TG'),
                        position: 1,
                        page_start: 26,
                        page_end: 29,
                        title: { bn: 'পরীক্ষামূলক বিষয় ১', en: null },
                        exercises: [
                            {
                                id: EXERCISE_NODE_ID,
                                lineage_id: fixtureId('XG'),
                                page_number: 28,
                                label: '3',
                                position: 1,
                            },
                        ],
                        concepts: [{ key: 'test_multiplication', relation: 'introduces' }],
                    },
                    {
                        id: TOPIC_NODE_TWO_ID,
                        lineage_id: fixtureId('TG', 2),
                        position: 2,
                        page_start: 30,
                        page_end: 35,
                        title: { bn: null, en: null },
                        exercises: [],
                        concepts: [],
                    },
                ],
            },
        ],
        concepts: [
            {
                learning_concept_id: CONCEPT_MULTIPLY_ID,
                key: 'test_multiplication',
                role: 'taught',
                level_number: null,
                position: 1,
                name: { bn: 'গুণ', en: null },
                description: { bn: null, en: null },
            },
            {
                learning_concept_id: CONCEPT_TABLES_ID,
                key: 'test_times_tables',
                role: 'foundation',
                level_number: 2,
                position: 2,
                name: { bn: 'নামতা', en: null },
                description: { bn: null, en: null },
            },
        ],
        prerequisites: [{ concept: 'test_multiplication', requires: 'test_times_tables' }],
        misconceptions: [],
        problems: [{ code: 'topic_title_missing', topic_id: TOPIC_NODE_TWO_ID }],
        problem_count: 1,
        placement_impact: { lessons_losing_placement: 2 },
        allowed_actions: { save: true, submit: true, request_changes: false, publish: false, discard: true },
        history: {
            entries: [
                {
                    id: fixtureId('EVNT'),
                    event: 'created',
                    from_status: null,
                    to_status: 'draft',
                    actor: { id: AUTHOR_ID, display_name: 'নাসরিন হক' },
                    message: null,
                    occurred_at: '2026-09-26T09:00:00+06:00',
                },
            ],
            total: 1,
        },
        ...overrides,
    };
}

/** The same version as a reviewer sees it in review: read-only, with the review actions. */
export function makeInReviewVersion(overrides: Partial<CurriculumVersionDetail> = {}): CurriculumVersionDetail {
    return makeVersionDetail({
        status: 'in_review',
        is_own: false,
        submitted_at: '2026-09-26T10:00:00+06:00',
        document_sha256: 'b'.repeat(64),
        problems: [],
        problem_count: 0,
        allowed_actions: { save: false, submit: false, request_changes: true, publish: true, discard: true },
        ...overrides,
    });
}

export function makeCurriculumDetail(overrides: Partial<CurriculumDetail> = {}): CurriculumDetail {
    const current = makeVersionSummary({
        id: CURRENT_VERSION_ID,
        version_number: 1,
        status: 'published',
        is_own: false,
        published_at: '2026-09-20T09:00:00+06:00',
    });

    return {
        id: CURRICULUM_ID,
        level: LEVEL,
        subject: MATHS,
        current_version: current,
        open_version: null,
        versions: [current],
        allowed_actions: { create_version: true },
        ...overrides,
    };
}

export function makeOffering(overrides: Partial<CurriculumOffering> = {}): CurriculumOffering {
    return {
        level: LEVEL,
        subject: MATHS,
        curriculum: null,
        allowed_actions: { create_curriculum: true },
        ...overrides,
    };
}

export function makeCoverage(overrides: Partial<CurriculumCoverage> = {}): CurriculumCoverage {
    return {
        curriculum: { id: CURRICULUM_ID, level: LEVEL, subject: MATHS },
        curriculum_version: { id: CURRENT_VERSION_ID, version_number: 1, textbook_edition: 'পরীক্ষা-১' },
        topics: [
            {
                chapter_number: 4,
                chapter_title: { bn: 'পরীক্ষামূলক অধ্যায় ৪', en: 'Test chapter 4' },
                topic_id: TOPIC_NODE_ID,
                lineage_id: fixtureId('TG'),
                title: { bn: 'পরীক্ষামূলক বিষয় ১', en: 'Test topic 1' },
                page_start: 26,
                page_end: 29,
                lessons: [
                    {
                        content_id: fixtureId('CNTNT'),
                        kind: 'lesson',
                        title: { bn: 'পরীক্ষামূলক গুণের পাঠ', en: null },
                        published: { version_id: fixtureId('CNTVR'), variants: ['primary', 'drawing'], outdated: true },
                        open: { version_id: fixtureId('CNTVR', 2), status: 'draft', variants: ['primary'] },
                    },
                ],
            },
            {
                chapter_number: 4,
                chapter_title: { bn: 'পরীক্ষামূলক অধ্যায় ৪', en: null },
                topic_id: TOPIC_NODE_TWO_ID,
                lineage_id: fixtureId('TG', 2),
                title: { bn: 'পরীক্ষামূলক বিষয় ২', en: null },
                page_start: 30,
                page_end: 35,
                lessons: [],
            },
        ],
        concepts: [
            {
                learning_concept_id: CONCEPT_TABLES_ID,
                key: 'test_times_tables',
                role: 'foundation',
                name: { bn: 'নামতা', en: 'Times tables' },
                lessons: [],
            },
        ],
        ...overrides,
    };
}

/** C1 for the fixture curriculum: two misconceptions under its current published version. */
export function makeMisconceptionCatalogue(overrides: Partial<MisconceptionCatalogue> = {}): MisconceptionCatalogue {
    const concept = (id: string, key: string, bn: string) => ({ learning_concept_id: id, key, name: { bn, en: null } });

    return {
        curriculum: { id: CURRICULUM_ID, level: LEVEL, subject: MATHS },
        curriculum_version: {
            id: CURRENT_VERSION_ID,
            version_number: 1,
            status: 'published',
            textbook_edition: 'পরীক্ষা-১',
        },
        misconceptions: [
            {
                learning_misconception_id: MISCONCEPTION_ONE_ID,
                key: 'test_mistake_1',
                position: 1,
                concept: concept(CONCEPT_MULTIPLY_ID, 'test_multiplication', 'গুণ'),
                title: { bn: 'গুণকে যোগ ভাবা', en: null },
                learner_title: { bn: 'গুণ আর যোগ আলাদা করে চেনা', en: null },
                usage: { lesson_questions: 2, bank_questions: 1, practice_sets: 1 },
                warnings: [],
            },
            {
                learning_misconception_id: MISCONCEPTION_THREE_ID,
                key: 'test_mistake_3',
                position: 2,
                concept: concept(CONCEPT_TABLES_ID, 'test_times_tables', 'নামতা'),
                title: { bn: 'নামতা বাদ দিয়ে গোনা', en: null },
                learner_title: { bn: 'নামতা মনে রেখে গোনা', en: null },
                usage: { lesson_questions: 1, bank_questions: 0, practice_sets: 0 },
                warnings: ['no_practice_set', 'few_links'],
            },
        ],
        ...overrides,
    };
}

export type FakeCurriculumApi = { [Method in keyof CurriculumApi]: Mock };

/** A curriculum API whose calls are spies; unmocked calls reject. */
export function fakeCurriculumApi(
    overrides: Partial<Record<keyof CurriculumApi, Mock>> = {},
): FakeCurriculumApi & CurriculumApi {
    const reject = () => vi.fn().mockRejectedValue(new Error('not mocked'));

    return {
        offerings: reject(),
        createCurriculum: reject(),
        curriculum: reject(),
        createVersion: reject(),
        version: reject(),
        saveDocument: reject(),
        submit: reject(),
        requestChanges: reject(),
        publish: reject(),
        discard: reject(),
        events: reject(),
        learningConcepts: reject(),
        coverage: reject(),
        misconceptionCatalogue: reject(),
        ...overrides,
    } as unknown as FakeCurriculumApi & CurriculumApi;
}
