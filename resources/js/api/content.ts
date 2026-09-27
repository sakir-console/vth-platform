/**
 * Lesson authoring, review and media (spec §7, F4). Lessons are versioned
 * documents pinned to a published curriculum version; the workflow is driven
 * by `allowed_actions`, and every write is authorised again by the API.
 */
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
    mime_type: 'image/webp' | 'audio/mpeg';
    size_bytes: number;
    width: number | null;
    height: number | null;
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
    media: MediaAsset[]; // every asset referenced by the blocks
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
}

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
            data(client.get<DataResponse<LessonDelivery>>(`${versionPath(id)}/preview`, { query: { locale }, signal })),
        media: (filters: MediaQuery = {}, signal?: AbortSignal) =>
            client.get<Paginated<MediaAsset>>('admin/media', { query: query(filters), signal }),
        uploadMedia(file: File, label: string) {
            const form = new FormData();
            form.append('file', file);
            form.append('label', label);

            return data(send(() => client.post<DataResponse<MediaAsset>>('admin/media', { body: form })));
        },
    };
}

export type ContentApi = ReturnType<typeof createContentApi>;
