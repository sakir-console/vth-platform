import { execFileSync } from 'node:child_process';
import { randomUUID } from 'node:crypto';

import { expect, type Page } from '@playwright/test';

import {
    ADMIN_EMAIL,
    adminPassword,
    call,
    changeFirstPassword,
    createApprovedInstitute,
    createInstructor,
    createStudent,
} from './full-stack';
import {
    AUTHOR_EMAIL,
    blockInput,
    bn,
    example,
    ok,
    paragraph,
    REVIEWER_EMAIL,
    signIn,
    transition,
    VARIANTS,
} from './learning';

/**
 * Shared helpers for the Phase 5 browser flow (the three mistakes-*
 * specs) against vth_platform_test: the Class 3 Bangla curriculum with the
 * concepts A → B → C and its misconception catalogue (M1 and M2 under B, M3
 * under C), the linked lesson L_B, the foundation lesson L_A, the practice
 * set P1 and the question set QS_B written through the real Studio API, a
 * fresh classroom (institute, session, Class 3 section ক with an assigned
 * instructor and enrolled children, optionally section খ with a second instructor), the
 * guarded learning-history command, the assessment answer helper and the
 * two response watchers of spec §10.3. Every write first GETs its record
 * for the optimistic `version` (through `transition()` of learning.ts).
 * Credentials are returned to the caller and never printed.
 */

export const P5_CHAPTER = 'পরীক্ষামূলক অধ্যায় ১';
export const P5_TOPIC_B = 'পরীক্ষামূলক বিষয় খ';
export const P5_TOPIC_C = 'পরীক্ষামূলক বিষয় গ';
export const P5_CONCEPTS = {
    A: 'বর্ণ চেনা',
    B: 'যুক্তবর্ণ চেনা',
    C: 'যুক্তবর্ণে শব্দ পড়া',
} as const;
export const BANGLA = 'বাংলা';
export const CLASS_3 = 'তৃতীয় শ্রেণি';

export interface MisconceptionText {
    title: string;
    learner: string;
    teacherTip: string;
    guardianTip: string;
}

/** The three synthetic misconceptions (staff title, learner title and tips, Bangla only). */
export const MISCONCEPTIONS: Record<'M1' | 'M2' | 'M3', MisconceptionText & { concept: 'B' | 'C' }> = {
    M1: {
        concept: 'B',
        title: '‘ক্ত’ আর ‘ক্ষ’ গুলিয়ে ফেলে',
        learner: 'ক্ষ আর ক্ত আলাদা করে চেনা',
        teacherTip: 'বোর্ডে ‘ক্ষ’ আর ‘ক্ত’ পাশাপাশি লিখে দুটির গড়ন আঙুল দিয়ে দেখান।',
        guardianTip: 'বাসায় ‘পক্ষী’ আর ‘রক্ত’ শব্দ দুটি একসাথে পড়ে দেখুন।',
    },
    M2: {
        concept: 'B',
        title: 'যুক্তবর্ণ ভেঙে আলাদা অক্ষর পড়ে',
        learner: 'যুক্তবর্ণ একসাথে পড়া',
        teacherTip: 'যুক্তবর্ণের অক্ষরগুলো আলাদা কার্ডে দেখিয়ে আবার জুড়ে দিন।',
        guardianTip: 'যুক্তবর্ণের শব্দ ধীরে ধীরে একসাথে পড়তে বলুন।',
    },
    M3: {
        concept: 'C',
        title: 'যুক্তবর্ণের শব্দে মাত্রা বাদ দেয়',
        learner: 'যুক্তবর্ণের শব্দ পুরোটা পড়া',
        teacherTip: 'শব্দটি আঙুল রেখে শুরু থেকে শেষ পর্যন্ত পড়তে বলুন।',
        guardianTip: 'ছোট শব্দ আঙুল রেখে পুরোটা পড়তে বলুন।',
    },
};

type Json = Record<string, unknown>;
type Letter = 'M1' | 'M2' | 'M3';

/** A seeded question; options and wrong numbers may name a misconception of the catalogue. */
export type P5Question =
    | {
          type: 'choice' | 'blank';
          prompt: string;
          explanation: string;
          options: { text: string; correct?: boolean; feedback?: string; misconception?: Letter }[];
      }
    | {
          type: 'number';
          prompt: string;
          explanation: string;
          hint: string;
          answer: number;
          wrong?: { value: number; misconception: Letter }[];
      }
    | { type: 'order'; prompt: string; explanation: string; hint: string; items: string[] };

/** The three questions of L_B (concept B), with their links when `links` is true. */
export function lessonBQuestions(links: boolean): P5Question[] {
    return [
        {
            type: 'choice',
            prompt: 'কোন শব্দে ‘ক্ষ’ আছে?',
            explanation: '‘পক্ষী’ শব্দে ‘ক’ আর ‘ষ’ মিলে ‘ক্ষ’ হয়েছে।',
            options: [
                { text: 'পক্ষী', correct: true },
                {
                    text: 'রক্ত',
                    feedback: '‘রক্ত’ শব্দে আছে ‘ক্ত’; ‘ক্ষ’ দেখতে একটু অন্যরকম।',
                    ...(links ? { misconception: 'M1' as const } : {}),
                },
                { text: 'কলম', feedback: '‘কলম’ শব্দে কোনো যুক্তবর্ণ নেই।' },
            ],
        },
        {
            type: 'number',
            prompt: '‘রক্ত’, ‘পক্ষী’, ‘ভক্ত’, ‘শিক্ষা’ — কয়টি শব্দে ‘ক্ষ’ আছে?',
            explanation: '‘পক্ষী’ আর ‘শিক্ষা’ শব্দে ‘ক্ষ’ আছে: দুটি শব্দ।',
            hint: 'প্রতিটি শব্দের যুক্তবর্ণটি আলাদা করে দেখো।',
            answer: 2,
            wrong: links ? [{ value: 4, misconception: 'M1' }] : [],
        },
        {
            type: 'blank',
            prompt: '‘ক’ আর ‘ষ’ মিলে হয় ___।',
            explanation: '‘ক’ আর ‘ষ’ জুড়ে লেখা হয় ‘ক্ষ’।',
            options: [
                { text: 'ক্ষ', correct: true },
                { text: 'ক্ত', feedback: '‘ক্ত’ হয় ‘ক’ আর ‘ত’ মিলে।' },
                {
                    text: 'কষ',
                    feedback: 'দুটি অক্ষর জুড়ে একটি যুক্তবর্ণ হয়।',
                    ...(links ? { misconception: 'M2' as const } : {}),
                },
            ],
        },
    ];
}

