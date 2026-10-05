/**
 * The curriculum studio (spec §7, F3): offerings, curricula, versioned
 * textbook outlines, concepts and prerequisites, the review workflow and the
 * coverage view. Every response comes from server-side authorisation; the
 * workflow is driven by `allowed_actions`, never by the client's own rules.
 */
import type { AcademicLevel, Subject } from './academics';
import type { ApiClient, DataResponse, QueryValue } from './client';
import type {
    ConceptRole,
    ContentKind,
    CurriculumRef,
    History,
    LocalizedText,
    Paginated,
    Problem,
    SectionTerm,
    StaffRef,
    TopicConceptRelation,
    Variant,
    VersionEvent,
} from './contentTypes';
import { withCsrfRetry } from './csrf';

export type CurriculumVersionStatus = 'draft' | 'in_review' | 'published' | 'superseded' | 'discarded';
export interface CurriculumVersionSummary {
    id: string;
    version_number: number;
    status: CurriculumVersionStatus;
    textbook_edition: string;
    textbook_title: LocalizedText;
    section_term: SectionTerm;
    author: StaffRef;
    is_own: boolean;
    submitted_at: string | null;
    published_at: string | null;
    version: number;
}
export interface CurriculumOffering {
    level: AcademicLevel;
    subject: Subject;
    curriculum: {
        id: string;
        current_version: CurriculumVersionSummary | null;
        open_version: CurriculumVersionSummary | null;
    } | null;
    allowed_actions: { create_curriculum: boolean };
}
export interface CurriculumDetail extends CurriculumRef {
    current_version: CurriculumVersionSummary | null;
    open_version: CurriculumVersionSummary | null;
    versions: CurriculumVersionSummary[]; // newest first, ≤ 50
    allowed_actions: { create_version: boolean };
}
export interface ExerciseNode {
    id: string;
    lineage_id: string;
    page_number: number;
    label: string;
    position: number;
}
export interface TopicConceptLink {
    key: string;
    relation: TopicConceptRelation;
}
export interface TopicNode {
    id: string;
    lineage_id: string;
    position: number;
    page_start: number | null;
    page_end: number | null;
    title: LocalizedText;
    exercises: ExerciseNode[];
    concepts: TopicConceptLink[];
}
export interface ChapterNode {
    id: string;
    lineage_id: string;
    number: number;
    page_start: number | null;
    page_end: number | null;
    title: LocalizedText;
    topics: TopicNode[];
}
export interface VersionConcept {
    learning_concept_id: string;
    key: string;
    role: ConceptRole;
    level_number: number | null;
    position: number;
    name: LocalizedText;
    description: LocalizedText;
}
/** A catalogued misconception of a version (Phase 5, D-201): staff title, child-facing name and two tips per language. */
export interface VersionMisconception {
    learning_misconception_id: string;
    key: string;
    concept: string; // concept key
    position: number;
    title: LocalizedText;
    learner_title: LocalizedText;
    teacher_tip: LocalizedText;
    guardian_tip: LocalizedText;
}
export interface MisconceptionInput {
    key: string;
    concept: string;
    title: LocalizedText;
    learner_title: LocalizedText;
    teacher_tip: LocalizedText;
    guardian_tip: LocalizedText;
}
export interface PrerequisiteEdge {
    concept: string;
    requires: string;
} // concept keys
export interface CurriculumVersionDetail extends CurriculumVersionSummary {
    curriculum: CurriculumRef;
    page_count: number | null;
    source_version_id: string | null;
    published_by: StaffRef | null;
    document_sha256: string | null;
    chapters: ChapterNode[];
    concepts: VersionConcept[];
    prerequisites: PrerequisiteEdge[];
    misconceptions: VersionMisconception[]; // position order
    problems: Problem[];
    problem_count: number; // drafts only; [] and 0 otherwise
    placement_impact: { lessons_losing_placement: number } | null; // draft/in_review with a current version; else null
    allowed_actions: { save: boolean; submit: boolean; request_changes: boolean; publish: boolean; discard: boolean };
    history: History;
}
export interface CurriculumDocumentInput {
    version: number;
    textbook_edition: string;
    section_term: SectionTerm;
    page_count: number | null;
    textbook_title: LocalizedText;
    chapters: {
        id: string | null;
        number: number;
        page_start: number | null;
        page_end: number | null;
        title: LocalizedText;
        topics: {
            id: string | null;
            page_start: number | null;
            page_end: number | null;
            title: LocalizedText;
            exercises: { id: string | null; page_number: number; label: string }[];
            concepts: TopicConceptLink[];
        }[];
    }[];
    concepts: {
        key: string;
        role: ConceptRole;
        level_number: number | null;
        name: LocalizedText;
        description: LocalizedText;
    }[];
    prerequisites: PrerequisiteEdge[];
    misconceptions?: MisconceptionInput[]; // absent = unchanged; the Studio always sends it
}
export interface NewCurriculumVersionInput {
    textbook_edition: string;
    textbook_title: LocalizedText;
    section_term: SectionTerm | null;
}
export interface LearningConceptRow {
    id: string;
    key: string;
    created_at: string;
}
export interface CoverageLesson {
    content_id: string;
    kind: ContentKind;
    title: LocalizedText;
    published: { version_id: string; variants: Variant[]; outdated: boolean } | null;
    open: { version_id: string; status: 'draft' | 'in_review'; variants: Variant[] } | null;
}
/** C1: a curriculum's misconception catalogue with usage under its current published version. */
export interface MisconceptionCatalogue {
    curriculum: CurriculumRef;
    curriculum_version: {
        id: string;
        version_number: number;
        status: CurriculumVersionStatus;
        textbook_edition: string;
    } | null;
    misconceptions: {
        learning_misconception_id: string;
        key: string;
        position: number;
        concept: { learning_concept_id: string; key: string; name: LocalizedText };
        title: LocalizedText;
        learner_title: LocalizedText;
        usage: { lesson_questions: number; bank_questions: number; practice_sets: number };
        warnings: ('no_practice_set' | 'few_links')[];
    }[];
}
export interface CurriculumCoverage {
    curriculum: CurriculumRef;
    curriculum_version: { id: string; version_number: number; textbook_edition: string } | null;
    topics: {
        chapter_number: number;
        chapter_title: LocalizedText;
        topic_id: string;
        lineage_id: string;
        title: LocalizedText;
        page_start: number | null;
        page_end: number | null;
        lessons: CoverageLesson[];
    }[];
    concepts: {
        learning_concept_id: string;
        key: string;
        role: ConceptRole;
        name: LocalizedText;
        lessons: CoverageLesson[];
    }[];
}

