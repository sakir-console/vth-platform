import { readFileSync } from 'node:fs';

import { type APIResponse, expect, type Locator, type Page } from '@playwright/test';

import { ADMIN_EMAIL, adminPassword, apiSignIn, call, type LoginMode, staffSignIn } from './full-stack';

/**
 * Shared helpers for the Phase 4 browser flow (checks, decks and learning
 * specs) against vth_platform_test: the Class 3 English curriculum with the
 * concepts A → B → C, lessons with questions and slides written through the
 * real Studio API, the learning feature switch, the seeded questions and
 * their answers (always found by label, because options, items and pairs are
 * shuffled per drawn question, D-154), the exact-path answer-leak predicate
 * of spec §11.3, the build-manifest walk of §10.9 and a request log that
 * also sees worker scripts. Every Phase 3 write first GETs its record for the
 * optimistic `version`.
 */

export const AUTHOR_EMAIL = 'content.author@test.vth.invalid';
export const REVIEWER_EMAIL = 'content.reviewer@test.vth.invalid';

export type Variant = 'primary' | 'simpler_words' | 'drawing' | 'real_life' | 'small_steps';
export const VARIANTS: readonly Variant[] = ['primary', 'simpler_words', 'drawing', 'real_life', 'small_steps'];

export const CHAPTER_TITLE = 'পরীক্ষামূলক অধ্যায় ১';
export const TOPIC_B_TITLE = 'পরীক্ষামূলক বিষয় খ';
export const TOPIC_C_TITLE = 'পরীক্ষামূলক বিষয় গ';
export const CONCEPT_NAMES = {
    A: 'ইংরেজি অক্ষর চেনা',
    B: 'ছোট শব্দ পড়া',
    C: 'সহজ বাক্য পড়া',
} as const;

/** Bengali digits, as the interface formats numbers in Bangla. */
export function bn(value: number | string): string {
    return String(value).replace(/\d/g, (digit) => '০১২৩৪৫৬৭৮৯'[Number(digit)]!);
}

/** The `data` of a successful response; fails with the URL, status and body otherwise. */
export async function ok(response: APIResponse) {
    const text = await response.text();
    expect(response.ok(), `${response.url()} answered ${response.status()}: ${text.slice(0, 1500)}`).toBeTruthy();

    return (JSON.parse(text) as { data: any }).data;
}

/*
 * Sign-in is limited per address (20 a minute, 100 in 15 minutes), and the
 * whole panels project signs in from one address. The Phase 4 files sign in
 * each account once (through the real page for every role that has one) and
 * then reuse its session cookies: an account's sessions stay valid while
 * another one signs in elsewhere.
 */
type Cookies = Awaited<ReturnType<ReturnType<Page['context']>['cookies']>>;
const sessions = new Map<string, Cookies>();

/** Keeps the page's current session for an account, after a sign-in through the page. */
export async function rememberSession(page: Page, identifier: string): Promise<void> {
    sessions.set(identifier, await page.context().cookies());
}

async function restoreSession(page: Page, identifier: string): Promise<boolean> {
    // A request still in flight from the open page would answer with the previous account's session cookie and
    // silently switch the account back, so the page is left first.
    await page.goto('about:blank');
    const cookies = sessions.get(identifier);

    if (cookies === undefined) {
        return false;
    }

    await page.context().clearCookies();
    await page.context().addCookies(cookies);

    if ((await call(page, 'GET', '/api/v1/me')).status() === 200) {
        return true;
    }

    sessions.delete(identifier);

    return false;
}

/** Signs in through the API once per account, then reuses that session. */
export async function signIn(page: Page, identifier: string, password: string, mode: LoginMode = 'phone_or_email') {
    if (!(await restoreSession(page, identifier))) {
        await apiSignIn(page, identifier, password, mode);
        await rememberSession(page, identifier);
    }
}

/** Content staff sign in through the staff sign-in page the first time, then reuse the session. */
export async function staffSession(page: Page, email: string, password: string) {
    if (!(await restoreSession(page, email))) {
        await staffSignIn(page, email, password);
        await rememberSession(page, email);
    }
}

/** The main sign-in page (guardian by default; the student tab signs in by username). */
export async function learnerSignIn(page: Page, identifier: string, password: string, student = false) {
    await page.goto('about:blank');
    await page.context().clearCookies();
    await page.goto('/login');

    if (student) {
        await page.getByRole('radio', { name: 'শিক্ষার্থী' }).check();
    }

    await page.locator('input[name="identifier"]').fill(identifier);
    await page.locator('input[name="password"]').fill(password);
    await page.getByRole('button', { name: 'লগইন', exact: true }).click();
    await expect(page).toHaveURL(/\/account$/);
    await rememberSession(page, identifier);
}

// ——— Curriculum ———

interface Offering {
    level: { id: string; key: string };
    subject: { id: string; key: string };
    curriculum: { id: string; open_version: { id: string } | null } | null;
}

async function classThreeEnglish(page: Page): Promise<Offering> {
    const offerings = (await ok(await call(page, 'GET', '/api/v1/admin/curricula'))) as Offering[];
    const offering = offerings.find((entry) => entry.level.key === 'nctb_class_3' && entry.subject.key === 'english');
    expect(offering, 'the catalog offers Class 3 English').toBeTruthy();

    return offering!;
}

/** A reviewer discards an open Class 3 English version left by an earlier run, with a Bangla reason. */
export async function discardOpenEnglishVersion(page: Page): Promise<void> {
    await signIn(page, REVIEWER_EMAIL, adminPassword());
    const open = (await classThreeEnglish(page)).curriculum?.open_version ?? null;

    if (open !== null) {
        const stale = await ok(await call(page, 'GET', `/api/v1/admin/curriculum-versions/${open.id}`));
        await ok(
            await call(page, 'POST', `/api/v1/admin/curriculum-versions/${open.id}/discard`, {
                version: stale.version,
                reason: 'আগের পরীক্ষার খোলা সংস্করণ বাতিল করা হলো।',
            }),
        );
    }

    expect((await classThreeEnglish(page)).curriculum?.open_version ?? null).toBeNull();
}