/** The two unlinked questions of the foundation lesson L_A (concept A). */
export const LESSON_A_QUESTIONS: P5Question[] = [
    {
        type: 'choice',
        prompt: 'কোনটি স্বরবর্ণ?',
        explanation: '‘অ’ একটি স্বরবর্ণ।',
        options: [
            { text: 'অ', correct: true },
            { text: 'ক', feedback: '‘ক’ একটি ব্যঞ্জনবর্ণ।' },
            { text: 'ম', feedback: '‘ম’ একটি ব্যঞ্জনবর্ণ।' },
        ],
    },
    {
        type: 'choice',
        prompt: '‘ক’-এর পরের বর্ণ কোনটি?',
        explanation: 'ক, খ, গ: ‘ক’-এর পরে ‘খ’।',
        options: [
            { text: 'খ', correct: true },
            { text: 'গ', feedback: '‘গ’ আসে ‘খ’-এর পরে।' },
            { text: 'ঘ', feedback: '‘ঘ’ আরও পরে আসে।' },
        ],
    },
];

/** The four questions of the practice set P1 (concept B, three linked to M1). */
export const PRACTICE_QUESTIONS: P5Question[] = [
    {
        type: 'choice',
        prompt: 'কোন শব্দে ‘ক্ত’ আছে?',
        explanation: '‘ভক্ত’ শব্দে ‘ক’ আর ‘ত’ মিলে ‘ক্ত’ হয়েছে।',
        options: [
            { text: 'ভক্ত', correct: true },
            { text: 'শিক্ষা', feedback: '‘শিক্ষা’ শব্দে আছে ‘ক্ষ’।', misconception: 'M1' },
            { text: 'কলা', feedback: '‘কলা’ শব্দে কোনো যুক্তবর্ণ নেই।' },
        ],
    },
    {
        type: 'choice',
        prompt: '‘লক্ষ’ শব্দে কোন যুক্তবর্ণ আছে?',
        explanation: '‘লক্ষ’ শব্দে আছে ‘ক্ষ’।',
        options: [
            { text: 'ক্ষ', correct: true },
            { text: 'ক্ত', feedback: '‘ক্ত’ আর ‘ক্ষ’ দেখতে আলাদা।', misconception: 'M1' },
            { text: 'ন্ত', feedback: '‘ন্ত’ এই শব্দে নেই।' },
        ],
    },
    {
        type: 'number',
        prompt: '‘মুক্ত’, ‘রক্ষা’, ‘শক্ত’ — কয়টি শব্দে ‘ক্ত’ আছে?',
        explanation: '‘মুক্ত’ আর ‘শক্ত’ শব্দে ‘ক্ত’ আছে: দুটি শব্দ।',
        hint: '‘ক্ত’ আর ‘ক্ষ’ আলাদা করে দেখো।',
        answer: 2,
        wrong: [{ value: 3, misconception: 'M1' }],
    },
    {
        type: 'choice',
        prompt: '‘বৃক্ষ’ শব্দের শেষ যুক্তবর্ণটি কী?',
        explanation: '‘বৃক্ষ’ শব্দের শেষে ‘ক্ষ’।',
        options: [
            { text: 'ক্ষ', correct: true },
            { text: 'ষ্ক', feedback: 'অক্ষর দুটির ক্রম উল্টো হয়ে গেছে।' },
            { text: 'ক্স', feedback: 'এই শব্দে ‘স’ নেই।' },
        ],
    },
];

/** The five questions of the question set QS_B: Q_a … Q_e. */
export const BANK_QUESTIONS: P5Question[] = [
    {
        type: 'choice',
        prompt: 'নিচের কোন শব্দে ‘ক্ষ’ আছে?',
        explanation: '‘ক্ষমা’ শব্দের শুরুতে ‘ক্ষ’।',
        options: [
            { text: 'ক্ষমা', correct: true },
            { text: 'শক্ত', feedback: '‘শক্ত’ শব্দে আছে ‘ক্ত’।', misconception: 'M1' },
            { text: 'কমল', feedback: '‘কমল’ শব্দে কোনো যুক্তবর্ণ নেই।' },
        ],
    },
    {
        type: 'choice',
        prompt: '‘রাস্তা’ শব্দে কোন যুক্তবর্ণ আছে?',
        explanation: '‘রাস্তা’ শব্দে আছে ‘স্ত’।',
        options: [
            { text: 'স্ত', correct: true },
            { text: 'স্থ', feedback: '‘স্থ’ হয় ‘স’ আর ‘থ’ মিলে।' },
            { text: 'ষ্ট', feedback: '‘ষ্ট’ হয় ‘ষ’ আর ‘ট’ মিলে।' },
        ],
    },
    {
        type: 'number',
        prompt: '‘শক্ত’, ‘রক্ষা’, ‘মুক্ত’, ‘দক্ষ’ — কয়টি শব্দে ‘ক্ষ’ আছে?',
        explanation: '‘রক্ষা’ আর ‘দক্ষ’ শব্দে ‘ক্ষ’ আছে: দুটি শব্দ।',
        hint: 'প্রতিটি শব্দের যুক্তবর্ণ দেখো।',
        answer: 2,
        wrong: [{ value: 4, misconception: 'M1' }],
    },
    {
        type: 'blank',
        prompt: '‘ক’ আর ‘ত’ মিলে হয় ___।',
        explanation: '‘ক’ আর ‘ত’ জুড়ে লেখা হয় ‘ক্ত’।',
        options: [
            { text: 'ক্ত', correct: true },
            { text: 'কত', feedback: 'দুটি বর্ণ জুড়ে একটি যুক্তবর্ণ হয়।', misconception: 'M2' },
            { text: 'ক্ষ', feedback: '‘ক্ষ’ হয় ‘ক’ আর ‘ষ’ মিলে।' },
        ],
    },
    {
        type: 'order',
        prompt: 'অংশগুলো সাজিয়ে ‘পরীক্ষা’ শব্দটি বানাও',
        explanation: 'প, রী, ক্ষা: পরীক্ষা।',
        hint: 'শব্দটি ধীরে ধীরে বলে দেখো।',
        items: ['প', 'রী', 'ক্ষা'],
    },
];

