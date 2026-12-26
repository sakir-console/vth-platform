/**
 * Lesson authoring, review and media (spec §7, F4). Lessons are versioned
 * documents pinned to a published curriculum version; the workflow is driven
 * by `allowed_actions`, and every write is authorised again by the API.
 */
import type { Scene } from '@/components/slides/scene/types';

import type { ApiClient, DataResponse, QueryValue } from './client';
import type {
    BlockType,
    CalloutTone,
    ContentAnchor,
    ContentKind,
    CurriculumRef,
    History,
    Locale,
    LocalizedText,
    MediaKind,
    Paginated,
    ParagraphSpan,
    Problem,
    StaffRef,
    Variant,
    VersionEvent,
} from './contentTypes';
import { withCsrfRetry } from './csrf';
import type { LessonDelivery } from './library';

export type ContentVersionStatus = 'draft' | 'in_review' | 'published' | 'superseded' | 'withdrawn' | 'discarded';
export interface BlockBodies {
    heading: { text: string | null };
    paragraph: { spans: ParagraphSpan[] };
    steps: { items: string[] };
    example: { problem: string | null; steps: string[]; answer: string | null };
    image: { alt: string | null; caption: string | null };
    audio: { transcript: string | null; audio_media_id: string }; // stored as {transcript} + the T21 column (§5.6)
    callout: { text: string | null };
}
export interface BlockSettings {
    heading: Record<string, never>;
    paragraph: Record<string, never>;
    steps: Record<string, never>;
    example: Record<string, never>;
    image: { decorative: boolean };
    audio: Record<string, never>;
    callout: { tone: CalloutTone };
}
export interface EditorBlockOf<T extends BlockType> {
    id: string;
    lineage_id: string;
    type: T;
    settings: BlockSettings[T];
    image_media_id: T extends 'image' ? string : null;
    translations: { bn: BlockBodies[T] | null; en: BlockBodies[T] | null };
}
export type EditorBlock = { [T in BlockType]: EditorBlockOf<T> }[BlockType];
export type BlockInputOf<T extends BlockType> = Omit<EditorBlockOf<T>, 'id' | 'lineage_id'> & { id: string | null };
export type BlockInput = { [T in BlockType]: BlockInputOf<T> }[BlockType];
export interface MediaAsset {
    id: string;
    kind: MediaKind;
    mime_type: 'image/webp' | 'audio/mpeg' | 'application/json';
    size_bytes: number;
    width: number | null;
    height: number | null;
    duration_ms: number | null; // the animation's length (Phase 4 M21); null except for lottie
    label: string;
    uploaded_by: StaffRef;
    created_at: string;
    url: string; // "/api/v1/admin/media/{id}/file"
}
export interface ContentListRow {
    id: string;
    kind: ContentKind;
    anchor: ContentAnchor;
    curriculum: CurriculumRef;
    title: LocalizedText;
    topic: {
        lineage_id: string;
        chapter_number: number;
        title: LocalizedText;
        page_start: number | null;
        page_end: number | null;
    } | null;
    exercise: { page_number: number; label: string } | null;
    concepts: { learning_concept_id: string; key: string; name: LocalizedText }[];
    published: {
        version_id: string;
        version_number: number;
        published_at: string;
        variants: Variant[];
        outdated: boolean;
    } | null;
    open: {
        version_id: string;
        version_number: number;
        status: 'draft' | 'in_review';
        author: StaffRef;
        is_own: boolean;
        submitted_at: string | null;
        variants: Variant[];
    } | null;
    latest_version_id: string;
    updated_at: string;
}
/**
 * A misconception a draft may link (Phase 5, D-202), in position order. A draft: the catalogue of the curriculum's
 * current published version (the one the next save pins and validates against); any other status: the pinned
 * version's catalogue. The draft editor shows an existing link whose misconception is not in this list as
 * "সংরক্ষণ করলে বাদ যাবে" (it will be dropped) and sends null for it on save.
 */
