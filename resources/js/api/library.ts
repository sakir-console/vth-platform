/**
 * The institute library (spec §7, F2): published curricula and lessons for an
 * Institute Admin's class subjects and an instructor's own active classes.
 * Every response comes from server-side authorisation and scoping; the
 * institute, class subject and assignment are always in the path.
 */
import type { DeliveredScene } from '@/components/slides/scene/types';

import type { AcademicLevel, Subject } from './academics';
import type { ApiClient, DataResponse } from './client';
import type {
    CalloutTone,
    ConceptRole,
    ContentAnchor,
    ContentKind,
    Locale,
    MediaKind,
    ParagraphSpan,
    SectionTerm,
    TopicConceptRelation,
    Variant,
} from './contentTypes';

export interface DeliveredMedia {
    id: string;
    kind: MediaKind;
    mime_type: 'image/webp' | 'audio/mpeg' | 'application/json';
    size_bytes: number;
    width: number | null;
    height: number | null;
    duration_ms: number | null; // the animation's length (Phase 4 M21); null except for lottie
    url: string; // relative; one of the three forms in §6.2 "Media URLs" (learner runs: L10)
}
interface BlockBase {
    id: string;
    lineage_id: string;
}
export type DeliveredBlock =
    | (BlockBase & { type: 'heading'; text: string })
    | (BlockBase & { type: 'paragraph'; spans: ParagraphSpan[] })
    | (BlockBase & { type: 'steps'; items: string[] })
    | (BlockBase & { type: 'example'; problem: string; steps: string[]; answer: string | null })
    | (BlockBase & { type: 'image'; decorative: boolean; alt: string; caption: string | null; media: DeliveredMedia })
    | (BlockBase & { type: 'audio'; transcript: string; media: DeliveredMedia })
    | (BlockBase & { type: 'callout'; tone: CalloutTone; text: string });
interface SlideBase {
    index: number; // 1-based
    key: string; // the first block's lineage (blocks) or the slide's lineage (image, lottie)
    /** The minimum time in autoplay; 0 = until the narration ends. A non-looping lottie slide holds at least its
     *  visual's `duration_ms` (computed by the server, Phase 4 §5.8), so the client rule is only "hold elapsed and
     *  narration ended". */
    hold_ms: number;
}
/** One slide of a delivered deck (Phase 4 §9.3): generated from blocks, or a pre-made picture or animation. */
export type DeliveredSlide =
    | (SlideBase & { kind: 'blocks'; block_lineage_ids: string[]; narration_lineage_id: string | null })
    | (SlideBase & {
          kind: 'image';
          visual: DeliveredMedia;
          alt: string;
          caption: string | null;
          transcript: string | null;
          narration: DeliveredMedia | null;
      })
    | (SlideBase & {
          kind: 'lottie';
          visual: DeliveredMedia;
          alt: string;
          caption: string | null;
          transcript: string | null;
          narration: DeliveredMedia | null;
          loop: boolean;
          still_frame: 'first' | 'last';
      })
    /** An interactive scene deck (O-16): the start slide's alt text, and the scene with its pictures resolved. */
    | (SlideBase & { kind: 'scene'; alt: string; scene: DeliveredScene });