export const [Q_A, Q_B, Q_C, Q_D, Q_E] = BANK_QUESTIONS as [P5Question, P5Question, P5Question, P5Question, P5Question];

/** The correct option or tile text of a choice or blank question. */
export function rightText(question: P5Question): string {
    expect(question.type === 'choice' || question.type === 'blank').toBe(true);

    return (question as { options: { text: string; correct?: boolean }[] }).options.find((option) => option.correct)!
        .text;
}

/** The wrong option of a choice or blank question that is linked to the misconception, else the first unlinked wrong one. */
export function wrongText(question: P5Question, misconception?: Letter): string {
    const options = (question as { options: { text: string; correct?: boolean; misconception?: Letter }[] }).options;
    const wrong = options.filter((option) => !option.correct);

    return (
        misconception === undefined
            ? wrong.find((option) => option.misconception === undefined)
            : wrong.find((option) => option.misconception === misconception)
    )!.text;
}

// ——— Curriculum ———

interface Offering {
    level: { id: string; key: string };
    subject: { id: string; key: string };
    curriculum: { id: string; open_version: { id: string } | null } | null;
}

async function classThreeBangla(page: Page): Promise<Offering> {
    const offerings = (await ok(await call(page, 'GET', '/api/v1/admin/curricula'))) as Offering[];
    const offering = offerings.find((entry) => entry.level.key === 'nctb_class_3' && entry.subject.key === 'bangla');
    expect(offering, 'the catalog offers Class 3 Bangla').toBeTruthy();

    return offering!;
}

export interface P5Concept {
    id: string;
    key: string;
    name: string;
}

export interface P5Curriculum {
    curriculumId: string;
    versionId: string;
    edition: string;
    textbookTitle: string;
    topics: { B: string; C: string };
    concepts: { A: P5Concept; B: P5Concept; C: P5Concept };
    /** Registry ids of the misconceptions (empty until the version declares them). */
    misconceptions: Partial<Record<Letter, string>>;
    keys: { A: string; B: string; C: string; M1: string; M2: string; M3: string };
}

/** The misconception input rows of the document (the three of the catalogue). */
export function misconceptionInputs(keys: P5Curriculum['keys']): Json[] {
    return (['M1', 'M2', 'M3'] as const).map((letter) => {
        const entry = MISCONCEPTIONS[letter];

        return {
            key: keys[letter],
            concept: keys[entry.concept],
            title: { bn: entry.title, en: null },
            learner_title: { bn: entry.learner, en: null },
            teacher_tip: { bn: entry.teacherTip, en: null },
            guardian_tip: { bn: entry.guardianTip, en: null },
        };
    });
}

/**
 * A reviewer discards any open Class 3 Bangla version, then the author
 * creates and saves a new draft: 40 pages; chapter 1 (pages 10–20) with
 * topics T_B (13–15, introduces B) and T_C (16–20, introduces C); A a
 * Class 2 foundation concept; C requires B and B requires A; with M1 and M2
 * under B and M3 under C when `misconceptions` is true. The author stays
 * signed in.
 */
export async function draftBanglaCurriculum(
    page: Page,
    run: string,
    options: { misconceptions: boolean },
): Promise<P5Curriculum> {
    await signIn(page, REVIEWER_EMAIL, adminPassword());
    const open = (await classThreeBangla(page)).curriculum?.open_version ?? null;

    if (open !== null) {
        const stale = await ok(await call(page, 'GET', `/api/v1/admin/curriculum-versions/${open.id}`));
        await ok(
            await call(page, 'POST', `/api/v1/admin/curriculum-versions/${open.id}/discard`, {
                version: stale.version,
                reason: 'আগের পরীক্ষার খোলা সংস্করণ বাতিল করা হলো।',
            }),
        );
    }

    expect((await classThreeBangla(page)).curriculum?.open_version ?? null).toBeNull();

    await signIn(page, AUTHOR_EMAIL, adminPassword());
    const offering = await classThreeBangla(page);
    const curriculumId =
        offering.curriculum?.id ??
        (
            await ok(
                await call(page, 'POST', '/api/v1/admin/curricula', {
                    academic_level_id: offering.level.id,
                    subject_id: offering.subject.id,
                }),
            )
        ).id;
    const edition = `পরীক্ষা-৫-${run}`;
    const textbookTitle = `পরীক্ষামূলক বাংলা ${run}`;
    const created = await ok(
        await call(page, 'POST', `/api/v1/admin/curricula/${curriculumId}/versions`, {
            textbook_edition: edition,
            textbook_title: { bn: textbookTitle, en: null },
            section_term: 'chapter',
        }),
    );
    const draft = await ok(await call(page, 'GET', `/api/v1/admin/curriculum-versions/${created.id}`));
    const keys = {
        A: `p5_a_${run}`,
        B: `p5_b_${run}`,
        C: `p5_c_${run}`,
        M1: `p5_m1_${run}`,
        M2: `p5_m2_${run}`,
        M3: `p5_m3_${run}`,
    };
    const none = { bn: null, en: null };
    const saved = await ok(
        await call(page, 'PUT', `/api/v1/admin/curriculum-versions/${created.id}/document`, {
            version: draft.version,
            textbook_edition: edition,
            section_term: 'chapter',
            page_count: 40,
            textbook_title: { bn: textbookTitle, en: null },
            chapters: [
                {
                    id: null,
                    number: 1,
                    page_start: 10,
                    page_end: 20,
                    title: { bn: P5_CHAPTER, en: null },
                    topics: [
                        {
                            id: null,
                            page_start: 13,
                            page_end: 15,
                            title: { bn: P5_TOPIC_B, en: null },
                            exercises: [],
                            concepts: [{ key: keys.B, relation: 'introduces' }],
                        },
                        {
                            id: null,
                            page_start: 16,
                            page_end: 20,
                            title: { bn: P5_TOPIC_C, en: null },
                            exercises: [],
                            concepts: [{ key: keys.C, relation: 'introduces' }],
                        },
                    ],
                },
            ],
            concepts: [
                {
                    key: keys.A,
                    role: 'foundation',
                    level_number: 2,
                    name: { bn: P5_CONCEPTS.A, en: null },
                    description: none,
                },
                {
                    key: keys.B,
                    role: 'taught',
                    level_number: null,
                    name: { bn: P5_CONCEPTS.B, en: null },
                    description: none,
                },
                {
                    key: keys.C,
                    role: 'taught',
                    level_number: null,
                    name: { bn: P5_CONCEPTS.C, en: null },
                    description: none,
                },
            ],
            prerequisites: [
                { concept: keys.C, requires: keys.B },
                { concept: keys.B, requires: keys.A },
            ],
            misconceptions: options.misconceptions ? misconceptionInputs(keys) : [],
        }),
    );

    return describeVersion(saved, { curriculumId, edition, textbookTitle, keys });
}