/** Studio endpoints (routes 4–16). Transitions are pinned to the version's `version`. */
export function createCurriculumApi(client: ApiClient) {
    const send = <T>(run: () => Promise<T>) => withCsrfRetry(client, run);
    const data = async <T>(request: Promise<DataResponse<T>>): Promise<T> => (await request).data;
    const post = (path: string, body: Record<string, unknown>) =>
        data(send(() => client.post<DataResponse<CurriculumVersionDetail>>(path, { body })));
    const versionPath = (id: string) => `admin/curriculum-versions/${id}`;

    return {
        offerings: (signal?: AbortSignal) =>
            data(client.get<DataResponse<CurriculumOffering[]>>('admin/curricula', { signal })),
        createCurriculum: (levelId: string, subjectId: string) =>
            data(
                send(() =>
                    client.post<DataResponse<CurriculumDetail>>('admin/curricula', {
                        body: { academic_level_id: levelId, subject_id: subjectId },
                    }),
                ),
            ),
        curriculum: (id: string, signal?: AbortSignal) =>
            data(client.get<DataResponse<CurriculumDetail>>(`admin/curricula/${id}`, { signal })),
        createVersion: (curriculumId: string, input: NewCurriculumVersionInput) =>
            data(
                send(() =>
                    client.post<DataResponse<CurriculumVersionDetail>>(`admin/curricula/${curriculumId}/versions`, {
                        body: input,
                    }),
                ),
            ),
        version: (id: string, signal?: AbortSignal) =>
            data(client.get<DataResponse<CurriculumVersionDetail>>(versionPath(id), { signal })),
        saveDocument: (id: string, input: CurriculumDocumentInput) =>
            data(
                send(() =>
                    client.put<DataResponse<CurriculumVersionDetail>>(`${versionPath(id)}/document`, { body: input }),
                ),
            ),
        submit: (id: string, version: number) => post(`${versionPath(id)}/submit`, { version }),
        requestChanges: (id: string, version: number, message: string) =>
            post(`${versionPath(id)}/request-changes`, { version, message }),
        publish: (id: string, version: number) => post(`${versionPath(id)}/publish`, { version }),
        discard: (id: string, version: number, reason: string | null) =>
            post(`${versionPath(id)}/discard`, reason === null ? { version } : { version, reason }),
        events: (id: string, query: Record<string, QueryValue> = {}, signal?: AbortSignal) =>
            client.get<Paginated<VersionEvent>>(`${versionPath(id)}/events`, { query, signal }),
        learningConcepts: (query: { subject_id: string; q?: string; page?: number; per_page?: number }) =>
            client.get<Paginated<LearningConceptRow>>('admin/learning-concepts', { query }),
        coverage: (curriculumId: string, signal?: AbortSignal) =>
            data(client.get<DataResponse<CurriculumCoverage>>(`admin/curricula/${curriculumId}/coverage`, { signal })),
        /** C1: the shown version is the given one, else the current published one, else the open draft. */
        misconceptionCatalogue: (curriculumId: string, curriculumVersionId?: string | null, signal?: AbortSignal) =>
            data(
                client.get<DataResponse<MisconceptionCatalogue>>('admin/misconceptions', {
                    query: { curriculum_id: curriculumId, curriculum_version_id: curriculumVersionId ?? undefined },
                    signal,
                }),
            ),
    };
}

export type CurriculumApi = ReturnType<typeof createCurriculumApi>;