export interface P4Concept {
    id: string;
    key: string;
    name: string;
}

export interface P4Curriculum {
    curriculumId: string;
    versionId: string;
    edition: string;
    textbookTitle: string;
    topics: { B: string; C: string };
    concepts: { A: P4Concept; B: P4Concept; C: P4Concept };
}

/**
 * Publishes a new Class 3 English version (author, then reviewer): 40 pages;
 * chapter 1 on pages 10–20 with topic T_B (13–15, introduces B) and T_C
 * (16–20, introduces C); A a Class 2 foundation concept; C requires B and B
 * requires A. The reviewer is signed in afterwards.
 */
export async function publishCurriculum(page: Page, run: string): Promise<P4Curriculum> {
    await discardOpenEnglishVersion(page);
    await signIn(page, AUTHOR_EMAIL, adminPassword());
    const offering = await classThreeEnglish(page);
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
    const edition = `পরীক্ষা-৪-${run}`;
    const textbookTitle = `পরীক্ষামূলক ইংরেজি ${run}`;
    const created = await ok(
        await call(page, 'POST', `/api/v1/admin/curricula/${curriculumId}/versions`, {
            textbook_edition: edition,
            textbook_title: { bn: textbookTitle, en: null },
            section_term: 'chapter',
        }),
    );
    const draft = await ok(await call(page, 'GET', `/api/v1/admin/curriculum-versions/${created.id}`));
    const keys = { A: `p4_a_${run}`, B: `p4_b_${run}`, C: `p4_c_${run}` };
    const none = { bn: null, en: null };
    await ok(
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
                    title: { bn: CHAPTER_TITLE, en: null },
                    topics: [
                        {
                            id: null,
                            page_start: 13,
                            page_end: 15,
                            title: { bn: TOPIC_B_TITLE, en: null },
                            exercises: [],
                            concepts: [{ key: keys.B, relation: 'introduces' }],
                        },
                        {
                            id: null,
                            page_start: 16,
                            page_end: 20,
                            title: { bn: TOPIC_C_TITLE, en: null },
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
                    name: { bn: CONCEPT_NAMES.A, en: null },
                    description: none,
                },
                {
                    key: keys.B,
                    role: 'taught',
                    level_number: null,
                    name: { bn: CONCEPT_NAMES.B, en: null },
                    description: none,
                },
                {
                    key: keys.C,
                    role: 'taught',
                    level_number: null,
                    name: { bn: CONCEPT_NAMES.C, en: null },
                    description: none,
                },
            ],
            prerequisites: [
                { concept: keys.C, requires: keys.B },
                { concept: keys.B, requires: keys.A },
            ],
        }),
    );
    await transition(page, created.id, 'submit', {}, 'curriculum');
    await signIn(page, REVIEWER_EMAIL, adminPassword());
    const published = await transition(page, created.id, 'publish', {}, 'curriculum');
    expect(published.status).toBe('published');

    const topics = (published.chapters as { topics: { id: string; title: { bn: string } }[] }[]).flatMap(
        (chapter) => chapter.topics,
    );
    const topicId = (title: string) => topics.find((topic) => topic.title.bn === title)!.id;
    const concept = (letter: 'A' | 'B' | 'C'): P4Concept => {
        const row = (published.concepts as { learning_concept_id: string; key: string }[]).find(
            (entry) => entry.key === keys[letter],
        );
        expect(row, `concept ${letter} is in the published version`).toBeTruthy();

        return { id: row!.learning_concept_id, key: keys[letter], name: CONCEPT_NAMES[letter] };
    };

    return {
        curriculumId,
        versionId: created.id,
        edition,
        textbookTitle,
        topics: { B: topicId(TOPIC_B_TITLE), C: topicId(TOPIC_C_TITLE) },
        concepts: { A: concept('A'), B: concept('B'), C: concept('C') },
    };
}

/**
 * GETs a content (or curriculum) version and POSTs `…/{action}` with its
 * `version` and any extra fields; returns the version detail.
 */
export async function transition(
    page: Page,
    versionId: string,
    action: string,
    extra: Record<string, unknown> = {},
    kind: 'content' | 'curriculum' = 'content',
) {
    const base = kind === 'content' ? '/api/v1/admin/content-versions' : '/api/v1/admin/curriculum-versions';
    const current = await ok(await call(page, 'GET', `${base}/${versionId}`));

    return ok(await call(page, 'POST', `${base}/${versionId}/${action}`, { version: current.version, ...extra }));
}

// ——— Media and lessons ———

export interface MediaFile {
    name: string;
    bytes: Buffer;
    mime: string;
}

/** The author's `POST /admin/media`; returns the media id. */
export async function uploadMedia(page: Page, file: MediaFile, label: string): Promise<string> {
    const asset = await ok(
        await call(page, 'POST', '/api/v1/admin/media', undefined, {
            file: { name: file.name, mimeType: file.mime, buffer: file.bytes },
            label,
        }),
    );

    return asset.id as string;
}

type Json = Record<string, unknown>;

export function blockInput(type: string, bnBody: Json, settings: Json = {}, image: string | null = null): Json {
    return { id: null, type, settings, image_media_id: image, translations: { bn: bnBody, en: null } };
}

export const paragraph = (text: string): Json => blockInput('paragraph', { spans: [{ text, strong: false }] });
export const heading = (text: string): Json => blockInput('heading', { text });
export const steps = (items: string[]): Json => blockInput('steps', { items });
export const imageBlock = (mediaId: string, alt: string, caption: string | null = null): Json =>
    blockInput('image', { alt, caption }, { decorative: false }, mediaId);
