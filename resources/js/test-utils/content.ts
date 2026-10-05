import { type Mock, vi } from 'vitest';

import type {
    AvailableMisconception,
    CheckQuestionType,
    ContentApi,
    ContentListRow,
    ContentVersionDetail,
    EditorBlock,
    EditorCheckQuestion,
    EditorSlide,
    LessonPreview,
    MediaAsset,
    PreviewCheckQuestion,
} from '@/api/content';
import type { Paginated } from '@/api/contentTypes';

import {
    AUTHOR_ID,
    CONCEPT_MULTIPLY_ID,
    CURRENT_VERSION_ID,
    CURRICULUM_ID,
    EXERCISE_NODE_ID,
    CONCEPT_TABLES_ID,
    LEVEL,
    MATHS,
    MISCONCEPTION_ONE_ID,
    MISCONCEPTION_THREE_ID,
    MISCONCEPTION_TWO_ID,
    TOPIC_NODE_ID,
} from './curriculum';
import { fixtureId, makeDelivery } from './library';

export const CONTENT_ID = fixtureId('CNTNT');
export const CONTENT_VERSION_ID = fixtureId('CNTVR');
export const NEXT_VERSION_ID = fixtureId('CNTVR', 2);
export const IMAGE_ID = fixtureId('MDA');
export const AUDIO_ID = fixtureId('AVD');
export const REVIEWER_ID = fixtureId('RVW');
export const LOTTIE_ID = fixtureId('ANM');

export function makeMediaAsset(overrides: Partial<MediaAsset> = {}): MediaAsset {
    const id = overrides.id ?? IMAGE_ID;

    return {
        id,
        kind: 'image',
        mime_type: 'image/webp',
        size_bytes: 2048,
        width: 64,
        height: 48,
        duration_ms: null,
        label: 'পরীক্ষার ছবি',
        uploaded_by: { id: AUTHOR_ID, display_name: 'নাসরিন হক' },
        created_at: '2026-09-26T09:00:00+06:00',
        url: `/api/v1/admin/media/${id}/file`,
        ...overrides,
    };
}

export function makeAudioAsset(overrides: Partial<MediaAsset> = {}): MediaAsset {
    return makeMediaAsset({
        id: AUDIO_ID,
        kind: 'audio',
        mime_type: 'audio/mpeg',
        size_bytes: 8340,
        width: null,
        height: null,
        label: 'পরীক্ষার অডিও',
        url: `/api/v1/admin/media/${AUDIO_ID}/file`,
        ...overrides,
    });
}

/** A validated Lottie animation of 2.5 s (Phase 4 §5.9). */
export function makeLottieAsset(overrides: Partial<MediaAsset> = {}): MediaAsset {
    const id = overrides.id ?? LOTTIE_ID;

    return makeMediaAsset({
        id,
        kind: 'lottie',
        mime_type: 'application/json',
        size_bytes: 18350,
        width: 200,
        height: 200,
        duration_ms: 2500,
        label: 'পরীক্ষার অ্যানিমেশন',
        url: `/api/v1/admin/media/${id}/file`,
        ...overrides,
    });
}