/** Ids of a curriculum version detail: topics, concepts and the misconception registry ids. */
export function describeVersion(
    detail: any,
    base: Pick<P5Curriculum, 'curriculumId' | 'edition' | 'textbookTitle' | 'keys'>,
): P5Curriculum {
    const topics = (detail.chapters as { topics: { id: string; title: { bn: string } }[] }[]).flatMap(
        (chapter) => chapter.topics,
    );
    const topicId = (title: string) => topics.find((topic) => topic.title.bn === title)?.id ?? '';
    const concept = (letter: 'A' | 'B' | 'C'): P5Concept => {
        const row = (detail.concepts as { learning_concept_id: string; key: string }[]).find(
            (entry) => entry.key === base.keys[letter],
        );
        expect(row, `concept ${letter} is in the version`).toBeTruthy();

        return { id: row!.learning_concept_id, key: base.keys[letter], name: P5_CONCEPTS[letter] };
    };
    const misconceptions: Partial<Record<Letter, string>> = {};

    for (const letter of ['M1', 'M2', 'M3'] as const) {
        const row = ((detail.misconceptions ?? []) as { learning_misconception_id: string; key: string }[]).find(
            (entry) => entry.key === base.keys[letter],
        );

        if (row) {
            misconceptions[letter] = row.learning_misconception_id;
        }
    }

    return {
        ...base,
        versionId: detail.id,
        topics: { B: topicId(P5_TOPIC_B), C: topicId(P5_TOPIC_C) },
        concepts: { A: concept('A'), B: concept('B'), C: concept('C') },
        misconceptions,
    };
}

/**
 * The author submits the version; `beforePublish` runs next (file 1 takes
 * capture 02 there); then the reviewer publishes. Returns the published
 * version described. The reviewer stays signed in.
 */
export async function submitAndPublishCurriculum(
    page: Page,
    curriculum: P5Curriculum,
    options: { beforePublish?: () => Promise<void> } = {},
): Promise<P5Curriculum> {
    await signIn(page, AUTHOR_EMAIL, adminPassword());
    expect((await transition(page, curriculum.versionId, 'submit', {}, 'curriculum')).status).toBe('in_review');

    if (options.beforePublish) {
        await options.beforePublish();
    }

    await signIn(page, REVIEWER_EMAIL, adminPassword());
    const published = await transition(page, curriculum.versionId, 'publish', {}, 'curriculum');
    expect(published.status).toBe('published');

    return describeVersion(published, curriculum);
}

/** `draftBanglaCurriculum({misconceptions: true})` and `submitAndPublishCurriculum` (files 2 and 3). */
export async function publishBanglaCurriculum(page: Page, run: string): Promise<P5Curriculum> {
    const draft = await draftBanglaCurriculum(page, run, { misconceptions: true });
    const published = await submitAndPublishCurriculum(page, draft);
    expect(Object.keys(published.misconceptions).sort()).toEqual(['M1', 'M2', 'M3']);

    return published;
}

// ——— Content ———

/** A Phase 5 question as a `CheckQuestionInput` tagged with the concept, links resolved to registry ids. */
export function p5QuestionInput(question: P5Question, conceptId: string, curriculum: P5Curriculum): Json {
    const linked = (letter: Letter | undefined) => {
        if (letter === undefined) {
            return null;
        }

        const id = curriculum.misconceptions[letter];
        expect(id, `the version declares ${letter}`).toBeTruthy();

        return id!;
    };
    const texts = (hint: string | null) => ({
        bn: { prompt: question.prompt, explanation: question.explanation, hint },
        en: null,
    });
    const base = { id: null, type: question.type, learning_concept_id: conceptId, number_answer: null };

    switch (question.type) {
        case 'choice':
        case 'blank':
            return {
                ...base,
                translations: texts(null),
                options: question.options.map((option) => ({
                    id: null,
                    is_correct: option.correct === true,
                    learning_misconception_id: linked(option.misconception),
                    translations: { bn: { text: option.text, feedback: option.feedback ?? null }, en: null },
                })),
                items: [],
            };
        case 'number':
            return {
                ...base,
                number_answer: bn(question.answer),
                translations: texts(question.hint),
                options: [],
                items: [],
                wrong_numbers: (question.wrong ?? []).map((row) => ({
                    value: row.value,
                    learning_misconception_id: linked(row.misconception),
                })),
            };
        case 'order':
            return {
                ...base,
                translations: texts(question.hint),
                options: [],
                items: question.items.map((text) => ({
                    id: null,
                    translations: { bn: { text, match_text: null, feedback: null }, en: null },
                })),
            };
    }
}

export interface ContentSpec {
    kind: 'lesson' | 'refresher' | 'practice' | 'question_set';
    anchor: 'topic' | 'concept';
    topicId?: string | null;
    conceptIds: string[];
    title: string;
    primary: Json[];
    questions: Json[];
    estimatedMinutes?: number | null;
    practiceTarget?: string | null;
}

/**
 * The author creates a content (POST /admin/contents) and saves its whole
 * document in one PUT. Returns the version detail after the save. The author
 * must be signed in.
 */