export const example = (problem: string, lines: string[], answer: string): Json =>
    blockInput('example', { problem, steps: lines, answer });

/** A pre-made slide in the document input (§5.1). */
export interface SlideSpec {
    type: 'image' | 'lottie';
    visual: string;
    alt: string;
    hold?: number | null;
    caption?: string | null;
    narration?: string | null;
    transcript?: string | null;
    loop?: boolean;
    stillFrame?: 'first' | 'last' | null;
}

export function slideInput(slide: SlideSpec): Json {
    return {
        id: null,
        type: slide.type,
        hold_seconds: slide.hold ?? null,
        loop: slide.loop ?? false,
        still_frame: slide.type === 'lottie' ? (slide.stillFrame ?? 'last') : null,
        translations: {
            bn: {
                visual_media_id: slide.visual,
                alt: slide.alt,
                caption: slide.caption ?? null,
                transcript: slide.transcript ?? null,
                audio_media_id: slide.narration ?? null,
            },
            en: null,
        },
    };
}

export interface LessonSpec {
    curriculumId: string;
    kind?: 'lesson' | 'refresher';
    anchor: 'topic' | 'concept';
    topicId?: string | null;
    conceptIds: string[];
    title: string;
    /** Block variants: `'default'` for the default list of that variant (below), or explicit blocks. */
    blocks?: Partial<Record<Variant, Json[] | 'default'>>;
    /** Pre-made decks, by variant. */
    slides?: Partial<Record<Variant, SlideSpec[]>>;
    questions?: Json[];
    /** The picture of the default `drawing` block. */
    drawingImage?: string;
    estimatedMinutes?: number | null;
}

/** The default block list of a variant; each satisfies the Phase 3 submit rules. */
function defaultBlocks(variant: Variant, drawingImage?: string): Json[] {
    switch (variant) {
        case 'primary':
            return [paragraph('ইংরেজি বাক্যে প্রথমে কে, তারপর কী করে, তারপর বাকিটা আসে।')];
        case 'simpler_words':
            return [paragraph('বাক্য মানে কয়েকটি শব্দ পরপর বসানো, যাতে একটি কথা বোঝায়।')];
        case 'drawing':
            expect(drawingImage, 'a default drawing block needs a picture').toBeTruthy();

            return [imageBlock(drawingImage!, 'তিনটি রঙিন কার্ডে তিনটি শব্দ পাশাপাশি সাজানো')];
        case 'real_life':
            return [example('দোকানে গিয়ে কী বলবে?', ['I', 'want', 'rice'], 'I want rice.')];
        case 'small_steps':
            return [steps(['প্রথমে কে তা বলি।', 'তারপর কী করে তা বলি।', 'শেষে বাকি শব্দ বসাই।'])];
    }
}

/**
 * The author creates a lesson (POST /admin/contents) and saves its complete
 * document in one PUT with the version of the POST response. Variants not
 * named in `blocks` or `slides` stay empty; without `blocks` a lesson has the
 * default primary paragraph (a refresher: primary only, 3 minutes). Returns
 * the version id. The author must be signed in.
 */
export async function createLesson(page: Page, spec: LessonSpec): Promise<string> {
    const kind = spec.kind ?? 'lesson';
    const title = { bn: spec.title, en: null };
    const detail = await ok(
        await call(page, 'POST', '/api/v1/admin/contents', {
            curriculum_id: spec.curriculumId,
            kind,
            anchor: spec.anchor,
            curriculum_topic_id: spec.anchor === 'topic' ? (spec.topicId ?? null) : null,
            curriculum_exercise_id: null,
            learning_concept_ids: spec.conceptIds,
            title,
        }),
    );
    const blocks = spec.blocks ?? (spec.slides?.primary ? {} : { primary: 'default' as const });
    const variants = Object.fromEntries(
        VARIANTS.map((variant) => {
            const chosen = blocks[variant];

            return [
                variant,
                chosen === undefined ? [] : chosen === 'default' ? defaultBlocks(variant, spec.drawingImage) : chosen,
            ];
        }),
    );
    const slides = Object.fromEntries(
        VARIANTS.map((variant) => [variant, (spec.slides?.[variant] ?? []).map(slideInput)]),
    );
    await ok(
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
            estimated_minutes: spec.estimatedMinutes ?? (kind === 'refresher' ? 3 : null),
            variants,
            check_questions: spec.questions ?? [],
            slides,
        }),
    );

    return detail.id as string;
}

/** The Global Admin switches the `learning` feature of an institute (and stays signed in). */
export async function enableLearning(page: Page, instituteId: string, enabled: boolean): Promise<void> {
    await signIn(page, ADMIN_EMAIL, adminPassword());
    const path = `/api/v1/admin/institutes/${instituteId}/features`;
    const learning = ((await ok(await call(page, 'GET', path))) as { key: string; version: number }[]).find(
        (feature) => feature.key === 'learning',
    );
    expect(learning, 'the institute lists the learning feature').toBeTruthy();
    const updated = (
        (await ok(
            await call(page, 'PUT', `${path}/learning`, {
                enabled,
                version: learning!.version,
                reason: enabled ? 'ই-টু-ই পরীক্ষার জন্য শেখা চালু করা হলো' : 'ই-টু-ই পরীক্ষার জন্য শেখা সাময়িক বন্ধ',
            }),
        )) as { key: string; enabled: boolean }[]
    ).find((feature) => feature.key === 'learning');
    expect(updated?.enabled).toBe(enabled);
}

// ——— Seeded questions and their answers ———