/** An editor check question of each type, complete in Bangla, tagged with the lesson's concept. */
export function makeCheckQuestion(
    type: CheckQuestionType = 'choice',
    n = 1,
    overrides: Partial<EditorCheckQuestion> = {},
): EditorCheckQuestion {
    const option = (m: number, correct: boolean, text: string) => ({
        id: fixtureId(`CQP${n}`, m),
        lineage_id: fixtureId(`CQPG${n}`, m),
        position: m,
        is_correct: correct,
        translations: { bn: { text, feedback: correct ? null : `${text} ঠিক নয়, আবার গুনে দেখো` }, en: null },
        learning_misconception_id: null,
    });
    const item = (m: number, text: string, match: string | null) => ({
        id: fixtureId(`CQT${n}`, m),
        lineage_id: fixtureId(`CQTG${n}`, m),
        position: m,
        translations: {
            bn: { text, match_text: match, feedback: match === null || m !== 1 ? null : 'দুই সারি তিনটি করে' },
            en: null,
        },
    });

    return {
        id: fixtureId('CQ', n),
        lineage_id: fixtureId('CQG', n),
        position: n,
        type,
        learning_concept_id: CONCEPT_MULTIPLY_ID,
        number_answer: type === 'number' ? 12 : null,
        translations: {
            bn: {
                prompt: type === 'blank' ? '৩ × ৪ = ___' : `পরীক্ষার প্রশ্ন ${n}`,
                explanation: '৩টি সারিতে ৪টি করে মোট ১২টি।',
                hint: type === 'number' || type === 'match' || type === 'order' ? 'সারিগুলো গুনে দেখো' : null,
            },
            en: null,
        },
        options:
            type === 'choice' || type === 'blank'
                ? [option(1, true, '১২'), option(2, false, '৭'), option(3, false, '১৫')]
                : [],
        items:
            type === 'match'
                ? [item(1, '২ × ৩', '৬'), item(2, '২ × ৪', '৮'), item(3, '২ × ৫', '১০')]
                : type === 'order'
                  ? [item(1, 'এক', null), item(2, 'দুই', null), item(3, 'তিন', null)]
                  : [],
        wrong_numbers: [],
        ...overrides,
    };
}

/** The misconceptions a draft may link (Phase 5): the fixture catalogue, in position order. */
export function makeAvailableMisconception(
    n = 1,
    overrides: Partial<AvailableMisconception> = {},
): AvailableMisconception {
    const rows = [
        { id: MISCONCEPTION_ONE_ID, bn: 'গুণকে যোগ ভাবা', concept: CONCEPT_MULTIPLY_ID, key: 'test_multiplication' },
        {
            id: MISCONCEPTION_TWO_ID,
            bn: 'সারি আর কলাম গুলিয়ে ফেলা',
            concept: CONCEPT_MULTIPLY_ID,
            key: 'test_multiplication',
        },
        {
            id: MISCONCEPTION_THREE_ID,
            bn: 'নামতা বাদ দিয়ে গোনা',
            concept: CONCEPT_TABLES_ID,
            key: 'test_times_tables',
        },
    ];
    const row = rows[n - 1] ?? rows[0]!;

    return {
        learning_misconception_id: row.id,
        key: `test_mistake_${n}`,
        title: { bn: row.bn, en: null },
        learner_title: { bn: 'গুণ আর যোগ আলাদা করে চেনা', en: null },
        learning_concept_id: row.concept,
        concept_key: row.key,
        ...overrides,
    };
}

/** A pre-made slide of a version (an image by default), Bangla only. */
export function makeEditorSlide(n = 1, overrides: Partial<EditorSlide> = {}): EditorSlide {
    return {
        id: fixtureId('SDE', n),
        lineage_id: fixtureId('SDEG', n),
        position: n,
        type: 'image',
        hold_seconds: 8,
        loop: false,
        still_frame: null,
        translations: {
            bn: {
                visual_media_id: IMAGE_ID,
                alt: `তিনটি সারিতে চারটি করে আম ${n}`,
                caption: null,
                transcript: null,
                audio_media_id: null,
            },
            en: null,
        },
        ...overrides,
    };
}