export async function createContent(page: Page, curriculumId: string, spec: ContentSpec): Promise<any> {
    const title = { bn: spec.title, en: null };
    const detail = await ok(
        await call(page, 'POST', '/api/v1/admin/contents', {
            curriculum_id: curriculumId,
            kind: spec.kind,
            anchor: spec.anchor,
            curriculum_topic_id: spec.anchor === 'topic' ? (spec.topicId ?? null) : null,
            curriculum_exercise_id: null,
            learning_concept_ids: spec.conceptIds,
            title,
        }),
    );
    const variants = Object.fromEntries(
        VARIANTS.map((variant) => [variant, variant === 'primary' ? spec.primary : []]),
    );
    const slides = Object.fromEntries(VARIANTS.map((variant) => [variant, []]));

    return ok(
        await call(page, 'PUT', `/api/v1/admin/content-versions/${detail.id}/document`, {
            version: detail.version,
            title,
            summary: { bn: null, en: null },
            curriculum_topic_id: detail.topic?.id ?? null,
            curriculum_exercise_id: null,
            learning_concept_ids: (detail.concepts as { learning_concept_id: string }[]).map(
                (concept) => concept.learning_concept_id,
            ),
            page_start: null,
            page_end: null,
            estimated_minutes: spec.estimatedMinutes ?? null,
            variants,
            check_questions: spec.questions,
            slides,
            ...(spec.kind === 'practice'
                ? {
                      practice_target:
                          spec.practiceTarget === undefined || spec.practiceTarget === null
                              ? null
                              : { learning_misconception_id: spec.practiceTarget },
                  }
                : {}),
        }),
    );
}

export interface P5Content {
    versionId: string;
    contentId: string;
    title: string;
}

/** The author submits and the reviewer publishes a content version; returns its content id. */
export async function publishContent(page: Page, versionId: string): Promise<string> {
    await signIn(page, AUTHOR_EMAIL, adminPassword());
    expect((await transition(page, versionId, 'submit')).status).toBe('in_review');
    await signIn(page, REVIEWER_EMAIL, adminPassword());
    const published = await transition(page, versionId, 'publish');
    expect(published.status).toBe('published');

    return published.content_id as string;
}

async function finish(page: Page, detail: any, title: string, publish: boolean): Promise<P5Content> {
    const contentId = publish ? await publishContent(page, detail.id) : (detail.content_id as string);

    return { versionId: detail.id, contentId, title };
}

/** L_B: topic B, concept B, a paragraph and an example, the three questions of B (linked or not). */
export async function createLinkedLesson(
    page: Page,
    cur: P5Curriculum,
    run: string,
    options: { links: boolean; publish?: boolean },
): Promise<P5Content> {
    await signIn(page, AUTHOR_EMAIL, adminPassword());
    const title = `যুক্তবর্ণ চেনার পাঠ ${run}`;
    const detail = await createContent(page, cur.curriculumId, {
        kind: 'lesson',
        anchor: 'topic',
        topicId: cur.topics.B,
        conceptIds: [cur.concepts.B.id],
        title,
        primary: [
            paragraph('দুটি বর্ণ জুড়ে লিখলে যুক্তবর্ণ হয়: ‘ক’ আর ‘ষ’ মিলে ‘ক্ষ’, ‘ক’ আর ‘ত’ মিলে ‘ক্ত’।'),
            example('‘পক্ষী’ শব্দে কোন যুক্তবর্ণ?', ['প', 'ক্ষ', 'ী'], '‘ক্ষ’'),
        ],
        questions: lessonBQuestions(options.links).map((question) => p5QuestionInput(question, cur.concepts.B.id, cur)),
    });

    return finish(page, detail, title, options.publish ?? true);
}

/** L_A: concept-anchored on the foundation concept A, a paragraph, two unlinked choice questions; published. */
export async function createFoundationLesson(page: Page, cur: P5Curriculum, run: string): Promise<P5Content> {
    await signIn(page, AUTHOR_EMAIL, adminPassword());
    const title = `বর্ণ চেনার পাঠ ${run}`;
    const detail = await createContent(page, cur.curriculumId, {
        kind: 'lesson',
        anchor: 'concept',
        conceptIds: [cur.concepts.A.id],
        title,
        primary: [paragraph('বাংলা বর্ণমালায় স্বরবর্ণ আর ব্যঞ্জনবর্ণ আছে।')],
        questions: LESSON_A_QUESTIONS.map((question) => p5QuestionInput(question, cur.concepts.A.id, cur)),
    });

    return finish(page, detail, title, true);
}

/** P1: concept B, target M1, two primary blocks, four questions of B (three linked to M1), 5 minutes. */
export async function createPracticeSet(
    page: Page,
    cur: P5Curriculum,
    run: string,
    options: { publish?: boolean } = {},
): Promise<P5Content> {
    await signIn(page, AUTHOR_EMAIL, adminPassword());
    const title = `ক্ষ আর ক্ত অনুশীলন ${run}`;
    const detail = await createContent(page, cur.curriculumId, {
        kind: 'practice',
        anchor: 'concept',
        conceptIds: [cur.concepts.B.id],
        title,
        primary: [
            paragraph('‘ক্ষ’ হয় ‘ক’ আর ‘ষ’ মিলে; ‘ক্ত’ হয় ‘ক’ আর ‘ত’ মিলে।'),
            blockInput('steps', {
                items: ['শব্দটি ধীরে পড়ো।', 'যুক্তবর্ণটি খুঁজে বের করো।', 'কোন দুটি বর্ণ মিলেছে বলো।'],
            }),
        ],
        questions: PRACTICE_QUESTIONS.map((question) => p5QuestionInput(question, cur.concepts.B.id, cur)),
        estimatedMinutes: 5,
        practiceTarget: cur.misconceptions.M1,
    });
    expect(detail.practice_target).toEqual({ learning_misconception_id: cur.misconceptions.M1 });

    return finish(page, detail, title, options.publish ?? true);
}

/** QS_B: topic B, concept B, the five bank questions Q_a … Q_e, no explanation. */
export async function createQuestionSet(
    page: Page,
    cur: P5Curriculum,
    run: string,
    options: { publish?: boolean } = {},
): Promise<P5Content> {
    await signIn(page, AUTHOR_EMAIL, adminPassword());
    const title = `যুক্তবর্ণের প্রশ্ন-সংকলন ${run}`;
    const detail = await createContent(page, cur.curriculumId, {
        kind: 'question_set',
        anchor: 'topic',
        topicId: cur.topics.B,
        conceptIds: [cur.concepts.B.id],
        title,
        primary: [],
        questions: BANK_QUESTIONS.map((question) => p5QuestionInput(question, cur.concepts.B.id, cur)),
    });

    return finish(page, detail, title, options.publish ?? true);
}

// ——— Classroom ———

export type P5Feature = 'learning' | 'class_insights' | 'assessments';

export const FEATURE_NAMES: Record<P5Feature, string> = {
    learning: 'শেখা ও অগ্রগতি',
    class_insights: 'শ্রেণির শেখার চিত্র',
    assessments: 'শ্রেণির যাচাই',
};

