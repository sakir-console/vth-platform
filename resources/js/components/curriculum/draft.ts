/**
 * The editable copy of a curriculum document. Numbers are kept as the text
 * the author typed (Bengali digits allowed) and converted only when the
 * document is sent. Topic links and prerequisites point at concepts by a
 * local id, so renaming a concept key or removing a concept never leaves a
 * dangling reference. Misconceptions (Phase 5) name their concept the same way.
 */
import type {
    CurriculumDocumentInput,
    CurriculumVersionDetail,
    ExerciseNode,
    TopicNode,
    VersionConcept,
    VersionMisconception,
} from '@/api/curriculum';
import type { ConceptRole, LocalizedText, Problem, SectionTerm, TopicConceptRelation } from '@/api/contentTypes';
import { toLatinDigits } from '@/utils/digits';

export interface DraftText {
    bn: string;
    en: string;
}
export interface DraftExercise {
    uid: string;
    id: string | null;
    page_number: string;
    label: string;
}
export interface DraftTopicConcept {
    uid: string;
    concept: string; // the concept's uid
    relation: TopicConceptRelation;
}
export interface DraftTopic {
    uid: string;
    id: string | null;
    page_start: string;
    page_end: string;
    title: DraftText;
    exercises: DraftExercise[];
    concepts: DraftTopicConcept[];
}
export interface DraftChapter {
    uid: string;
    id: string | null;
    number: string;
    page_start: string;
    page_end: string;
    title: DraftText;
    topics: DraftTopic[];
}
export interface DraftConcept {
    uid: string;
    key: string;
    role: ConceptRole;
    level_number: string;
    name: DraftText;
    description: DraftText;
}
export interface DraftEdge {
    uid: string;
    concept: string; // uid
    requires: string; // uid
}
/** A catalogued misconception (Phase 5, D-201): four texts per language; list order is the position. */
export interface DraftMisconception {
    uid: string;
    key: string;
    concept: string; // the concept's uid
    title: DraftText;
    learner_title: DraftText;
    teacher_tip: DraftText;
    guardian_tip: DraftText;
}
/** The four misconception texts and their length limits after cleaning (§5.1). */
export const MISCONCEPTION_TEXTS = {
    title: 120,
    learner_title: 80,
    teacher_tip: 400,
    guardian_tip: 240,
} as const;
export type MisconceptionText = keyof typeof MISCONCEPTION_TEXTS;
/** At most 150 misconceptions per version and 6 per concept (`vth.misconceptions`). */
export const MISCONCEPTION_LIMITS = { perVersion: 150, perConcept: 6 } as const;

export interface CurriculumDraft {
    textbook_edition: string;
    section_term: SectionTerm;
    page_count: string;
    textbook_title: DraftText;
    chapters: DraftChapter[];
    concepts: DraftConcept[];
    prerequisites: DraftEdge[];
    misconceptions: DraftMisconception[];
}

let counter = 0;

/** A local id for list keys and references; never sent to the API. */
export function uid(): string {
    counter += 1;

    return `d${counter}`;
}

const text = (value: LocalizedText | null | undefined): DraftText => ({ bn: value?.bn ?? '', en: value?.en ?? '' });
const numberText = (value: number | null): string => (value === null ? '' : String(value));

export function emptyTopic(): DraftTopic {
    return { uid: uid(), id: null, page_start: '', page_end: '', title: text(null), exercises: [], concepts: [] };
}

export function emptyChapter(number: number): DraftChapter {
    return {
        uid: uid(),
        id: null,
        number: String(number),
        page_start: '',
        page_end: '',
        title: text(null),
        topics: [],
    };
}

export function emptyExercise(): DraftExercise {
    return { uid: uid(), id: null, page_number: '', label: '' };
}

export function emptyConcept(): DraftConcept {
    return { uid: uid(), key: '', role: 'taught', level_number: '', name: text(null), description: text(null) };
}

export function emptyMisconception(concept = ''): DraftMisconception {
    return {
        uid: uid(),
        key: '',
        concept,
        title: text(null),
        learner_title: text(null),
        teacher_tip: text(null),
        guardian_tip: text(null),
    };
}