/** The reviewer's view of a check question in the preview (§9.2), in the lesson's language. */
export function makePreviewQuestion(
    type: CheckQuestionType = 'choice',
    n = 1,
    overrides: Partial<PreviewCheckQuestion> = {},
): PreviewCheckQuestion {
    const editor = makeCheckQuestion(type, n);

    return {
        id: editor.id,
        position: n,
        type,
        concept: { learning_concept_id: CONCEPT_MULTIPLY_ID, key: 'test_multiplication', name: 'গুণ' },
        prompt: editor.translations.bn!.prompt ?? '',
        explanation: editor.translations.bn!.explanation ?? '',
        hint: editor.translations.bn!.hint,
        number_answer: editor.number_answer,
        options: editor.options.map((option) => ({
            id: option.id,
            text: option.translations.bn!.text ?? '',
            feedback: option.translations.bn!.feedback,
            is_correct: option.is_correct,
            misconception: null,
        })),
        items: editor.items.map((entry) => ({
            id: entry.id,
            text: entry.translations.bn!.text ?? '',
            match_text: entry.translations.bn!.match_text,
            feedback: entry.translations.bn!.feedback,
        })),
        sentence: type === 'blank' ? { before: '৩ × ৪ = ', after: '' } : null,
        wrong_numbers: [],
        ...overrides,
    };
}

/** A lesson preview (§5.5): the delivery with its check questions. */
export function makePreview(overrides: Partial<LessonPreview> = {}): LessonPreview {
    return { ...makeDelivery(), check_questions: [], practice_target: null, ...overrides };
}

/** A heading, a paragraph with a bold part and an image: blocks 1–3 of the main explanation. */
export function primaryBlocks(): EditorBlock[] {
    return [
        {
            id: fixtureId('BK', 1),
            lineage_id: fixtureId('BG', 1),
            type: 'heading',
            settings: {},
            image_media_id: null,
            translations: { bn: { text: 'পরীক্ষামূলক গুণ' }, en: null },
        },
        {
            id: fixtureId('BK', 2),
            lineage_id: fixtureId('BG', 2),
            type: 'paragraph',
            settings: {},
            image_media_id: null,
            translations: {
                bn: {
                    spans: [
                        { text: 'গুণ মানে ', strong: false },
                        { text: 'বারবার যোগ', strong: true },
                    ],
                },
                en: null,
            },
        },
        {
            id: fixtureId('BK', 3),
            lineage_id: fixtureId('BG', 3),
            type: 'image',
            settings: { decorative: false },
            image_media_id: IMAGE_ID,
            translations: { bn: { alt: 'তিনটি আপেলের দুটি সারি', caption: null }, en: null },
        },
    ];
}