export type SeedQuestion =
    | {
          type: 'choice' | 'blank';
          prompt: string;
          explanation: string;
          options: { text: string; correct?: boolean; feedback?: string }[];
      }
    | { type: 'number'; prompt: string; explanation: string; hint: string; answer: number }
    | {
          type: 'match';
          prompt: string;
          explanation: string;
          hint: string;
          pairs: { left: string; right: string; feedback?: string }[];
      }
    | { type: 'order'; prompt: string; explanation: string; hint: string; items: string[] };

/** The questions of the learner flow's lessons, in position order (§11.3). */
export const SEEDED: { A: SeedQuestion[]; B: SeedQuestion[]; C: SeedQuestion[]; refresherC: SeedQuestion[] } = {
    A: [
        {
            type: 'number',
            prompt: 'ইংরেজি বর্ণমালায় A-এর পরে কয়টি অক্ষর গুনলে D আসে?',
            explanation: 'A-এর পরে B, C, D: তিনটি অক্ষর।',
            hint: 'A থেকে এক এক করে সামনে গুনে দেখো।',
            answer: 3,
        },
        {
            type: 'number',
            prompt: '"CAT" শব্দে কয়টি অক্ষর আছে?',
            explanation: 'C, A, T: তিনটি অক্ষর মিলে CAT।',
            hint: 'প্রতিটি অক্ষরে একবার করে আঙুল রাখো।',
            answer: 3,
        },
    ],
    B: [
        {
            type: 'choice',
            prompt: '"sun" শব্দটির অর্থ কী?',
            explanation: 'sun মানে আকাশের সূর্য।',
            options: [
                { text: 'সূর্য', correct: true },
                { text: 'চাঁদ', feedback: 'চাঁদ রাতে দেখা যায়; এই শব্দটি দিনের আলোর।' },
                { text: 'মেঘ', feedback: 'মেঘ আলো ঢেকে দেয়; এই শব্দটি আলো দেয় এমন কিছুর।' },
            ],
        },
        {
            type: 'choice',
            prompt: '"pen" শব্দটির অর্থ কী?',
            explanation: 'pen দিয়ে আমরা লিখি: কলম।',
            options: [
                { text: 'কলম', correct: true },
                { text: 'বই', feedback: 'বই আমরা পড়ি; এই শব্দটি লেখার জিনিসের।' },
                { text: 'ব্যাগ', feedback: 'ব্যাগে জিনিস রাখি; এই শব্দটি লেখার জিনিসের।' },
            ],
        },
    ],
    C: [
        {
            type: 'choice',
            prompt: '"I eat rice." বাক্যে কে খায়?',
            explanation: 'বাক্যের শুরুতে I মানে আমি: আমি ভাত খাই।',
            options: [
                { text: 'আমি', correct: true },
                { text: 'ভাত', feedback: 'ভাত খাওয়া হয়; বাক্যের শুরুর শব্দটি দেখো।' },
                { text: 'তুমি', feedback: 'এই বাক্যে you নেই; শুরুর শব্দটি আবার পড়ো।' },
            ],
        },
        {
            type: 'match',
            prompt: 'ইংরেজি শব্দের সঙ্গে বাংলা অর্থ মেলাও',
            explanation: 'cat বিড়াল, dog কুকুর, cow গরু।',
            hint: 'প্রতিটি প্রাণীর ডাক মনে করে মেলাও।',
            pairs: [
                { left: 'cat', right: 'বিড়াল' },
                { left: 'dog', right: 'কুকুর', feedback: 'dog ঘেউ ঘেউ করে ডাকে।' },
                { left: 'cow', right: 'গরু' },
            ],
        },
        {
            type: 'blank',
            prompt: 'আমি রোজ একটি ___ পড়ি।',
            explanation: 'পড়া যায় বই; তাই বাক্যটি: আমি রোজ একটি বই পড়ি।',
            options: [
                { text: 'বই', correct: true },
                { text: 'আম', feedback: 'আম খাওয়া যায়, পড়া যায় না।' },
                { text: 'পাখি', feedback: 'পাখি দেখা যায়, পড়া যায় না।' },
            ],
        },
        {
            type: 'order',
            prompt: 'শব্দগুলো সাজিয়ে "I like mango." বাক্যটি বানাও',
            explanation: 'কে (I), কী করে (like), কী (mango): I like mango.',
            hint: 'আগে কে, তারপর কী করে, শেষে কী।',
            items: ['I', 'like', 'mango'],
        },
        {
            type: 'number',
            prompt: '"I like mango." বাক্যে কয়টি শব্দ আছে?',
            explanation: 'I, like, mango: তিনটি শব্দ।',
            hint: 'প্রতিটি ফাঁকের পরে নতুন শব্দ শুরু হয়।',
            answer: 3,
        },
        {
            type: 'choice',
            prompt: '"She runs." বাক্যে কী করা হচ্ছে?',
            explanation: 'runs মানে দৌড়ায়: সে দৌড়ায়।',
            options: [
                { text: 'দৌড়ানো', correct: true },
                { text: 'ঘুমানো', feedback: 'ঘুমানোর জন্য sleeps লাগে; শেষ শব্দটি দেখো।' },
                { text: 'খাওয়া', feedback: 'খাওয়ার জন্য eats লাগে; শেষ শব্দটি দেখো।' },
            ],
        },
    ],
    refresherC: [
        {
            type: 'choice',
            prompt: '"We play." বাক্যে কারা খেলে?',
            explanation: 'We মানে আমরা: আমরা খেলি।',
            options: [
                { text: 'আমরা', correct: true },
                { text: 'তারা', feedback: 'তারা হলে they লাগে; শুরুর শব্দটি দেখো।' },
            ],
        },
    ],
};

function answerOf(question: SeedQuestion): string | number | readonly string[] {
    switch (question.type) {
        case 'choice':
        case 'blank':
            return question.options.find((option) => option.correct)!.text;
        case 'number':
            return question.answer;
        case 'match':
            return question.pairs.map((pair) => pair.right);
        case 'order':
            return question.items;
    }
}