/** The Global Admin switches an institute feature on through the API (and stays signed in). */
export async function enableFeature(page: Page, instituteId: string, key: P5Feature): Promise<void> {
    await signIn(page, ADMIN_EMAIL, adminPassword());
    const path = `/api/v1/admin/institutes/${instituteId}/features`;
    const feature = ((await ok(await call(page, 'GET', path))) as { key: string; version: number }[]).find(
        (entry) => entry.key === key,
    );
    expect(feature, `the institute lists the ${key} feature`).toBeTruthy();
    const updated = (
        (await ok(
            await call(page, 'PUT', `${path}/${key}`, {
                enabled: true,
                version: feature!.version,
                reason: 'ই-টু-ই পরীক্ষার জন্য চালু করা হলো',
            }),
        )) as { key: string; enabled: boolean }[]
    ).find((entry) => entry.key === key);
    expect(updated?.enabled).toBe(true);
}

export interface P5Student {
    name: string;
    roll: number;
    username: string;
    /** The temporary password; `password` once the first change ran. */
    temporaryPassword: string;
    userId: string;
    membershipId: string;
    enrollmentId: string;
}

export interface P5Instructor {
    name: string;
    phone: string;
    password: string;
    assignmentId: string;
}

export interface P5Classroom {
    instituteId: string;
    instituteName: string;
    head: { name: string; phone: string; password: string };
    sessionId: string;
    sessionClassId: string;
    classSubjectId: string;
    sectionId: string;
    instructor: P5Instructor;
    students: P5Student[];
    guardian: { name: string; phone: string; temporaryPassword: string; password: string; childIndex: number } | null;
    other: { sectionId: string; instructor: P5Instructor } | null;
}

export interface ClassroomOptions {
    /** Distinct per file, so two files of one run never share a phone or an EIIN. */
    prefix: { eiin: string; head: string; instructor: string; other: string; guardian: string };
    students: number;
    guardianFor: number | null;
    features?: P5Feature[];
    otherSection?: boolean;
    /** Whether the instructors sign in once to change their first password (default true). */
    signInInstructors?: boolean;
    names: { institute: string; student: (index: number) => string };
}

export const STAFF_PASSWORD = 'phase five staff pass phrase';
export const LEARNER_PASSWORD = 'phase five learner pass phrase';

/**
 * An approved institute with an active session: Class 3 section ক with
 * subject Bangla, an instructor assigned by the Institute Admin, `students`
 * children enrolled with rolls 1…n, a guardian for one of them; optionally
 * section খ with a second assigned instructor and no children. (The
 * academic catalog offers Class 3 only, so a small class is built as its
 * own institute.) The listed features are switched on by the Global Admin.
 * The instructors' first passwords are changed (they sign in through the
 * API once each) unless `signInInstructors` is false.
 */
export async function createClassroom(page: Page, run: string, options: ClassroomOptions): Promise<P5Classroom> {
    const head = { name: `পঞ্চম ধাপের প্রধান ${run}`, phone: `${options.prefix.head}${run}`, password: STAFF_PASSWORD };
    const instituteId = await createApprovedInstitute(page, {
        headName: head.name,
        headPhone: head.phone,
        headPassword: head.password,
        instituteName: options.names.institute,
        eiin: `${options.prefix.eiin}${run}`,
    });
    const base = `/api/v1/institutes/${instituteId}`;
    const instructorName = `বাংলার শিক্ষক ক ${run}`;
    const instructorPhone = `${options.prefix.instructor}${run}`;
    const instructor = await createInstructor(page, instituteId, head.password, {
        displayName: instructorName,
        phone: instructorPhone,
    });
    const otherName = `বাংলার শিক্ষক খ ${run}`;
    const otherPhone = `${options.prefix.other}${run}`;
    const other = options.otherSection
        ? await createInstructor(page, instituteId, head.password, { displayName: otherName, phone: otherPhone })
        : null;

    const year = new Date().getFullYear();
    const session = await ok(
        await call(page, 'POST', `${base}/academic-sessions`, {
            name: `${run}-যাচাই`,
            starts_on: `${year}-01-01`,
            ends_on: `${year}-12-31`,
        }),
    );
    const catalog = await ok(await call(page, 'GET', `${base}/academic-catalog`));
    const addClass = async (key: string) => {
        const level = catalog.levels.find((entry: { key: string }) => entry.key === key);
        const sessionClass = await ok(
            await call(page, 'POST', `${base}/academic-sessions/${session.id}/classes`, {
                academic_level_id: level.id,
            }),
        );
        const bangla = sessionClass.subjects.find(
            (entry: { subject: { key: string } }) => entry.subject.key === 'bangla',
        );
        expect(bangla, `${key} is added with its compulsory subjects, including Bangla`).toBeTruthy();

        return { sessionClass, classSubjectId: bangla.id as string };
    };
    const classThree = await addClass('nctb_class_3');
    const section = await ok(
        await call(page, 'POST', `${base}/session-classes/${classThree.sessionClass.id}/sections`, { name: 'ক' }),
    );
    const assignment = await ok(
        await call(page, 'POST', `${base}/instructor-assignments`, {
            membership_id: instructor.membershipId,
            class_section_id: section.id,
            class_subject_id: classThree.classSubjectId,
        }),
    );
    let otherSection: P5Classroom['other'] = null;

    if (other !== null) {
        const sectionB = await ok(
            await call(page, 'POST', `${base}/session-classes/${classThree.sessionClass.id}/sections`, { name: 'খ' }),
        );
        const otherAssignment = await ok(
            await call(page, 'POST', `${base}/instructor-assignments`, {
                membership_id: other.membershipId,
                class_section_id: sectionB.id,
                class_subject_id: classThree.classSubjectId,
            }),
        );
        otherSection = {
            sectionId: sectionB.id,
            instructor: {
                name: otherName,
                phone: otherPhone,
                password: STAFF_PASSWORD,
                assignmentId: otherAssignment.id,
            },
        };
    }

    const guardianName = `পঞ্চম ধাপের অভিভাবক ${run}`;
    const guardianPhone = `${options.prefix.guardian}${run}`;
    let guardian: P5Classroom['guardian'] = null;
    const enrol = async (displayName: string, sectionId: string, roll: number, withGuardian: boolean) => {
        const created = await createStudent(
            page,
            instituteId,
            head.password,
            displayName,
            withGuardian ? { displayName: guardianName, phone: guardianPhone, relationship: 'mother' } : undefined,
        );

        if (withGuardian) {
            expect(created.guardian?.state).toBe('created');
            guardian = {
                name: guardianName,
                phone: guardianPhone,
                temporaryPassword: created.guardian?.temporaryPassword ?? '',
                password: LEARNER_PASSWORD,
                childIndex: roll - 1,
            };
        }

        const enrollment = await ok(
            await call(page, 'POST', `${base}/enrollments`, {
                membership_id: created.membershipId,
                class_section_id: sectionId,
                roll_number: String(roll),
            }),
        );

        return {
            name: displayName,
            roll,
            username: created.username,
            temporaryPassword: created.temporaryPassword,
            userId: enrollment.student.id as string,
            membershipId: created.membershipId,
            enrollmentId: enrollment.id as string,
        } satisfies P5Student;
    };
    const students: P5Student[] = [];

    for (let index = 0; index < options.students; index++) {
        students.push(await enrol(options.names.student(index), section.id, index + 1, options.guardianFor === index));
    }

    const draft = await ok(await call(page, 'GET', `${base}/academic-sessions/${session.id}`));
    await ok(await call(page, 'POST', `${base}/academic-sessions/${session.id}/activate`, { version: draft.version }));

    for (const feature of options.features ?? ['learning', 'class_insights', 'assessments']) {
        await enableFeature(page, instituteId, feature);
    }

    const firstSignIns =
        options.signInInstructors === false
            ? []
            : ([
                  [instructorPhone, instructor.temporaryPassword],
                  ...(other ? [[otherPhone, other.temporaryPassword]] : []),
              ] as [string, string][]);

    for (const [phone, temporary] of firstSignIns) {
        await signIn(page, phone, temporary);
        await changeFirstPassword(page, temporary, STAFF_PASSWORD);
    }

    return {
        instituteId,
        instituteName: options.names.institute,
        head,
        sessionId: session.id,
        sessionClassId: classThree.sessionClass.id,
        classSubjectId: classThree.classSubjectId,
        sectionId: section.id,
        instructor: {
            name: instructorName,
            phone: instructorPhone,
            password: STAFF_PASSWORD,
            assignmentId: assignment.id,
        },
        students,
        guardian,
        other: otherSection,
    };
}