export interface DeliveredDeck {
    source: 'blocks' | 'slides';
    slides: DeliveredSlide[];
}
/** One delivered explanation variant: its blocks (`[]` when `deck.source === 'slides'`) and its deck (D-198). */
export interface DeliveredVariantEntry {
    variant: Variant;
    blocks: DeliveredBlock[];
    deck: DeliveredDeck;
}
export interface LessonDelivery {
    content_id: string;
    version_id: string;
    version_number: number;
    document_sha256: string | null;
    kind: ContentKind;
    anchor: ContentAnchor;
    locale: Locale;
    available_locales: Locale[];
    title: string;
    summary: string | null;
    estimated_minutes: number | null;
    published_at: string | null;
    textbook: {
        curriculum_version_id: string;
        textbook_title: string;
        textbook_edition: string;
        section_term: SectionTerm;
        chapter: { number: number; title: string } | null;
        topic: {
            id: string;
            lineage_id: string;
            title: string;
            page_start: number | null;
            page_end: number | null;
        } | null;
        exercise: { id: string; page_number: number; label: string } | null;
        page_start: number | null;
        page_end: number | null;
    } | null; // null for concept-anchored lessons
    concepts: { learning_concept_id: string; key: string; name: string }[];
    variants: DeliveredVariantEntry[]; // fixed VARIANTS order, non-empty only
}
export interface LibraryLessonSummary {
    content_id: string;
    kind: ContentKind;
    title: string;
    page_start: number | null;
    page_end: number | null;
    exercise: { id: string; page_number: number; label: string } | null;
    variants: Variant[];
    estimated_minutes: number | null;
}
export interface LibraryTopic {
    id: string;
    lineage_id: string;
    position: number;
    title: string;
    page_start: number | null;
    page_end: number | null;
    exercises: { id: string; lineage_id: string; page_number: number; label: string }[];
    concepts: { learning_concept_id: string; key: string; name: string; relation: TopicConceptRelation }[];
    lessons: LibraryLessonSummary[];
}
export interface LibraryChapter {
    id: string;
    lineage_id: string;
    number: number;
    title: string;
    page_start: number | null;
    page_end: number | null;
    topics: LibraryTopic[];
}
export interface LibraryConceptGroup {
    learning_concept_id: string;
    key: string;
    name: string;
    role: ConceptRole;
    level_number: number | null;
    lessons: LibraryLessonSummary[];
}
export interface LibraryClassSubjectRef {
    id: string;
    session: { id: string; name: string; status: 'draft' | 'active' };
    level: AcademicLevel;
    subject: Subject;
}
export interface LibrarySubject {
    class_subject: LibraryClassSubjectRef;
    assignment: { id: string; section: { id: string; name: string } } | null; // instructor endpoint only
    textbook_page: number | null;
    curriculum: {
        curriculum_id: string;
        version_id: string;
        version_number: number;
        textbook_title: string;
        textbook_edition: string;
        section_term: SectionTerm;
        published_at: string;
        locale: Locale;
        chapters: LibraryChapter[];
        concept_lessons: LibraryConceptGroup[];
    } | null;
}
export interface LibraryClassSubjectRow {
    class_subject: LibraryClassSubjectRef;
    curriculum: {
        curriculum_id: string;
        version_id: string;
        textbook_title: string;
        textbook_edition: string;
        published_at: string;
        lesson_count: number;
    } | null; // lesson_count: placed contents only (Delivery notes)
}

/** Read-only library endpoints (routes 32–34 and 36–37). Media URLs arrive inside the delivered lessons. */
export function createLibraryApi(client: ApiClient) {
    const data = async <T>(request: Promise<DataResponse<T>>): Promise<T> => (await request).data;
    const base = (institute: string) => `institutes/${institute}`;
    const page = (textbookPage?: number | null) => ({ textbook_page: textbookPage ?? undefined });

    return {
        librarySubjects: (institute: string, signal?: AbortSignal) =>
            data(client.get<DataResponse<LibraryClassSubjectRow[]>>(`${base(institute)}/content-library`, { signal })),
        librarySubject: (institute: string, classSubject: string, textbookPage?: number | null, signal?: AbortSignal) =>
            data(
                client.get<DataResponse<LibrarySubject>>(
                    `${base(institute)}/content-library/class-subjects/${classSubject}`,
                    { query: page(textbookPage), signal },
                ),
            ),
        libraryLesson: (institute: string, classSubject: string, content: string, signal?: AbortSignal) =>
            data(
                client.get<DataResponse<LessonDelivery>>(
                    `${base(institute)}/content-library/class-subjects/${classSubject}/lessons/${content}`,
                    { signal },
                ),
            ),
        myClassCurriculum: (
            institute: string,
            assignment: string,
            textbookPage?: number | null,
            signal?: AbortSignal,
        ) =>
            data(
                client.get<DataResponse<LibrarySubject>>(`${base(institute)}/my-classes/${assignment}/curriculum`, {
                    query: page(textbookPage),
                    signal,
                }),
            ),
        myClassLesson: (institute: string, assignment: string, content: string, signal?: AbortSignal) =>
            data(
                client.get<DataResponse<LessonDelivery>>(
                    `${base(institute)}/my-classes/${assignment}/lessons/${content}`,
                    { signal },
                ),
            ),
    };
}

export type LibraryApi = ReturnType<typeof createLibraryApi>;