export function draftFromVersion(version: CurriculumVersionDetail): CurriculumDraft {
    const concepts = [...version.concepts]
        .sort((a, b) => a.position - b.position)
        .map((concept: VersionConcept) => ({
            uid: uid(),
            key: concept.key,
            role: concept.role,
            level_number: numberText(concept.level_number),
            name: text(concept.name),
            description: text(concept.description),
        }));
    const byKey = new Map(concepts.map((concept) => [concept.key, concept.uid]));
    const exercise = (node: ExerciseNode): DraftExercise => ({
        uid: uid(),
        id: node.id,
        page_number: String(node.page_number),
        label: node.label,
    });
    const topic = (node: TopicNode): DraftTopic => ({
        uid: uid(),
        id: node.id,
        page_start: numberText(node.page_start),
        page_end: numberText(node.page_end),
        title: text(node.title),
        exercises: [...node.exercises].sort((a, b) => a.position - b.position).map(exercise),
        concepts: node.concepts.map((link) => ({
            uid: uid(),
            concept: byKey.get(link.key) ?? '',
            relation: link.relation,
        })),
    });

    return {
        textbook_edition: version.textbook_edition,
        section_term: version.section_term,
        page_count: numberText(version.page_count),
        textbook_title: text(version.textbook_title),
        chapters: [...version.chapters]
            .sort((a, b) => a.number - b.number)
            .map((chapter) => ({
                uid: uid(),
                id: chapter.id,
                number: String(chapter.number),
                page_start: numberText(chapter.page_start),
                page_end: numberText(chapter.page_end),
                title: text(chapter.title),
                topics: [...chapter.topics].sort((a, b) => a.position - b.position).map(topic),
            })),
        concepts,
        prerequisites: version.prerequisites.map((edge) => ({
            uid: uid(),
            concept: byKey.get(edge.concept) ?? '',
            requires: byKey.get(edge.requires) ?? '',
        })),
        misconceptions: [...(version.misconceptions ?? [])]
            .sort((a, b) => a.position - b.position)
            .map((misconception: VersionMisconception) => ({
                uid: uid(),
                key: misconception.key,
                concept: byKey.get(misconception.concept) ?? '',
                title: text(misconception.title),
                learner_title: text(misconception.learner_title),
                teacher_tip: text(misconception.teacher_tip),
                guardian_tip: text(misconception.guardian_tip),
            })),
    };
}

/**
 * A number typed with Latin or Bengali digits; empty text is null. Text
 * that is not a whole number is refused by `numberErrors` before the
 * document is sent, so it never reaches the API as a guess.
 */
export function parseNumber(value: string): number | null {
    const normalised = toLatinDigits(value.trim());

    return /^\d{1,4}$/.test(normalised) ? Number(normalised) : null;
}

function isNumberText(value: string): boolean {
    const normalised = toLatinDigits(value.trim());

    return normalised === '' || /^\d{1,4}$/.test(normalised);
}

const localized = (value: DraftText): LocalizedText => ({
    bn: value.bn.trim() === '' ? null : value.bn.trim(),
    en: value.en.trim() === '' ? null : value.en.trim(),
});