/** A learner's first sign-in through the API with the temporary password, then the forced change. */
export async function firstLearnerSignIn(page: Page, identifier: string, temporary: string, student: boolean) {
    await signIn(page, identifier, temporary, student ? 'username' : 'phone');
    await changeFirstPassword(page, temporary, LEARNER_PASSWORD);
}

// ——— The guarded history command ———

export interface HistoryOptions {
    student: string;
    institute: string;
    classSubject: string;
    content: string;
    steps: string[];
    switchOn?: string[];
}

/**
 * `php artisan vth:testing:learning-history` against vth_platform_test only
 * (the command itself refuses any other database and environment).
 */
export function learningHistory(options: HistoryOptions): string {
    return execFileSync(
        'php',
        [
            'artisan',
            'vth:testing:learning-history',
            `--student=${options.student}`,
            `--institute=${options.institute}`,
            `--class-subject=${options.classSubject}`,
            `--content=${options.content}`,
            ...(options.switchOn ?? []).map((entry) => `--switch-on=${entry}`),
            ...options.steps.map((entry) => `--step=${entry}`),
            '--no-interaction',
        ],
        {
            env: { ...process.env, APP_ENV: 'testing', DB_DATABASE: 'vth_platform_test', DB_URL: '' },
            stdio: 'pipe',
            encoding: 'utf8',
        },
    );
}

// ——— Assessments: the answer helper and the leak detector ———

const isObject = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);

const NEVER_IN_ASSESSMENT = new Set([
    'is_correct',
    'correct_number',
    'correct_items',
    'number_answer',
    'explanation',
    'hint',
    'feedback',
    'match_text',
    'option_id',
    'teacher_tip',
    'guardian_tip',
]);
const PRACTICE_MISCONCEPTION_KEYS = ['lang', 'learner_title', 'learning_misconception_id'];

/**
 * Every place in a student assessment response (S1–S5) where an answer, a
 * teacher's text or a staff misconception title could leak: the forbidden
 * keys anywhere; `correct` only inside a `result`; `misconception` only as
 * `practice[*].misconception` with the learner keys; every option, item and
 * pair entry exactly `{key, text}`. Its own detector: the Phase 4 one
 * rejects `item_id`, which here names an assessment item.
 */
export function assessmentLeakViolations(json: unknown): string[] {
    const out: string[] = [];
    const path: (string | number)[] = [];
    const where = () => `$.${path.join('.')}`;

    const visit = (value: unknown): void => {
        if (Array.isArray(value)) {
            value.forEach((item, index) => {
                path.push(index);
                visit(item);
                path.pop();
            });

            return;
        }

        if (!isObject(value)) {
            return;
        }

        const last = path.at(-1);
        const parent = path.at(-2);
        const grand = path.at(-3);
        const entry =
            typeof last === 'number' &&
            (parent === 'options' ||
                parent === 'items' ||
                ((parent === 'left' || parent === 'right') && grand === 'pairs'));

        if (entry) {
            const keys = Object.keys(value).sort();

            if (keys.join(',') !== 'key,text') {
                out.push(`${where()} has the keys ${keys.join(', ')} (only key and text are allowed)`);
            }
        }

        for (const [key, child] of Object.entries(value)) {
            path.push(key);

            if (NEVER_IN_ASSESSMENT.has(key)) {
                out.push(`${where()} must never appear`);
            }

            if (key === 'correct' && !path.slice(0, -1).includes('result')) {
                out.push(`${where()}: correct outside a result`);
            }

            if (key === 'misconception') {
                const inPractice = path.length >= 3 && path.at(-3) === 'practice' && typeof path.at(-2) === 'number';

                if (!inPractice) {
                    out.push(`${where()}: misconception outside practice[*]`);
                } else if (isObject(child)) {
                    const keys = Object.keys(child).sort();

                    if (keys.join(',') !== PRACTICE_MISCONCEPTION_KEYS.join(',')) {
                        out.push(`${where()} has the keys ${keys.join(', ')}`);
                    }
                }
            }

            visit(child);
            path.pop();
        }
    };

    visit(json);

    return out;
}