export interface AvailableMisconception {
    learning_misconception_id: string;
    key: string;
    title: LocalizedText;
    learner_title: LocalizedText;
    learning_concept_id: string;
    concept_key: string;
}
/** A misconception as the preview names it (staff title in the preview language). */
export interface PreviewMisconception {
    learning_misconception_id: string;
    key: string;
    title: string;
}
export interface ContentVersionDetail {
    id: string;
    content_id: string;
    version_number: number;
    status: ContentVersionStatus;
    version: number;
    kind: ContentKind;
    anchor: ContentAnchor;
    curriculum: CurriculumRef;
    curriculum_version: { id: string; version_number: number; textbook_edition: string; is_current: boolean };
    topic: {
        id: string;
        lineage_id: string;
        chapter_id: string;
        chapter_number: number;
        title: LocalizedText;
        page_start: number | null;
        page_end: number | null;
    } | null;
    exercise: { id: string; lineage_id: string; page_number: number; label: string } | null;
    concepts: { learning_concept_id: string; key: string; name: LocalizedText }[];
    page_start: number | null;
    page_end: number | null;
    estimated_minutes: number | null;
    title: LocalizedText;
    summary: LocalizedText;
    variants: Record<Variant, EditorBlock[]>; // all five keys, [] when empty
    check_questions: EditorCheckQuestion[]; // Phase 4 §5.5: both languages, with the answers
    slides: Record<Variant, EditorSlide[]>; // all five keys, [] when empty (pre-made decks)
    media: MediaAsset[]; // every asset referenced by the blocks and slides
    practice_target: { learning_misconception_id: string } | null; // practice sets only
    available_misconceptions: AvailableMisconception[];
    author: StaffRef;
    is_own: boolean;
    source_version_id: string | null;
    submitted_at: string | null;
    document_sha256: string | null;
    published_at: string | null;
    published_by: StaffRef | null;
    withdrawn_at: string | null;
    problems: Problem[];
    problem_count: number;
    allowed_actions: {
        save: boolean;
        submit: boolean;
        request_changes: boolean;
        publish: boolean;
        withdraw: boolean;
        discard: boolean;
        new_version: boolean;
    };
    versions: { id: string; version_number: number; status: ContentVersionStatus; published_at: string | null }[]; // ≤ 50
    history: History;
}
export interface NewContentInput {
    curriculum_id: string;
    kind: ContentKind;
    anchor: ContentAnchor;
    curriculum_topic_id: string | null;
    curriculum_exercise_id: string | null;
    learning_concept_ids: string[];
    title: LocalizedText;
}
export interface ContentDocumentInput {
    version: number;
    title: LocalizedText;
    summary: LocalizedText;
    curriculum_topic_id: string | null;
    curriculum_exercise_id: string | null;
    learning_concept_ids: string[];
    page_start: number | null;
    page_end: number | null;
    estimated_minutes: number | null;
    variants: Record<Variant, BlockInput[]>;
    /** Absent: the version's questions are kept; present: the whole list (the Studio always sends it). */
    check_questions?: CheckQuestionInput[];
    /** Absent: the version's slides are kept; present: all five variant lists (the Studio always sends it). */
    slides?: Record<Variant, SlideInput[]>;
    /** Practice sets only (Phase 5). Absent: unchanged; null: none. */
    practice_target?: { learning_misconception_id: string } | null;
}