/** The document as PUT /document expects it, in the order shown. */
export function documentInput(draft: CurriculumDraft, version: number): CurriculumDocumentInput {
    const keyOf = new Map(draft.concepts.map((concept) => [concept.uid, concept.key.trim()]));

    return {
        version,
        textbook_edition: draft.textbook_edition.trim(),
        section_term: draft.section_term,
        page_count: parseNumber(draft.page_count),
        textbook_title: localized(draft.textbook_title),
        chapters: draft.chapters.map((chapter) => ({
            id: chapter.id,
            number: parseNumber(chapter.number) ?? 0,
            page_start: parseNumber(chapter.page_start),
            page_end: parseNumber(chapter.page_end),
            title: localized(chapter.title),
            topics: chapter.topics.map((topic) => ({
                id: topic.id,
                page_start: parseNumber(topic.page_start),
                page_end: parseNumber(topic.page_end),
                title: localized(topic.title),
                exercises: topic.exercises.map((exercise) => ({
                    id: exercise.id,
                    page_number: parseNumber(exercise.page_number) ?? 0,
                    label: toLatinDigits(exercise.label.trim()),
                })),
                concepts: topic.concepts.map((link) => ({
                    key: keyOf.get(link.concept) ?? '',
                    relation: link.relation,
                })),
            })),
        })),
        concepts: draft.concepts.map((concept) => ({
            key: concept.key.trim(),
            role: concept.role,
            level_number: concept.role === 'foundation' ? parseNumber(concept.level_number) : null,
            name: localized(concept.name),
            description: localized(concept.description),
        })),
        prerequisites: draft.prerequisites.map((edge) => ({
            concept: keyOf.get(edge.concept) ?? '',
            requires: keyOf.get(edge.requires) ?? '',
        })),
        // The Studio always sends the catalogue (absent would keep the saved one).
        misconceptions: draft.misconceptions.map((misconception) => ({
            key: misconception.key.trim(),
            concept: keyOf.get(misconception.concept) ?? '',
            title: localized(misconception.title),
            learner_title: localized(misconception.learner_title),
            teacher_tip: localized(misconception.teacher_tip),
            guardian_tip: localized(misconception.guardian_tip),
        })),
    };
}

/** What the saved document looks like, for unsaved-change detection. */
export function fingerprint(draft: CurriculumDraft): string {
    return JSON.stringify(documentInput(draft, 0));
}

/**
 * Number fields the author typed that are not whole numbers, by their API
 * path, so they are refused before the document is sent.
 */
export function numberErrors(draft: CurriculumDraft, message: string): Record<string, string> {
    const errors: Record<string, string> = {};
    const check = (path: string, value: string) => {
        if (!isNumberText(value)) {
            errors[path] = message;
        }
    };

    check('page_count', draft.page_count);
    draft.chapters.forEach((chapter, c) => {
        check(`chapters.${c}.number`, chapter.number);
        check(`chapters.${c}.page_start`, chapter.page_start);
        check(`chapters.${c}.page_end`, chapter.page_end);
        chapter.topics.forEach((topic, m) => {
            check(`chapters.${c}.topics.${m}.page_start`, topic.page_start);
            check(`chapters.${c}.topics.${m}.page_end`, topic.page_end);
            topic.exercises.forEach((exercise, k) =>
                check(`chapters.${c}.topics.${m}.exercises.${k}.page_number`, exercise.page_number),
            );
        });
    });
    draft.concepts.forEach((concept, n) => {
        if (concept.role === 'foundation') {
            check(`concepts.${n}.level_number`, concept.level_number);
        }
    });

    return errors;
}

/** Moves an item one place; returns its new index, or null when it cannot move. */
export function move<T>(list: T[], index: number, delta: -1 | 1): number | null {
    const target = index + delta;

    if (index < 0 || index >= list.length || target < 0 || target >= list.length) {
        return null;
    }

    const [item] = list.splice(index, 1);

    if (item === undefined) {
        return null;
    }

    list.splice(target, 0, item);

    return target;
}

/** Removes a concept together with every topic link, prerequisite and misconception that names it. */
export function removeConcept(draft: CurriculumDraft, conceptUid: string): void {
    draft.misconceptions = draft.misconceptions.filter((misconception) => misconception.concept !== conceptUid);
    draft.concepts = draft.concepts.filter((concept) => concept.uid !== conceptUid);
    draft.chapters.forEach((chapter) =>
        chapter.topics.forEach((topic) => {
            topic.concepts = topic.concepts.filter((link) => link.concept !== conceptUid);
        }),
    );
    draft.prerequisites = draft.prerequisites.filter(
        (edge) => edge.concept !== conceptUid && edge.requires !== conceptUid,
    );
}

/** A concept's name in the interface language, else its key. */
export function conceptName(concept: DraftConcept | undefined, locale: string): string {
    if (concept === undefined) {
        return '';
    }

    const name = locale === 'en' ? concept.name.en || concept.name.bn : concept.name.bn || concept.name.en;

    return name.trim() || concept.key;
}