const ASSESSMENT_JSON = /\/api\/v1\/institutes\/[0-9A-Za-z]{26}\/my-assessments(\/|\?|$)/;
const WEEKLY_JSON = /\/api\/v1\/guardian\/children\/[0-9A-Za-z]{26}\/weekly-summary(\?|$)/;

export interface Watcher {
    settle: () => Promise<{ checked: number; violations: string[] }>;
}

function watchJson(page: Page, pattern: RegExp, check: (json: unknown) => string[]): Watcher {
    const pending: Promise<string[] | null>[] = [];

    page.on('response', (response) => {
        const url = response.url();

        if (!pattern.test(url) || !(response.headers()['content-type'] ?? '').includes('application/json')) {
            return;
        }

        pending.push(
            response
                .json()
                .then((json) => check(json).map((violation) => `${url}: ${violation}`))
                .catch(() => null),
        );
    });

    return {
        settle: async () => {
            const results = await Promise.all(pending);

            return {
                checked: results.filter((result) => result !== null).length,
                violations: results.flatMap((result) => result ?? []),
            };
        },
    };
}

/** `assessmentLeakViolations` on every JSON body of the student assessment routes the page receives. */
export function watchAssessmentResponses(page: Page): Watcher {
    return watchJson(page, ASSESSMENT_JSON, assessmentLeakViolations);
}

/**
 * What the guardian's weekly summary must never carry (a staff `title`, a
 * `teacher_tip`, a misconception `key`; the pinned `Subject` shape keeps its
 * catalogue `key`), and the exact keys of its mistake lists.
 */
export function weeklyViolations(json: unknown): string[] {
    const out: string[] = [];
    const path: (string | number)[] = [];
    const where = () => `$.${path.join('.')}`;
    const exact: Record<string, string> = {
        returning_mistakes: 'guardian_tip,lang,learner_title',
        improving: 'lang,learner_title',
    };

    const visit = (value: unknown): void => {
        if (Array.isArray(value)) {
            value.forEach((item, index) => {
                path.push(index);
                visit(item);
                path.pop();
            });

            return;
        }

        if (!isObject(value)) {
            return;
        }

        const owner = path.at(-2);

        if (typeof path.at(-1) === 'number' && typeof owner === 'string' && owner in exact) {
            const keys = Object.keys(value).sort().join(',');

            if (keys !== exact[owner]) {
                out.push(`${where()} has the keys ${keys}`);
            }
        }

        for (const [key, child] of Object.entries(value)) {
            path.push(key);

            // `subject.key` is the catalogue key of the pinned `Subject` shape ('bangla'); a misconception's key
            // would be the leak.
            const subjectKey = key === 'key' && path.at(-2) === 'subject';

            if (key === 'title' || key === 'teacher_tip' || (key === 'key' && !subjectKey)) {
                out.push(`${where()} must never appear`);
            }

            visit(child);
            path.pop();
        }
    };

    visit(json);

    return out;
}

/** The guardian weekly summary watcher (G1). */
export function watchGuardianWeekly(page: Page): Watcher {
    return watchJson(page, WEEKLY_JSON, weeklyViolations);
}

export async function expectSettled(watcher: Watcher, label: string, atLeastOne: boolean): Promise<void> {
    const { checked, violations } = await watcher.settle();
    expect(violations, `no violations in ${label}`).toEqual([]);

    if (atLeastOne) {
        expect(checked, `${label}: at least one body was checked`).toBeGreaterThan(0);
    }
}

type Answer = string | number | string[];

interface ViewQuestion {
    item_id: string;
    type: string;
    prompt: string;
    options: { key: number; text: string }[];
    items: { key: number; text: string }[];
    sentence: { before: string; after: string } | null;
}

const squash = (text: string) => text.replace(/\s+/g, '');

/** Whether a shown question is the seeded one with this prompt (a blank may show its sentence only). */
export function samePrompt(
    shown: { prompt: string; sentence: { before: string; after: string } | null },
    prompt: string,
) {
    if (squash(shown.prompt) === squash(prompt)) {
        return true;
    }

    if (shown.sentence && prompt.includes('___')) {
        const [before, after] = prompt.split('___') as [string, string];

        return squash(shown.sentence.before) === squash(before) && squash(shown.sentence.after) === squash(after);
    }

    return false;
}

/**
 * For a student signed in through the API: starts the attempt (S3), reads it
 * (S2) and answers every question named in `answers` by its prompt (S4) by
 * resolving the shown key of the option, tile or item texts, then submits
 * (S5). Every response passes `assessmentLeakViolations`.
 */
export async function answerAttemptByText(
    page: Page,
    instituteId: string,
    assessmentId: string,
    answers: Record<string, Answer>,
): Promise<void> {
    const base = `/api/v1/institutes/${instituteId}/my-assessments/${assessmentId}`;
    const checked = async (response: Awaited<ReturnType<typeof call>>) => {
        const body = await response.json();
        expect(assessmentLeakViolations(body), `assessment leaks in ${response.url()}`).toEqual([]);
        expect(response.ok(), `${response.url()} answered ${response.status()}`).toBeTruthy();

        return body.data;
    };
    await checked(await call(page, 'POST', `${base}/attempt`, { request_key: randomUUID() }));
    const view = await checked(await call(page, 'GET', base));
    const questions = view.questions as ViewQuestion[];
    expect(questions.length).toBeGreaterThan(0);

    for (const [prompt, answer] of Object.entries(answers)) {
        const question = questions.find((candidate) => samePrompt(candidate, prompt));
        expect(question, `the attempt shows "${prompt}"`).toBeTruthy();
        const body: Record<string, unknown> = { request_key: randomUUID(), item_id: question!.item_id };

        if (question!.type === 'number') {
            body.number = bn(answer as number);
        } else if (question!.type === 'order') {
            body.arrangement = (answer as string[]).map(
                (text) => question!.items.find((item) => item.text === text)!.key,
            );
        } else {
            const option = question!.options.find((candidate) => candidate.text === answer);
            expect(option, `the option "${String(answer)}" of "${prompt}"`).toBeTruthy();
            body.option_key = option!.key;
        }

        await checked(await call(page, 'POST', `${base}/attempt/answers`, body));
    }

    const submitted = await checked(await call(page, 'POST', `${base}/attempt/submit`, { request_key: randomUUID() }));
    expect(submitted.attempt.status).toBe('submitted');
}

/** A fresh idempotency key. */
export function requestKey(): string {
    return randomUUID();
}