/** From each seeded question's Bangla prompt to its correct option or tile, number, item order, or right texts in left order. */
export const ANSWERS: ReadonlyMap<string, string | number | readonly string[]> = new Map(
    Object.values(SEEDED)
        .flat()
        .map((question) => [question.prompt, answerOf(question)]),
);

/** The seeded feedback of an option or tile, or the hint of a number, match or order question. */
export function feedbackFor(prompt: string, chosen?: string): string | null {
    const question = Object.values(SEEDED)
        .flat()
        .find((entry) => entry.prompt === prompt);

    if (question === undefined) {
        return null;
    }

    if ('options' in question) {
        return question.options.find((option) => option.text === chosen)?.feedback ?? null;
    }

    return question.hint;
}

/** A seeded question as a `CheckQuestionInput` tagged with the concept. */
export function questionInput(question: SeedQuestion, conceptId: string): Json {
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
            };
        case 'match':
            return {
                ...base,
                translations: texts(question.hint),
                options: [],
                items: question.pairs.map((pair) => ({
                    id: null,
                    translations: {
                        bn: { text: pair.left, match_text: pair.right, feedback: pair.feedback ?? null },
                        en: null,
                    },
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

/** The check question on screen (one at a time). */
export function currentQuestion(page: Page): Locator {
    return page.getByTestId('check-question');
}

/** The seeded prompt of the question on screen, read from its legend. */
export async function currentPrompt(page: Page): Promise<string> {
    const legend = ((await currentQuestion(page).locator('legend').first().textContent()) ?? '')
        .replace(/\s+/g, ' ')
        .trim();
    const found = [...ANSWERS.keys()].find((prompt) => {
        if (!prompt.includes('___')) {
            return legend === prompt;
        }

        const [before, after] = prompt.split('___') as [string, string];

        return legend.startsWith(before.trim()) && legend.endsWith(after.trim());
    });
    expect(found, `a seeded question with the legend "${legend}"`).toBeTruthy();

    return found!;
}

/** Sets an order game to the given item texts with the "earlier" buttons. */
async function arrange(game: Locator, target: readonly string[]): Promise<void> {
    const cards = game.getByTestId('order-card');

    for (let position = 0; position < target.length; position++) {
        const texts = (await cards.locator('.learn-order__text').allTextContents()).map((text) => text.trim());
        let index = texts.indexOf(target[position]!);
        expect(index, `the order card "${target[position]}"`).toBeGreaterThanOrEqual(position);

        while (index > position) {
            await cards.nth(index).locator('[data-move="earlier"]').click();
            index -= 1;
            await expect(cards.nth(index).locator('.learn-order__text')).toHaveText(target[position]!);
        }
    }
}

export interface PlayOptions {
    /** Press the submit button (default true). */
    submit?: boolean;
    /** For a wrong choice or blank: the wrong option to take (default: the first wrong one on screen). */
    wrong?: string;
}

/**
 * Plays the question on screen by label: the correct option or tile, the
 * number (typed in Bengali digits), the pairs or the order from ANSWERS, or
 * a wrong answer of the same kind. Returns what was chosen.
 */
export async function answerByLabel(
    page: Page,
    prompt: string,
    mode: 'right' | 'wrong',
    options: PlayOptions = {},
): Promise<string | number | string[]> {
    const question = currentQuestion(page);
    const type = await question.getAttribute('data-type');
    const answer = ANSWERS.get(prompt);
    expect(answer, `the seeded answer of "${prompt}"`).toBeDefined();
    let chosen: string | number | string[];

    switch (type) {
        case 'choice':
        case 'blank': {
            const game = question.getByTestId(`game-${type}`);
            const texts = (await game.locator('.learn-tile__text').allTextContents()).map((text) => text.trim());
            chosen = mode === 'right' ? (answer as string) : (options.wrong ?? texts.find((text) => text !== answer)!);
            expect(texts).toContain(chosen);
            await game.getByRole('radio', { name: chosen, exact: true }).check();
            break;
        }
        case 'number': {
            chosen = mode === 'right' ? (answer as number) : (answer as number) + 2;
            await question.getByTestId('game-number').getByRole('textbox').fill(bn(chosen));
            break;
        }
        case 'match': {
            const rights = answer as readonly string[];
            // A wrong answer is a rotation: every left item gets another pair's right text.
            chosen = mode === 'right' ? [...rights] : rights.map((_, index) => rights[(index + 1) % rights.length]!);
            const groups = question.locator('fieldset.learn-match__group');
            await expect(groups).toHaveCount(rights.length);

            for (const [index, text] of chosen.entries()) {
                await groups.nth(index).getByRole('radio', { name: text, exact: true }).check();
            }
            break;
        }
        case 'order': {
            const items = answer as readonly string[];
            chosen = mode === 'right' ? [...items] : [...items].reverse();
            await arrange(question.getByTestId('game-order'), chosen);
            break;
        }
        default:
            throw new Error(`unknown question type ${type}`);
    }

    if (options.submit ?? true) {
        await question.getByTestId('check-submit').click();
    }

    return chosen;
}

// ——— The answer-leak predicate (§11.3) ———

type Segment = string | number;

/** The start index of `pattern` as a suffix of `path`, where '*' matches an array index; -1 when it does not match. */
function suffix(path: Segment[], pattern: readonly string[]): number {
    if (path.length < pattern.length) {
        return -1;
    }

    const start = path.length - pattern.length;

    return pattern.every((part, offset) =>
        part === '*' ? typeof path[start + offset] === 'number' : path[start + offset] === part,
    )
        ? start
        : -1;
}

const REVIEW_ONLY: Record<string, readonly string[]> = {
    is_correct: ['review', '*', 'options', '*', 'is_correct'],
    correct_number: ['review', '*', 'correct_number'],
    correct_items: ['review', '*', 'correct_items'],
    explanation: ['review', '*', 'explanation'],
};
const FEEDBACK_AT: readonly (readonly string[])[] = [
    ['question', 'answer', 'feedback'],
    ['round', 'questions', '*', 'answer', 'feedback'],
    ['review', '*', 'correct_items', '*', 'feedback'],
];
const NEVER = new Set(['number_answer', 'hint', 'option_id', 'item_id']);
const KEY_TEXT_ONLY: readonly (readonly string[])[] = ['round', 'question'].flatMap((owner) => {
    const lead = owner === 'round' ? ['round', 'questions', '*'] : ['question'];

    return [
        [...lead, 'options', '*'],
        [...lead, 'items', '*'],
        [...lead, 'pairs', 'left', '*'],
        [...lead, 'pairs', 'right', '*'],
    ];
});

const isObject = (value: unknown): value is Record<string, unknown> =>
    typeof value === 'object' && value !== null && !Array.isArray(value);

/**
 * Every place in a learner or guardian JSON body where an answer could leak,
 * by exact property names on exact paths (never a suffix or substring of a
 * name, so `correct_items` is never mistaken for `items`).
 */
export function leakViolations(json: unknown): string[] {
    const out: string[] = [];
    const nodes: unknown[] = [json];
    const path: Segment[] = [];
    const where = () => `$.${path.join('.')}`;

    const visit = (value: unknown): void => {
        if (Array.isArray(value)) {
            value.forEach((item, index) => {
                path.push(index);
                nodes.push(item);
                visit(item);
                nodes.pop();
                path.pop();
            });

            return;
        }

        if (!isObject(value)) {
            return;
        }

        if (KEY_TEXT_ONLY.some((pattern) => suffix(path, pattern) >= 0)) {
            const keys = Object.keys(value).sort();

            if (keys.join(',') !== 'key,text') {
                out.push(`${where()} has the keys ${keys.join(', ')} (only key and text are allowed)`);
            }
        }

        if (value.kind === 'probe' && Array.isArray(value.review) && value.review.length > 0) {
            out.push(`${where()}: a probe run carries a review`);
        }

        for (const [key, child] of Object.entries(value)) {
            path.push(key);
            nodes.push(child);

            if (NEVER.has(key)) {
                out.push(`${where()} must never appear`);
            }

            if (key in REVIEW_ONLY) {
                const start = suffix(path, REVIEW_ONLY[key]!);
                const owner = start >= 0 ? nodes[start] : null;

                if (
                    !isObject(owner) ||
                    owner.status !== 'completed' ||
                    (owner.kind !== 'lesson' && owner.kind !== 'review' && owner.kind !== 'practice')
                ) {
                    out.push(`${where()} outside the review of a completed lesson, review or practice run`);
                }
            }

            if (key === 'feedback' && !FEEDBACK_AT.some((pattern) => suffix(path, pattern) >= 0)) {
                out.push(`${where()}: feedback outside an answered question or the review`);
            }

            if (key === 'match_text' && suffix(path, ['review', '*', 'correct_items', '*', 'match_text']) < 0) {
                out.push(`${where()}: match_text outside the review`);
            }

            if (key === 'document_sha256' && suffix(path, ['lesson', 'document_sha256']) >= 0 && child !== null) {
                out.push(`${where()} is not null`);
            }

            visit(child);
            nodes.pop();
            path.pop();
        }
    };

    visit(json);

    return out;
}

export function assertNoLeak(json: unknown, label = 'a learner response'): void {
    expect(leakViolations(json), `answer leaks in ${label}`).toEqual([]);
}

const LEARNER_JSON =
    /\/api\/v1\/(institutes\/[0-9A-Za-z]{26}\/learning(?:[/?]|$)|guardian\/children\/[0-9A-Za-z]{26}\/learning(?:\?|$))/;

/**
 * Applies the leak predicate to every learner and guardian JSON response the
 * page receives (media streams excluded). `settle()` waits for the bodies and
 * returns the violations and how many bodies were checked.
 */
export function watchLearnerResponses(page: Page): {
    settle: () => Promise<{ checked: number; violations: string[] }>;
} {
    const pending: Promise<string[] | null>[] = [];

    page.on('response', (response) => {
        const url = response.url();

        if (!LEARNER_JSON.test(url) || /\/media\//.test(url)) {
            return;
        }

        if (!(response.headers()['content-type'] ?? '').includes('application/json')) {
            return;
        }

        pending.push(
            response
                .json()
                .then((json) => leakViolations(json).map((violation) => `${url}: ${violation}`))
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

// ——— Bundles and requests (§10.9) ———

interface ManifestEntry {
    file: string;
    src?: string;
    isEntry?: boolean;
    isDynamicEntry?: boolean;
    imports?: string[];
    dynamicImports?: string[];
    css?: string[];
    assets?: string[];
}

function manifest(): Record<string, ManifestEntry> {
    return JSON.parse(readFileSync('public/build/manifest.json', 'utf8')) as Record<string, ManifestEntry>;
}

/** The emitted files of pdf.js (its chunk and its worker), as served under /build/. */
export function pdfjsFiles(): string[] {
    return Object.entries(manifest())
        .filter(([key]) => key.includes('pdfjs-dist') || key.includes('pdf.worker'))
        .flatMap(([, entry]) => [entry.file, ...(entry.assets ?? [])])
        .map((file) => `/build/${file}`);
}

/** The emitted chunks of the PowerPoint importer (pptxDeck.ts, the renderer and html-to-image), as served under /build/. */
export function pptxFiles(): string[] {
    return Object.entries(manifest())
        .filter(
            ([key]) =>
                key === 'resources/js/components/authoring/slides/pptxDeck.ts' ||
                key.startsWith('node_modules/@aiden0z/pptx-renderer/') ||
                key.startsWith('node_modules/html-to-image/'),
        )
        .map(([, entry]) => `/build/${entry.file}`);
}

/**
 * Everything the one-button PowerPoint upload (O-16) loads only when a file is chosen, as served under /build/:
 * the chunks of pptxFiles() plus the scene converter and the picture uploader (resources/js/components/authoring/
 * slides/scene/convert.ts and upload.ts, both dynamic entries). None may be requested by a page that has not been
 * given a .pptx, nor by any student page.
 */
export function sceneImporterFiles(): string[] {
    const converter = Object.entries(manifest())
        .filter(([key]) => key.startsWith('resources/js/components/authoring/slides/scene/'))
        .map(([, entry]) => `/build/${entry.file}`);

    expect(converter.length, 'the build has the scene converter and uploader chunks').toBeGreaterThanOrEqual(2);

    return [...new Set([...pptxFiles(), ...converter])];
}

/** The emitted lottie-web chunk, as served under /build/. */
export function lottieFile(): string {
    const entry = Object.entries(manifest()).find(([key]) => key.startsWith('node_modules/lottie-web/'));
    expect(entry, 'the build has a lottie-web chunk').toBeTruthy();

    return `/build/${entry![1].file}`;
}

/** Manifest keys that belong to the Studio's PowerPoint importer only (O-10). */
const STUDIO_ONLY_KEYS = [
    'node_modules/@aiden0z/pptx-renderer/',
    'node_modules/html-to-image/',
    'node_modules/echarts/',
    'node_modules/zrender/',
    'node_modules/jszip/',
    'node_modules/mtx-decompressor/',
    'resources/js/components/authoring/slides/pptxDeck.ts',
    // The scene converter and its picture uploader (O-16), which load the renderer.
    'resources/js/components/authoring/slides/scene/',
];

/** Messages only these packages' code contains: the renderer, jszip, mtx-decompressor, html-to-image, echarts. */
const STUDIO_ONLY_SIGNATURES = [
    'PPTX zip limit exceeded',
    'Corrupted zip',
    'MTX data too small',
    'Error inlining remote css file',
    'echarts',
];

/**
 * Walks every chunk reachable from the student pages through imports,
 * dynamic imports, CSS and assets: pdf.js and its worker are never
 * reachable, and the lottie chunk is a dynamic entry reached only through a
 * dynamic import, with no `eval(` or `new Function` in its emitted file. The
 * application entry is the shell every page already has loaded; its dynamic
 * imports are the lazy pages of every area, so only its static imports are
 * followed.
 *
 * The PowerPoint importer's packages (O-10) are Studio-only: no manifest key
 * of `@aiden0z/pptx-renderer`, `html-to-image`, echarts, zrender, jszip or
 * mtx-decompressor, nor `pptxDeck.ts`, is reachable, both package entries
 * are dynamic entries, and no reachable emitted script contains one of their
 * own messages (which would show their code bundled into a shared chunk).
 */
export function assertBundleIsolation(): void {
    const chunks = manifest();
    const roots = Object.keys(chunks).filter((key) => /^resources\/js\/pages\/student\/[^/]+\.vue$/.test(key));
    expect(roots.length, 'the student pages are in the build').toBeGreaterThanOrEqual(8);

    const seen = new Set<string>();
    const files = new Set<string>();
    const lottieEdges: string[] = [];
    const queue = [...roots];

    while (queue.length > 0) {
        const key = queue.shift()!;

        if (seen.has(key)) {
            continue;
        }

        seen.add(key);
        const entry = chunks[key];
        expect(entry, `the manifest entry ${key}`).toBeTruthy();
        files.add(entry!.file);
        (entry!.css ?? []).forEach((file) => files.add(file));
        (entry!.assets ?? []).forEach((file) => files.add(file));

        for (const next of entry!.imports ?? []) {
            if (next.startsWith('node_modules/lottie-web/')) {
                lottieEdges.push(`imports from ${key}`);
            }

            queue.push(next);
        }

        if (!entry!.isEntry) {
            for (const next of entry!.dynamicImports ?? []) {
                if (next.startsWith('node_modules/lottie-web/')) {
                    lottieEdges.push('dynamicImports');
                }

                queue.push(next);
            }
        }
    }

    const reachable = [...seen, ...files];
    expect(
        reachable.filter((name) => name.includes('pdfjs-dist') || name.includes('pdf.worker')),
        'no pdf.js chunk or worker is reachable from a student page',
    ).toEqual([]);

    const studioOnly = STUDIO_ONLY_KEYS.flatMap((prefix) => [...seen].filter((key) => key.startsWith(prefix)));
    expect(studioOnly, 'no PowerPoint importer chunk is reachable from a student page').toEqual([]);

    for (const prefix of ['node_modules/@aiden0z/pptx-renderer/', 'node_modules/html-to-image/']) {
        const entry = Object.entries(chunks).find(([key]) => key.startsWith(prefix));
        expect(entry, `the build has a chunk for ${prefix}`).toBeTruthy();
        expect(entry![1].isDynamicEntry, `${prefix} is loaded only through import()`).toBe(true);
        expect(files.has(entry![1].file), `${prefix} is not reachable from a student page`).toBe(false);
    }

    const bundled = [...files]
        .filter((file) => file.endsWith('.js'))
        .flatMap((file) => {
            const code = readFileSync(`public/build/${file}`, 'utf8');

            return STUDIO_ONLY_SIGNATURES.filter((signature) => code.includes(signature)).map(
                (signature) => `${file}: ${signature}`,
            );
        });
    expect(bundled, 'no student-reachable script contains the PowerPoint importer packages').toEqual([]);

    const lottieKey = Object.keys(chunks).find((key) => key.startsWith('node_modules/lottie-web/'));
    expect(lottieKey, 'the lottie chunk exists').toBeTruthy();
    expect(chunks[lottieKey!]!.isDynamicEntry).toBe(true);
    expect(seen.has(lottieKey!), 'the lottie chunk is reachable from the student pages').toBe(true);
    expect(lottieEdges.length).toBeGreaterThan(0);
    expect(
        lottieEdges.every((edge) => edge === 'dynamicImports'),
        `lottie edges: ${lottieEdges.join('; ')}`,
    ).toBe(true);

    const code = readFileSync(`public/build/${chunks[lottieKey!]!.file}`, 'utf8');
    expect(code.includes('eval('), 'the lottie chunk has no eval(').toBe(false);
    expect(code.includes('new Function'), 'the lottie chunk has no new Function').toBe(false);
}

export interface RecordedRequest {
    url: string;
    method: string;
    resourceType: string;
    contentType: string | null;
    body: Buffer | null;
    /** The flow step during which it was sent (set through `mark`). */
    step: string;
}

let currentStep = 'start';

/** Names the current flow step in the request logs (for "first requested at step 13"). */
export function markStep(step: string): void {
    currentStep = step;
}

/**
 * A log of every request of the page's context, filled from
 * `page.context().on('request')`, which also sees worker scripts.
 */
export function recordRequests(page: Page): RecordedRequest[] {
    const log: RecordedRequest[] = [];

    page.context().on('request', (request) => {
        const headers = request.headers();
        log.push({
            url: request.url(),
            method: request.method(),
            resourceType: request.resourceType(),
            contentType: headers['content-type'] ?? null,
            body: request.postDataBuffer(),
            step: currentStep,
        });
    });

    return log;
}

/** A form part the page sent: its type and first bytes and, for a file, its name, size and SHA-256 (hex). */
export interface SentPart {
    name: string;
    type: string | null;
    head: number[] | null;
    fileName: string | null;
    size: number | null;
    sha256: string | null;
}

/** What the page itself sent with fetch(): each request's form parts or body start. */
export interface SentBody {
    url: string;
    method: string;
    contentType: string | null;
    parts: SentPart[];
    bodyHead: number[] | null;
}

/**
 * Chromium leaves Blob parts out of a request's post data, so a multipart
 * upload's file bytes never reach the request log. This init script wraps
 * the page's fetch() (the SPA's only transport) and records, as each request
 * is sent, the type and first five bytes of every form part (and of a
 * file part its name, size and SHA-256, so a test can tell the exact bytes
 * sent), or the first bytes of any other body. `readSentBodies` returns the
 * record.
 */
export async function watchSentBodies(page: Page): Promise<void> {
    await page.addInitScript(() => {
        type Entry = {
            url: string;
            method: string;
            contentType: string | null;
            parts: {
                name: string;
                type: string | null;
                head: number[] | null;
                fileName: string | null;
                size: number | null;
                sha256: string | null;
            }[];
            bodyHead: number[] | null;
        };
        const log: Entry[] = [];
        const head = (blob: Blob, into: (bytes: number[]) => void) =>
            void blob
                .slice(0, 5)
                .arrayBuffer()
                .then((buffer) => into(Array.from(new Uint8Array(buffer))));
        const digest = (blob: Blob, into: (hex: string) => void) =>
            void blob
                .arrayBuffer()
                .then((buffer) => crypto.subtle.digest('SHA-256', buffer))
                .then((hash) =>
                    into(
                        Array.from(new Uint8Array(hash))
                            .map((byte) => byte.toString(16).padStart(2, '0'))
                            .join(''),
                    ),
                );
        (window as unknown as { __vthSent: Entry[] }).__vthSent = log;
        const original = window.fetch.bind(window);

        window.fetch = (input: RequestInfo | URL, init?: RequestInit) => {
            try {
                const url = typeof input === 'string' ? input : input instanceof URL ? input.href : input.url;
                const entry: Entry = {
                    url: new URL(url, location.href).href,
                    method: (init?.method ?? (input instanceof Request ? input.method : 'GET')).toUpperCase(),
                    contentType: new Headers(init?.headers).get('content-type'),
                    parts: [],
                    bodyHead: null,
                };
                const body = init?.body;

                if (body instanceof FormData) {
                    for (const [name, value] of body.entries()) {
                        if (value instanceof Blob) {
                            const part = {
                                name,
                                type: value.type,
                                head: null as number[] | null,
                                fileName: value instanceof File ? value.name : null,
                                size: value.size,
                                sha256: null as string | null,
                            };
                            entry.parts.push(part);
                            head(value, (bytes) => (part.head = bytes));
                            digest(value, (hex) => (part.sha256 = hex));
                        } else {
                            entry.parts.push({
                                name,
                                type: null,
                                head: null,
                                fileName: null,
                                size: null,
                                sha256: null,
                            });
                        }
                    }
                } else if (body instanceof Blob) {
                    head(body, (bytes) => (entry.bodyHead = bytes));
                } else if (body instanceof ArrayBuffer || ArrayBuffer.isView(body)) {
                    const view =
                        body instanceof ArrayBuffer
                            ? new Uint8Array(body)
                            : new Uint8Array(body.buffer, body.byteOffset, body.byteLength);
                    entry.bodyHead = Array.from(view.subarray(0, 5));
                } else if (typeof body === 'string') {
                    entry.bodyHead = Array.from(new TextEncoder().encode(body.slice(0, 5)));
                }

                log.push(entry);
            } catch {
                // Recording never changes what the page sends.
            }

            return original(input, init);
        };
    });
}

export async function readSentBodies(page: Page): Promise<SentBody[]> {
    return page.evaluate(() => (window as unknown as { __vthSent?: SentBody[] }).__vthSent ?? []);
}