/**
 * The editor fields a submit problem is about, as document paths at the rows'
 * current positions (the same paths server field errors use), so a refused
 * submit can mark those fields invalid. Rows are found by their stored id;
 * concepts, which the draft keys by `key`, through the version's concept
 * list. A problem about the whole version (no chapters, no taught concept)
 * or about a row that no longer exists names no field.
 */
export function problemFieldPaths(
    problem: Problem,
    version: Pick<CurriculumVersionDetail, 'concepts'> & Partial<Pick<CurriculumVersionDetail, 'misconceptions'>>,
    draft: CurriculumDraft,
): string[] {
    const chapterAt = (id: string) => draft.chapters.findIndex((chapter) => chapter.id === id);
    const topicAt = (id: string): string | null => {
        for (const [c, chapter] of draft.chapters.entries()) {
            const m = chapter.topics.findIndex((topic) => topic.id === id);

            if (m >= 0) {
                return `chapters.${c}.topics.${m}`;
            }
        }

        return null;
    };
    const exerciseAt = (id: string): string | null => {
        for (const [c, chapter] of draft.chapters.entries()) {
            for (const [m, topic] of chapter.topics.entries()) {
                const k = topic.exercises.findIndex((exercise) => exercise.id === id);

                if (k >= 0) {
                    return `chapters.${c}.topics.${m}.exercises.${k}`;
                }
            }
        }

        return null;
    };
    const conceptAt = (id: string): string | null => {
        const key = version.concepts.find((concept) => concept.learning_concept_id === id)?.key;
        const n = key === undefined ? -1 : draft.concepts.findIndex((concept) => concept.key === key);

        return n < 0 ? null : `concepts.${n}`;
    };

    const misconceptionAt = (id: string): string | null => {
        const key = (version.misconceptions ?? []).find((entry) => entry.learning_misconception_id === id)?.key;
        const n = key === undefined ? -1 : draft.misconceptions.findIndex((entry) => entry.key === key);

        return n < 0 ? null : `misconceptions.${n}`;
    };

    if (problem.learning_misconception_id !== undefined) {
        const found = misconceptionAt(problem.learning_misconception_id);
        const lang = problem.code === 'english_incomplete' ? 'en' : 'bn';
        const texts = ['title', 'learner_title', 'guardian_tip'] as const;

        if (
            found === null ||
            (problem.code !== 'english_incomplete' && problem.code !== 'misconception_texts_missing')
        ) {
            return [];
        }

        const misconception = draft.misconceptions[Number(found.split('.')[1])]!;

        return texts
            .filter((field) => misconception[field][lang].trim() === '')
            .map((field) => `${found}.${field}.${lang}`);
    }

    let row: string | null = null;

    if (problem.chapter_id !== undefined) {
        const c = chapterAt(problem.chapter_id);
        row = c < 0 ? null : `chapters.${c}`;
    } else if (problem.topic_id !== undefined) {
        row = topicAt(problem.topic_id);
    } else if (problem.exercise_id !== undefined) {
        row = exerciseAt(problem.exercise_id);
    } else if (problem.learning_concept_id !== undefined) {
        row = conceptAt(problem.learning_concept_id);
    }

    const at = (...fields: string[]) => (row === null ? [] : fields.map((field) => `${row}.${field}`));

    switch (problem.code) {
        case 'textbook_title_missing':
            return ['textbook_title.bn'];
        case 'chapter_title_missing':
        case 'topic_title_missing':
            return at('title.bn');
        case 'concept_name_missing':
            return at('name.bn');
        case 'english_incomplete':
            // Without a row id the problem is about the textbook title.
            if (
                problem.chapter_id === undefined &&
                problem.topic_id === undefined &&
                problem.learning_concept_id === undefined
            ) {
                return ['textbook_title.en'];
            }

            return at(problem.learning_concept_id !== undefined ? 'name.en' : 'title.en');
        case 'chapter_pages_missing':
        case 'topic_pages_missing':
        case 'topic_outside_chapter':
            return at('page_start', 'page_end');
        case 'pages_beyond_page_count':
            return at('page_end');
        case 'exercise_outside_topic':
            return at('page_number');
        case 'topic_without_concepts':
            return at('concepts');
        case 'foundation_level_missing':
            return at('level_number');
        default:
            return [];
    }
}