// Phase 4 §9.2: check questions (mini-games) and pre-made slides.
export type CheckQuestionType = 'choice' | 'number' | 'match' | 'order' | 'blank';
export interface CheckQuestionTexts {
    prompt: string | null;
    explanation: string | null;
    hint: string | null;
}
export interface CheckOptionTexts {
    text: string | null;
    feedback: string | null;
}
export interface CheckItemTexts {
    text: string | null;
    match_text: string | null;
    feedback: string | null;
}
export interface EditorCheckOption {
    id: string;
    lineage_id: string;
    position: number;
    is_correct: boolean;
    translations: { bn: CheckOptionTexts | null; en: CheckOptionTexts | null };
    learning_misconception_id: string | null; // wrong options of choice and blank questions only
}
export interface EditorCheckItem {
    id: string;
    lineage_id: string;
    position: number; // order: the correct position; match: the left order
    translations: { bn: CheckItemTexts | null; en: CheckItemTexts | null };
}
export interface EditorCheckQuestion {
    id: string;
    lineage_id: string;
    position: number;
    type: CheckQuestionType;
    learning_concept_id: string | null;
    number_answer: number | null;
    translations: { bn: CheckQuestionTexts | null; en: CheckQuestionTexts | null };
    options: EditorCheckOption[]; // choice, blank
    items: EditorCheckItem[]; // match, order
    wrong_numbers: { value: number; learning_misconception_id: string }[]; // number questions only
}
export interface CheckOptionInput {
    id: string | null;
    is_correct: boolean;
    translations: { bn: CheckOptionTexts | null; en: CheckOptionTexts | null };
    learning_misconception_id?: string | null;
}
export interface CheckItemInput {
    id: string | null;
    translations: { bn: CheckItemTexts | null; en: CheckItemTexts | null };
}
export interface CheckQuestionInput {
    id: string | null;
    type: CheckQuestionType;
    learning_concept_id: string | null;
    number_answer: number | string | null;
    translations: { bn: CheckQuestionTexts | null; en: CheckQuestionTexts | null };
    options: CheckOptionInput[];
    items: CheckItemInput[]; // in the correct order (order) or left order (match)
    wrong_numbers?: { value: number | string; learning_misconception_id: string }[]; // number questions only, ≤ 3
}
/** A `scene` row is a whole interactive PowerPoint deck (owner decision O-16); it stands alone in its variant. */
export type SlideType = 'image' | 'lottie' | 'scene';
export interface SlideTexts {
    visual_media_id: string;
    alt: string | null;
    caption: string | null;
    transcript: string | null;
    audio_media_id: string | null;
    /**
     * A scene row's interactive slides in this language (O-16). The Studio sends it on scene rows only, and the API
     * returns the key on scene rows only (null until a file was chosen); picture and animation rows have no such
     * key, which is why it is optional.
     */
    scene?: Scene | null;
}
export interface EditorSlide {
    id: string;
    lineage_id: string;
    position: number;
    type: SlideType;
    hold_seconds: number | null;
    loop: boolean;
    still_frame: 'first' | 'last' | null;
    translations: { bn: SlideTexts | null; en: SlideTexts | null };
}
export interface SlideInput {
    id: string | null;
    type: SlideType;
    hold_seconds: number | null;
    loop: boolean;
    still_frame: 'first' | 'last' | null;
    translations: { bn: SlideTexts | null; en: SlideTexts | null };
}
export interface PreviewCheckQuestion {
    id: string;
    position: number;
    type: CheckQuestionType;
    concept: { learning_concept_id: string; key: string; name: string } | null;
    prompt: string;
    explanation: string;
    hint: string | null;
    number_answer: number | null;
    options: {
        id: string;
        text: string;
        feedback: string | null;
        is_correct: boolean;
        misconception: PreviewMisconception | null;
    }[];
    items: { id: string; text: string; match_text: string | null; feedback: string | null }[]; // correct order / pairs
    sentence: { before: string; after: string } | null; // blank
    wrong_numbers: { value: number; misconception: PreviewMisconception }[];
}
export type LessonPreview = LessonDelivery & {
    check_questions: PreviewCheckQuestion[];
    practice_target: { learning_misconception_id: string; key: string; title: string; learner_title: string } | null;
};