export function makeContentVersion(overrides: Partial<ContentVersionDetail> = {}): ContentVersionDetail {
    return {
        id: CONTENT_VERSION_ID,
        content_id: CONTENT_ID,
        version_number: 1,
        status: 'draft',
        version: 3,
        kind: 'lesson',
        anchor: 'topic',
        curriculum: { id: CURRICULUM_ID, level: LEVEL, subject: MATHS },
        curriculum_version: {
            id: CURRENT_VERSION_ID,
            version_number: 1,
            textbook_edition: 'পরীক্ষা-১',
            is_current: true,
        },
        topic: {
            id: TOPIC_NODE_ID,
            lineage_id: fixtureId('TG'),
            chapter_id: fixtureId('CHAP'),
            chapter_number: 4,
            title: { bn: 'পরীক্ষামূলক বিষয় ১', en: null },
            page_start: 26,
            page_end: 29,
        },
        exercise: { id: EXERCISE_NODE_ID, lineage_id: fixtureId('XG'), page_number: 28, label: '3' },
        concepts: [
            { learning_concept_id: CONCEPT_MULTIPLY_ID, key: 'test_multiplication', name: { bn: 'গুণ', en: null } },
        ],
        page_start: 27,
        page_end: 28,
        estimated_minutes: 10,
        title: { bn: 'পরীক্ষামূলক গুণের পাঠ', en: null },
        summary: { bn: null, en: null },
        variants: { primary: primaryBlocks(), simpler_words: [], drawing: [], real_life: [], small_steps: [] },
        check_questions: [],
        slides: { primary: [], simpler_words: [], drawing: [], real_life: [], small_steps: [] },
        media: [makeMediaAsset()],
        practice_target: null,
        available_misconceptions: [],
        author: { id: AUTHOR_ID, display_name: 'নাসরিন হক' },
        is_own: true,
        source_version_id: null,
        submitted_at: null,
        document_sha256: null,
        published_at: null,
        published_by: null,
        withdrawn_at: null,
        problems: [{ code: 'alt_missing', variant: 'primary', block_id: fixtureId('BK', 3), locale: 'en' }],
        problem_count: 1,
        allowed_actions: {
            save: true,
            submit: true,
            request_changes: false,
            publish: false,
            withdraw: false,
            discard: true,
            new_version: false,
        },
        versions: [{ id: CONTENT_VERSION_ID, version_number: 1, status: 'draft', published_at: null }],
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

/** The same version submitted, as its author sees it: read-only, with the four-eyes notice. */
export function makeOwnInReviewVersion(overrides: Partial<ContentVersionDetail> = {}): ContentVersionDetail {
    return makeContentVersion({
        status: 'in_review',
        submitted_at: '2026-09-26T10:00:00+06:00',
        document_sha256: 'c'.repeat(64),
        problems: [],
        problem_count: 0,
        allowed_actions: {
            save: false,
            submit: false,
            request_changes: false,
            publish: false,
            withdraw: false,
            discard: false,
            new_version: false,
        },
        ...overrides,
    });
}

export function makeContentRow(overrides: Partial<ContentListRow> = {}): ContentListRow {
    return {
        id: CONTENT_ID,
        kind: 'lesson',
        anchor: 'topic',
        curriculum: { id: CURRICULUM_ID, level: LEVEL, subject: MATHS },
        title: { bn: 'পরীক্ষামূলক গুণের পাঠ', en: 'Test multiplication lesson' },
        topic: {
            lineage_id: fixtureId('TG'),
            chapter_number: 4,
            title: { bn: 'পরীক্ষামূলক বিষয় ১', en: 'Test topic 1' },
            page_start: 26,
            page_end: 29,
        },
        exercise: { page_number: 28, label: '3' },
        concepts: [
            { learning_concept_id: CONCEPT_MULTIPLY_ID, key: 'test_multiplication', name: { bn: 'গুণ', en: null } },
        ],
        published: {
            version_id: CONTENT_VERSION_ID,
            version_number: 1,
            published_at: '2026-09-26T11:00:00+06:00',
            variants: ['primary', 'drawing'],
            outdated: true,
        },
        open: {
            version_id: NEXT_VERSION_ID,
            version_number: 2,
            status: 'in_review',
            author: { id: AUTHOR_ID, display_name: 'নাসরিন হক' },
            is_own: false,
            submitted_at: '2026-09-26T12:00:00+06:00',
            variants: ['primary'],
        },
        latest_version_id: NEXT_VERSION_ID,
        updated_at: '2026-09-26T12:00:00+06:00',
        ...overrides,
    };
}

export function paginated<T>(data: T[], meta: Partial<Paginated<T>['meta']> = {}): Paginated<T> {
    return {
        data,
        meta: {
            current_page: 1,
            last_page: 1,
            per_page: 20,
            total: data.length,
            from: data.length ? 1 : null,
            to: data.length || null,
            ...meta,
        },
    };
}

export type FakeContentApi = { [Method in keyof ContentApi]: Mock };

/** A content API whose calls are spies; unmocked calls reject. */
export function fakeContentApi(overrides: Partial<Record<keyof ContentApi, Mock>> = {}): FakeContentApi & ContentApi {
    const reject = () => vi.fn().mockRejectedValue(new Error('not mocked'));

    return {
        contents: reject(),
        createContent: reject(),
        createVersion: reject(),
        version: reject(),
        saveDocument: reject(),
        submit: reject(),
        requestChanges: reject(),
        publish: reject(),
        withdraw: reject(),
        discard: reject(),
        events: reject(),
        preview: reject(),
        media: reject(),
        uploadMedia: reject(),
        ...overrides,
    } as unknown as FakeContentApi & ContentApi;
}