/** Filters of GET /admin/contents (§6.3 route 17). `sort: 'submitted'` is only valid with `status: 'in_review'`. */
export interface ContentListQuery {
    curriculum_id?: string;
    status?: 'any' | 'published' | 'open' | 'draft' | 'in_review' | 'withdrawn';
    kind?: ContentKind;
    anchor?: ContentAnchor;
    q?: string;
    sort?: 'updated' | 'submitted';
    page?: number;
    per_page?: number;
}

/** Filters of GET /admin/media (§6.3 route 29): stored assets only. */
export interface MediaQuery {
    kind?: MediaKind;
    q?: string;
    page?: number;
    per_page?: number;
}

/** Studio endpoints for lessons and media (routes 17–30). Transitions are pinned to the version's `version`. */
export function createContentApi(client: ApiClient) {
    const send = <T>(run: () => Promise<T>) => withCsrfRetry(client, run);
    const data = async <T>(request: Promise<DataResponse<T>>): Promise<T> => (await request).data;
    const post = (path: string, body: Record<string, unknown>) =>
        data(send(() => client.post<DataResponse<ContentVersionDetail>>(path, { body })));
    const versionPath = (id: string) => `admin/content-versions/${id}`;
    const query = (filters: object): Record<string, QueryValue> => ({ ...(filters as Record<string, QueryValue>) });

    return {
        contents: (filters: ContentListQuery = {}, signal?: AbortSignal) =>
            client.get<Paginated<ContentListRow>>('admin/contents', { query: query(filters), signal }),
        createContent: (input: NewContentInput) =>
            data(send(() => client.post<DataResponse<ContentVersionDetail>>('admin/contents', { body: input }))),
        createVersion: (
            contentId: string,
            input: { curriculum_topic_id: string | null } = { curriculum_topic_id: null },
        ) =>
            data(
                send(() =>
                    client.post<DataResponse<ContentVersionDetail>>(`admin/contents/${contentId}/versions`, {
                        body: input,
                    }),
                ),
            ),
        version: (id: string, signal?: AbortSignal) =>
            data(client.get<DataResponse<ContentVersionDetail>>(versionPath(id), { signal })),
        saveDocument: (id: string, input: ContentDocumentInput) =>
            data(
                send(() =>
                    client.put<DataResponse<ContentVersionDetail>>(`${versionPath(id)}/document`, { body: input }),
                ),
            ),
        submit: (id: string, version: number) => post(`${versionPath(id)}/submit`, { version }),
        requestChanges: (id: string, version: number, message: string) =>
            post(`${versionPath(id)}/request-changes`, { version, message }),
        publish: (id: string, version: number) => post(`${versionPath(id)}/publish`, { version }),
        withdraw: (id: string, version: number, reason: string) =>
            post(`${versionPath(id)}/withdraw`, { version, reason }),
        discard: (id: string, version: number, reason: string | null) =>
            post(`${versionPath(id)}/discard`, reason === null ? { version } : { version, reason }),
        events: (id: string, filters: Record<string, QueryValue> = {}, signal?: AbortSignal) =>
            client.get<Paginated<VersionEvent>>(`${versionPath(id)}/events`, { query: filters, signal }),
        preview: (id: string, locale?: Locale, signal?: AbortSignal) =>
            data(client.get<DataResponse<LessonPreview>>(`${versionPath(id)}/preview`, { query: { locale }, signal })),
        media: (filters: MediaQuery = {}, signal?: AbortSignal) =>
            client.get<Paginated<MediaAsset>>('admin/media', { query: query(filters), signal }),
        /** Stores a picture, recording or animation; the signal ends the request when the author stops the work. */
        uploadMedia(file: File, label: string, signal?: AbortSignal) {
            const form = new FormData();
            form.append('file', file);
            form.append('label', label);

            return data(send(() => client.post<DataResponse<MediaAsset>>('admin/media', { body: form, signal })));
        },
    };
}

export type ContentApi = ReturnType<typeof createContentApi>;
