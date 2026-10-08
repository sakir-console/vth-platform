import { randomInt, randomUUID } from 'node:crypto';
import { existsSync, mkdirSync, readFileSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';

import { expect, type Page } from '@playwright/test';

import {
    ADMIN_EMAIL,
    adminPassword,
    call,
    createInstructor,
    createStudent,
    type LoginMode,
    PDF,
} from '../../support/full-stack';
import {
    bn,
    example,
    heading,
    imageBlock,
    ok,
    paragraph,
    questionInput,
    type SeedQuestion,
    slideInput,
    type SlideSpec,
    steps,
    transition,
    uploadMedia,
    type Variant,
    VARIANTS,
} from '../../support/learning';
import { silentMp3 } from '../../support/media';
import {
    answerAttemptByText,
    BANK_QUESTIONS,
    LESSON_A_QUESTIONS,
    lessonBQuestions,
    learningHistory,
    MISCONCEPTIONS,
    type P5Curriculum,
    type P5Question,
    p5QuestionInput,
    PRACTICE_QUESTIONS,
    rightText,
    wrongText,
} from '../../support/mistakes';

/**
 * The example world of the user manual, built through the real API on
 * vth_platform_test only (the candidate server of playwright.config.ts):
 * one primary school with a Class 3 of fifteen children, two teachers,
 * guardians, applications in every state, the Class 3 Bangla curriculum
 * with lessons, slides, check questions, mistakes and a question bank, a
 * learning history written by the guarded testing command, class checks on
 * phones and on paper, and a two-person content team. Names are invented,
 * realistic Bangladeshi names; phone numbers are random but realistic (no
 * screenshot shows one) and EIINs are invented, so runs never collide. Passwords are example pass phrases that
 * never appear on screen.
 *
 * The world is saved (with the accounts' session cookies, which avoids the
 * sign-in limit) in storage/playwright/help/world.json, gitignored.
 */
export const WORLD_PATH = resolve('storage/playwright/help/world.json');

export const PASSWORDS = {
    staff: 'madhumati staff pass phrase',
    learner: 'madhumati learner pass phrase',
    content: 'vth content team pass phrase',
} as const;

/** Every password of the world: none may appear in a screenshot. */
export function secrets(): string[] {
    return [...Object.values(PASSWORDS), adminPassword()];
}

type Cookies = Awaited<ReturnType<ReturnType<Page['context']>['cookies']>>;
type Json = Record<string, unknown>;

export interface Account {
    name: string;
    identifier: string;
    password: string;
    mode: LoginMode;
}

export interface Child {
    name: string;
    roll: number;
    section: 'ক' | 'খ';
    username: string;
    userId: string;
    membershipId: string;
    enrollmentId: string;
    /** Signed in once and set the learner password. */
    active: boolean;
}

export interface World {
    createdAt: string;
    admin: Account;
    author: Account;
    reviewer: Account;
    head: Account;
    teacher: Account;
    teacher2: Account;
    applicantTeacher: Account;
    guardian: Account;
    guardian2: Account;
    guardian3: Account;
    institute: { id: string; eiin: string; name: string; nameEn: string; applicationId: string };
    pending: { padmaApplicationId: string; padmaEiin: string; jamunaApplicationId: string };
    /** A school the Global Admin has just approved: its head has not completed setup yet. */
    surma: { id: string; head: Account };
    session: { id: string; classId: string; sections: { ka: string; kha: string } };
    subjects: { bangla: string; english: string; math: string };
    assignments: { banglaKa: string; mathKa: string; englishKa: string; banglaKha: string };
    children: Child[];
    guardianChild: { id: string; name: string };
    approvedApplicationId: string;
    pendingApplicationIds: string[];
    curriculum: {
        banglaId: string;
        banglaVersionId: string;
        englishVersionId: string;
        mathVersionId: string;
        topics: { B: string; C: string; D: string };
        concepts: { A: string; B: string; C: string; D: string };
        misconceptions: { M1: string; M2: string; M3: string };
    };
    content: {
        lessonA: string;
        lessonB: string;
        lessonC: string;
        lessonD: string;
        practice: string;
        questionSet: string;
        questionSetVersion: string;
        reviewVersion: string;
        draftVersion: string;
    };
    media: string[];
    checks: { inApp: string; paper: string; draft: string };
    /** The example child's run of lesson C, started by the student screens. */
    runC?: string;
    sessions: Record<string, Cookies>;
}

// ——— Names ———

export const INSTITUTE = { bn: 'মধুমতি আদর্শ প্রাথমিক বিদ্যালয়', en: 'Madhumati Adarsha Primary School' };
export const PADMA = { bn: 'পদ্মা কিন্ডারগার্টেন', en: 'Padma Kindergarten' };
export const JAMUNA = { bn: 'যমুনা সরকারি প্রাথমিক বিদ্যালয়', en: 'Jamuna Government Primary School' };
export const SURMA = { bn: 'সুরমা সরকারি প্রাথমিক বিদ্যালয়', en: 'Surma Government Primary School' };

export const PEOPLE = {
    head: 'সেলিনা আক্তার',
    teacher: 'তানভীর হাসান',
    teacher2: 'শাহানা পারভীন',
    applicantTeacher: 'মাহফুজা খানম',
    guardian: 'রাশেদা বেগম',
    guardian2: 'নুসরাত জাহান',
    guardian3: 'জাকির হোসেন',
    author: 'সাবরিনা ইয়াসমিন',
    reviewer: 'কামরুল ইসলাম',
    padmaHead: 'রফিকুল ইসলাম',
    jamunaHead: 'শাহনাজ বেগম',
    /** Only typed into forms that are never sent. */
    newGuardian: 'শামীমা নাসরিন',
    newTeacher: 'শামীম আহমেদ',
    surmaHead: 'আনোয়ার হোসেন',
} as const;

/** Section ক (twelve) and section খ (three); the first is the example child of most screens. */
export const CHILDREN_KA = [
    'আয়েশা সিদ্দিকা',
    'রাফি হাসান',
    'মিম আক্তার',
    'সাকিব হোসেন',
    'তাসনিম জাহান',
    'আরিফ রহমান',
    'নাদিয়া ইসলাম',
    'ইমরান হোসেন',
    'সুমাইয়া খাতুন',
    'রিয়াদ মাহমুদ',
    'জান্নাতুল ফেরদৌস',
    'তাহসিন আহমেদ',
] as const;
export const CHILDREN_KHA = ['ফারহান কবির', 'লামিয়া আক্তার', 'সাদিয়া সুলতানা'] as const;
/** The index of the child whose learning is steady (roll 9 of section ক). */
export const CALM_CHILD = 8;
export const APPLIED_CHILDREN = { approved: 'ফাহিম মাহমুদ', second: 'আরিয়ান হোসেন', third: 'তাহমিদ হোসেন' } as const;

export const TITLES = {
    lessonA: 'বর্ণমালা মনে করি',
    lessonB: 'ক্ষ আর ক্ত চিনি',
    lessonC: 'যুক্তবর্ণে শব্দ পড়ি',
    lessonD: 'ছড়ার ছন্দে পড়ি',
    practice: 'ক্ষ আর ক্ত আলাদা করি',
    questionSet: 'ক্ষ আর ক্ত: প্রশ্নের ভান্ডার',
    review: 'যুক্তবর্ণ দিয়ে বাক্য পড়ি',
    draft: 'যুক্তবর্ণের খেলা',
    inAppCheck: 'যুক্তবর্ণের ছোট যাচাই',
    paperCheck: 'যুক্তবর্ণের কাগজের যাচাই',
    draftCheck: 'ক্ষ আর ক্ত: সাপ্তাহিক যাচাই',
} as const;

/**
 * A realistic Bangladeshi mobile number, random per run. It could be a real
 * person's number, so the capture masks every mobile number on screen and
 * the forms it fills show the app's own placeholder 017xxxxxxxx instead.
 */
export function mobile(): string {
    const prefixes = ['013', '014', '015', '016', '017', '018', '019'];

    return `${prefixes[randomInt(prefixes.length)]}${String(randomInt(100_000_000)).padStart(8, '0')}`;
}

/**
 * An invented six-digit EIIN, random per run. It starts with 9, away from
 * the EIINs real schools hold (issued numbers start lower); it still looks
 * real, so the capture blanks every EIIN on screen (••••••).
 */
export function eiin(): string {
    return String(900_000 + randomInt(100_000));
}

/** Today in Asia/Dhaka, or a later or earlier day, as YYYY-MM-DD. */
export function dhakaDate(daysAhead = 0): string {
    return new Intl.DateTimeFormat('en-CA', { timeZone: 'Asia/Dhaka' }).format(
        new Date(Date.now() + daysAhead * 86_400_000),
    );
}

// ——— Saving the world and the sessions ———

let current: World | null = null;
const sessions = new Map<string, Cookies>();

export function loadWorld(): World {
    if (current === null) {
        expect(existsSync(WORLD_PATH), 'the example world was prepared (first test)').toBe(true);
        current = JSON.parse(readFileSync(WORLD_PATH, 'utf8')) as World;

        for (const [identifier, cookies] of Object.entries(current.sessions ?? {})) {
            sessions.set(identifier, cookies);
        }
    }

    return current;
}

export function saveWorld(world: World): void {
    world.sessions = Object.fromEntries(sessions);
    mkdirSync(dirname(WORLD_PATH), { recursive: true });
    writeFileSync(WORLD_PATH, `${JSON.stringify(world, null, 2)}\n`);
    current = world;
}

function persistSessions(): void {
    if (current !== null) {
        saveWorld(current);
    }
}

async function remember(page: Page, identifier: string): Promise<void> {
    sessions.set(identifier, await page.context().cookies());
    persistSessions();
}

async function restore(page: Page, identifier: string): Promise<boolean> {
    // A request still in flight from the open page could switch the account back, so the page is left first.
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

/** Signs in through the API, waiting out the sign-in limit when it is reached. */
async function apiSignIn(page: Page, identifier: string, password: string, mode: LoginMode): Promise<void> {
    for (let attempt = 0; attempt < 8; attempt++) {
        await page.goto('about:blank');
        await page.context().clearCookies();
        const response = await call(page, 'POST', '/api/v1/auth/session', {
            identifier,
            password,
            login_mode: mode,
        });

        if (response.status() === 204) {
            return;
        }

        expect(response.status(), `sign-in as ${mode} answered ${response.status()}`).toBe(429);
        const wait = Number(response.headers()['retry-after'] ?? 30);
        await new Promise((done) => setTimeout(done, (Math.min(wait, 90) + 1) * 1000));
    }

    throw new Error('the sign-in limit did not clear');
}

/** Signs in as the account (reusing its session) or, for `null`, signs out. */
export async function as(page: Page, account: Account | null): Promise<void> {
    if (account === null) {
        await page.goto('about:blank');
        await page.context().clearCookies();

        return;
    }

    if (!(await restore(page, account.identifier))) {
        await apiSignIn(page, account.identifier, account.password, account.mode);
        await remember(page, account.identifier);
    }
}

/** A first sign-in with a temporary password, then the forced change to the world's password. */
async function firstSignIn(page: Page, account: Account, temporary: string): Promise<void> {
    await apiSignIn(page, account.identifier, temporary, account.mode);
    await ok(
        await call(page, 'PUT', '/api/v1/me/password', {
            current_password: temporary,
            password: account.password,
            password_confirmation: account.password,
        }),
    );
    await remember(page, account.identifier);
}

// ——— Pictures for slides ———

interface SlidePicture {
    big: string;
    word: string;
    line: string;
    background: string;
    accent: string;
}

/** A 960 × 540 slide picture drawn on a canvas in the app's own Bangla font. */
async function slidePicture(page: Page, picture: SlidePicture): Promise<Buffer> {
    const dataUrl = await page.evaluate(async (spec) => {
        await document.fonts.load('700 200px "Hind Siliguri"', spec.big + spec.word);
        await document.fonts.load('500 48px "Hind Siliguri"', spec.line);
        const canvas = document.createElement('canvas');
        canvas.width = 960;
        canvas.height = 540;
        const context = canvas.getContext('2d')!;
        context.fillStyle = spec.background;
        context.fillRect(0, 0, 960, 540);
        context.fillStyle = 'rgba(255, 255, 255, 0.9)';
        context.beginPath();
        context.roundRect(60, 70, 360, 400, 36);
        context.fill();
        context.fillStyle = spec.accent;
        context.textAlign = 'center';
        context.textBaseline = 'middle';
        context.font = '700 200px "Hind Siliguri"';
        context.fillText(spec.big, 240, 280);
        // The word and the line below it fit the space right of the card (470 px).
        const fit = (text: string, weight: number, size: number) => {
            let px = size;
            context.font = `${weight} ${px}px "Hind Siliguri"`;

            while (context.measureText(text).width > 470 && px > 24) {
                px -= 4;
                context.font = `${weight} ${px}px "Hind Siliguri"`;
            }
        };
        context.fillStyle = '#1d2330';
        fit(spec.word, 700, 96);
        context.fillText(spec.word, 690, 230);
        context.fillStyle = '#3b4252';
        fit(spec.line, 500, 46);
        context.fillText(spec.line, 690, 360);

        return canvas.toDataURL('image/png');
    }, picture);

    return Buffer.from(dataUrl.slice('data:image/png;base64,'.length), 'base64');
}

async function uploadPicture(page: Page, picture: SlidePicture, file: string, label: string): Promise<string> {
    return uploadMedia(page, { name: file, bytes: await slidePicture(page, picture), mime: 'image/png' }, label);
}

// ——— Curriculum ———

const KEYS = {
    A: 'bangla3_borno_chena',
    B: 'bangla3_juktoborno_chena',
    C: 'bangla3_juktoborno_shobdo',
    D: 'bangla3_chhora_pora',
    M1: 'bangla3_kkho_kto_gulano',
    M2: 'bangla3_juktoborno_venge_pora',
    M3: 'bangla3_juktoborno_matra',
} as const;

const TOPIC_TITLES = {
    B: { bn: 'ক্ষ আর ক্ত', en: 'ক্ষ and ক্ত' },
    C: { bn: 'যুক্তবর্ণে শব্দ পড়ি', en: 'Reading words with conjunct letters' },
    D: { bn: 'ছড়ার ছন্দ', en: 'The rhythm of rhymes' },
} as const;

const MISCONCEPTIONS_EN = {
    M1: {
        title: 'Mixes up ‘ক্ত’ and ‘ক্ষ’',
        learner: 'Telling ক্ষ and ক্ত apart',
        teacherTip: 'Write ‘ক্ষ’ and ‘ক্ত’ side by side on the board and trace the shape of each with a finger.',
        guardianTip: 'At home, read the words ‘পক্ষী’ and ‘রক্ত’ together.',
    },
    M2: {
        title: 'Reads a conjunct as separate letters',
        learner: 'Reading a conjunct as one sound',
        teacherTip: 'Show the letters of a conjunct on separate cards, then join them again.',
        guardianTip: 'Ask your child to read words with conjuncts slowly, as one sound.',
    },
    M3: {
        title: 'Drops part of a word with a conjunct',
        learner: 'Reading the whole word',
        teacherTip: 'Ask the child to keep a finger on the word and read it from start to end.',
        guardianTip: 'Ask your child to read short words with a finger under them.',
    },
} as const;

interface Offering {
    level: { id: string; key: string };
    subject: { id: string; key: string };
    curriculum: { id: string; open_version: { id: string } | null } | null;
}

async function offering(page: Page, subject: 'bangla' | 'english' | 'mathematics'): Promise<Offering> {
    const offerings = (await ok(await call(page, 'GET', '/api/v1/admin/curricula'))) as Offering[];
    const found = offerings.find((entry) => entry.level.key === 'nctb_class_3' && entry.subject.key === subject);
    expect(found, `the catalog offers Class 3 ${subject}`).toBeTruthy();

    return found!;
}

/** The reviewer discards an open version of the subject (a draft left by another run), so a new one can start. */
async function discardOpen(page: Page, world: World, subject: 'bangla' | 'english' | 'mathematics'): Promise<void> {
    await as(page, world.reviewer);
    const open = (await offering(page, subject)).curriculum?.open_version ?? null;

    if (open !== null) {
        await transition(
            page,
            open.id,
            'discard',
            { reason: 'নতুন সংস্করণ শুরু করার আগে পুরোনো খসড়া বাতিল করা হলো।' },
            'curriculum',
        );
    }
}

/** The author starts a new version of the subject's curriculum and saves its document; returns the saved detail. */
async function draftCurriculum(
    page: Page,
    world: World,
    subject: 'bangla' | 'english' | 'mathematics',
    document: Json & { textbook_edition: string; textbook_title: { bn: string; en: string | null } },
): Promise<any> {
    await discardOpen(page, world, subject);
    await as(page, world.author);
    const found = await offering(page, subject);
    const curriculumId =
        found.curriculum?.id ??
        (
            await ok(
                await call(page, 'POST', '/api/v1/admin/curricula', {
                    academic_level_id: found.level.id,
                    subject_id: found.subject.id,
                }),
            )
        ).id;
    const created = await ok(
        await call(page, 'POST', `/api/v1/admin/curricula/${curriculumId}/versions`, {
            textbook_edition: document.textbook_edition,
            textbook_title: document.textbook_title,
            section_term: 'chapter',
        }),
    );
    const draft = await ok(await call(page, 'GET', `/api/v1/admin/curriculum-versions/${created.id}`));

    return {
        curriculumId,
        ...(await ok(
            await call(page, 'PUT', `/api/v1/admin/curriculum-versions/${created.id}/document`, {
                version: draft.version,
                section_term: 'chapter',
                ...document,
            }),
        )),
    };
}

const none = { bn: null, en: null };

function banglaDocument(): Json & { textbook_edition: string; textbook_title: { bn: string; en: string } } {
    return {
        textbook_edition: '২০২৬ সংস্করণ',
        textbook_title: { bn: 'আমার বাংলা বই', en: 'Amar Bangla Boi' },
        page_count: 96,
        chapters: [
            {
                id: null,
                number: 1,
                page_start: 10,
                page_end: 20,
                title: { bn: 'যুক্তবর্ণ চিনি', en: 'Conjunct letters' },
                topics: [
                    {
                        id: null,
                        page_start: 13,
                        page_end: 15,
                        title: TOPIC_TITLES.B,
                        exercises: [{ id: null, page_number: 15, label: 'অনুশীলনী ১' }],
                        concepts: [{ key: KEYS.B, relation: 'introduces' }],
                    },
                    {
                        id: null,
                        page_start: 16,
                        page_end: 20,
                        title: TOPIC_TITLES.C,
                        exercises: [],
                        concepts: [{ key: KEYS.C, relation: 'introduces' }],
                    },
                ],
            },
            {
                id: null,
                number: 2,
                page_start: 21,
                page_end: 30,
                title: { bn: 'ছড়া পড়ি', en: 'Reading rhymes' },
                topics: [
                    {
                        id: null,
                        page_start: 22,
                        page_end: 26,
                        title: TOPIC_TITLES.D,
                        exercises: [],
                        concepts: [{ key: KEYS.D, relation: 'introduces' }],
                    },
                ],
            },
        ],
        concepts: [
            {
                key: KEYS.A,
                role: 'foundation',
                level_number: 2,
                name: { bn: 'বর্ণ চেনা', en: 'Recognising letters' },
                description: none,
            },
            {
                key: KEYS.B,
                role: 'taught',
                level_number: null,
                name: { bn: 'যুক্তবর্ণ চেনা', en: 'Recognising conjunct letters' },
                description: none,
            },
            {
                key: KEYS.C,
                role: 'taught',
                level_number: null,
                name: { bn: 'যুক্তবর্ণে শব্দ পড়া', en: 'Reading words with conjuncts' },
                description: none,
            },
            {
                key: KEYS.D,
                role: 'taught',
                level_number: null,
                name: { bn: 'ছড়া পড়ে বোঝা', en: 'Reading and understanding rhymes' },
                description: none,
            },
        ],
        prerequisites: [
            { concept: KEYS.C, requires: KEYS.B },
            { concept: KEYS.B, requires: KEYS.A },
            { concept: KEYS.D, requires: KEYS.A },
        ],
        misconceptions: (['M1', 'M2', 'M3'] as const).map((letter) => ({
            key: KEYS[letter],
            concept: KEYS[MISCONCEPTIONS[letter].concept],
            title: { bn: MISCONCEPTIONS[letter].title, en: MISCONCEPTIONS_EN[letter].title },
            learner_title: { bn: MISCONCEPTIONS[letter].learner, en: MISCONCEPTIONS_EN[letter].learner },
            teacher_tip: { bn: MISCONCEPTIONS[letter].teacherTip, en: MISCONCEPTIONS_EN[letter].teacherTip },
            guardian_tip: { bn: MISCONCEPTIONS[letter].guardianTip, en: MISCONCEPTIONS_EN[letter].guardianTip },
        })),
    };
}

function englishDocument(): Json & { textbook_edition: string; textbook_title: { bn: string; en: string } } {
    return {
        textbook_edition: '২০২৬ সংস্করণ',
        textbook_title: { bn: 'English For Today', en: 'English For Today' },
        page_count: 80,
        chapters: [
            {
                id: null,
                number: 1,
                page_start: 1,
                page_end: 12,
                title: { bn: 'শুভেচ্ছা বিনিময়', en: 'Greetings' },
                topics: [
                    {
                        id: null,
                        page_start: 2,
                        page_end: 6,
                        title: { bn: 'হ্যালো বলি', en: 'Saying hello' },
                        exercises: [],
                        concepts: [{ key: 'english3_greetings', relation: 'introduces' }],
                    },
                    {
                        id: null,
                        page_start: 7,
                        page_end: 12,
                        title: { bn: 'নিজের পরিচয় দিই', en: 'Introducing myself' },
                        exercises: [],
                        concepts: [{ key: 'english3_introductions', relation: 'introduces' }],
                    },
                ],
            },
        ],
        concepts: [
            {
                key: 'english3_greetings',
                role: 'taught',
                level_number: null,
                name: { bn: 'শুভেচ্ছা জানানো', en: 'Greeting people' },
                description: none,
            },
            {
                key: 'english3_introductions',
                role: 'taught',
                level_number: null,
                name: { bn: 'নিজের পরিচয় দেওয়া', en: 'Introducing yourself' },
                description: none,
            },
        ],
        prerequisites: [{ concept: 'english3_introductions', requires: 'english3_greetings' }],
        misconceptions: [],
    };
}

function mathDocument(): Json & { textbook_edition: string; textbook_title: { bn: string; en: string } } {
    return {
        textbook_edition: '২০২৬ সংস্করণ',
        textbook_title: { bn: 'প্রাথমিক গণিত', en: 'Primary Mathematics' },
        page_count: 120,
        chapters: [
            {
                id: null,
                number: 1,
                page_start: 1,
                page_end: 18,
                title: { bn: 'সংখ্যা', en: 'Numbers' },
                topics: [
                    {
                        id: null,
                        page_start: 2,
                        page_end: 9,
                        title: { bn: 'হাজার পর্যন্ত সংখ্যা', en: 'Numbers up to a thousand' },
                        exercises: [{ id: null, page_number: 9, label: 'অনুশীলনী ১' }],
                        concepts: [{ key: 'math3_numbers_1000', relation: 'introduces' }],
                    },
                    {
                        id: null,
                        page_start: 10,
                        page_end: 18,
                        title: { bn: 'স্থানীয় মান', en: 'Place value' },
                        exercises: [],
                        concepts: [{ key: 'math3_place_value', relation: 'introduces' }],
                    },
                ],
            },
            {
                id: null,
                number: 2,
                page_start: 19,
                page_end: 34,
                title: { bn: 'যোগ', en: 'Addition' },
                topics: [
                    {
                        id: null,
                        page_start: 20,
                        page_end: 27,
                        title: { bn: 'হাতে রেখে যোগ', en: 'Adding with carrying' },
                        exercises: [],
                        concepts: [{ key: 'math3_carry_addition', relation: 'introduces' }],
                    },
                ],
            },
        ],
        concepts: [
            {
                key: 'math3_counting_100',
                role: 'foundation',
                level_number: 2,
                name: { bn: '১০০ পর্যন্ত গোনা', en: 'Counting to 100' },
                description: none,
            },
            {
                key: 'math3_numbers_1000',
                role: 'taught',
                level_number: null,
                name: { bn: 'হাজার পর্যন্ত সংখ্যা পড়া ও লেখা', en: 'Reading and writing numbers to 1000' },
                description: none,
            },
            {
                key: 'math3_place_value',
                role: 'taught',
                level_number: null,
                name: { bn: 'স্থানীয় মান বোঝা', en: 'Understanding place value' },
                description: none,
            },
            {
                key: 'math3_carry_addition',
                role: 'taught',
                level_number: null,
                name: { bn: 'হাতে রেখে যোগ করা', en: 'Adding with carrying' },
                description: none,
            },
        ],
        prerequisites: [
            { concept: 'math3_numbers_1000', requires: 'math3_counting_100' },
            { concept: 'math3_place_value', requires: 'math3_numbers_1000' },
            { concept: 'math3_carry_addition', requires: 'math3_place_value' },
        ],
        misconceptions: [],
    };
}

// ——— Content ———

interface ContentInput {
    kind: 'lesson' | 'practice' | 'question_set';
    anchor: 'topic' | 'concept';
    topicId?: string | null;
    conceptIds: string[];
    title: string;
    summary?: string | null;
    pages?: [number, number] | null;
    minutes?: number | null;
    variants?: Partial<Record<Variant, Json[]>>;
    slides?: Partial<Record<Variant, SlideSpec[]>>;
    questions: Json[];
    practiceTarget?: string | null;
}

/** The author (signed in) creates a content and saves its whole document; returns the version detail. */
async function createContent(page: Page, curriculumId: string, input: ContentInput): Promise<any> {
    const title = { bn: input.title, en: null };
    const detail = await ok(
        await call(page, 'POST', '/api/v1/admin/contents', {
            curriculum_id: curriculumId,
            kind: input.kind,
            anchor: input.anchor,
            curriculum_topic_id: input.anchor === 'topic' ? (input.topicId ?? null) : null,
            curriculum_exercise_id: null,
            learning_concept_ids: input.conceptIds,
            title,
        }),
    );

    return ok(
        await call(page, 'PUT', `/api/v1/admin/content-versions/${detail.id}/document`, {
            version: detail.version,
            title,
            summary: { bn: input.summary ?? null, en: null },
            curriculum_topic_id: detail.topic?.id ?? null,
            curriculum_exercise_id: null,
            learning_concept_ids: (detail.concepts as { learning_concept_id: string }[]).map(
                (concept) => concept.learning_concept_id,
            ),
            page_start: input.pages?.[0] ?? null,
            page_end: input.pages?.[1] ?? null,
            estimated_minutes: input.minutes ?? null,
            variants: Object.fromEntries(VARIANTS.map((variant) => [variant, input.variants?.[variant] ?? []])),
            check_questions: input.questions,
            slides: Object.fromEntries(
                VARIANTS.map((variant) => [variant, (input.slides?.[variant] ?? []).map(slideInput)]),
            ),
            ...(input.kind === 'practice'
                ? { practice_target: input.practiceTarget ? { learning_misconception_id: input.practiceTarget } : null }
                : {}),
        }),
    );
}

async function submit(page: Page, world: World, versionId: string): Promise<void> {
    await as(page, world.author);
    expect((await transition(page, versionId, 'submit')).status).toBe('in_review');
}

async function publish(page: Page, world: World, versionId: string): Promise<string> {
    await submit(page, world, versionId);
    await as(page, world.reviewer);
    const published = await transition(page, versionId, 'publish');
    expect(published.status).toBe('published');

    return published.content_id as string;
}

/** The questions of lesson C: a choice, a match, a number, a blank, an order and another choice. */
const LESSON_C_QUESTIONS: SeedQuestion[] = [
    {
        type: 'choice',
        prompt: 'কোন শব্দে ‘স্ত’ আছে?',
        explanation: '‘রাস্তা’ শব্দে ‘স’ আর ‘ত’ মিলে ‘স্ত’ হয়েছে।',
        options: [
            { text: 'রাস্তা', correct: true },
            { text: 'রক্ত', feedback: '‘রক্ত’ শব্দে আছে ‘ক্ত’; ‘স্ত’ দেখতে অন্যরকম।' },
            { text: 'কলম', feedback: '‘কলম’ শব্দে কোনো যুক্তবর্ণ নেই।' },
        ],
    },
    {
        type: 'match',
        prompt: 'যুক্তবর্ণের সঙ্গে শব্দ মেলাও',
        explanation: 'পক্ষী শব্দে ক্ষ, রক্ত শব্দে ক্ত, রাস্তা শব্দে স্ত।',
        hint: 'প্রতিটি শব্দের মাঝের যুক্তবর্ণটি দেখো।',
        pairs: [
            { left: 'ক্ষ', right: 'পক্ষী' },
            { left: 'ক্ত', right: 'রক্ত', feedback: '‘রক্ত’ শব্দে ‘ক’ আর ‘ত’ মিলেছে।' },
            { left: 'স্ত', right: 'রাস্তা' },
        ],
    },
    {
        type: 'number',
        prompt: '‘রাস্তা’, ‘পক্ষী’, ‘কলম’ — কয়টি শব্দে যুক্তবর্ণ আছে?',
        explanation: '‘রাস্তা’ আর ‘পক্ষী’ শব্দে যুক্তবর্ণ আছে, ‘কলম’ শব্দে নেই: দুটি।',
        hint: 'প্রতিটি শব্দ ধীরে ধীরে পড়ে দেখো।',
        answer: 2,
    },
    {
        type: 'blank',
        prompt: 'গাছের ডালে একটি ___ বসে আছে।',
        explanation: 'ডালে পক্ষী, মানে পাখি, বসে থাকে।',
        options: [
            { text: 'পক্ষী', correct: true },
            { text: 'রাস্তা', feedback: 'রাস্তা ডালে বসে না।' },
            { text: 'কলম', feedback: 'কলম নিজে ডালে বসতে পারে না।' },
        ],
    },
    {
        type: 'order',
        prompt: 'অংশগুলো সাজিয়ে ‘বিদ্যালয়’ শব্দটি বানাও',
        explanation: 'বি, দ্যা, লয়: বিদ্যালয়।',
        hint: 'শব্দটি ধীরে ধীরে বলে দেখো।',
        items: ['বি', 'দ্যা', 'লয়'],
    },
    {
        type: 'choice',
        prompt: '‘শিক্ষক’ শব্দে কোন যুক্তবর্ণ আছে?',
        explanation: '‘শিক্ষক’ শব্দে আছে ‘ক্ষ’।',
        options: [
            { text: 'ক্ষ', correct: true },
            { text: 'ক্ত', feedback: '‘ক্ত’ আর ‘ক্ষ’ দেখতে আলাদা।' },
            { text: 'স্ত', feedback: '‘স্ত’ এই শব্দে নেই।' },
        ],
    },
];

const LESSON_D_QUESTIONS: SeedQuestion[] = [
    {
        type: 'choice',
        prompt: 'ছড়া পড়ার সময় কী মেনে পড়ি?',
        explanation: 'ছড়া ছন্দ মেনে, তাল রেখে পড়তে হয়।',
        options: [
            { text: 'ছন্দ', correct: true },
            { text: 'যোগফল', feedback: 'যোগফল গণিতের কথা; ছড়ায় ছন্দ থাকে।' },
            { text: 'মানচিত্র', feedback: 'মানচিত্র দেশ দেখায়; ছড়ায় ছন্দ থাকে।' },
        ],
    },
    {
        type: 'choice',
        prompt: '‘চাঁদ’ শব্দের সঙ্গে কোন শব্দের মিল আছে?',
        explanation: '‘চাঁদ’ আর ‘ফাঁদ’ শব্দের শেষে একই ধ্বনি।',
        options: [
            { text: 'ফাঁদ', correct: true },
            { text: 'নদী', feedback: '‘নদী’ শব্দের শেষের ধ্বনি আলাদা।' },
            { text: 'বই', feedback: '‘বই’ শব্দের শেষের ধ্বনি আলাদা।' },
        ],
    },
];

const REVIEW_QUESTIONS: SeedQuestion[] = [
    {
        type: 'choice',
        // Not the lesson's worked example (‘পক্ষী ডালে বসে।’): a check question never copies one.
        prompt: '‘ছোট্ট পাখি গান গায়।’ বাক্যে কোন শব্দে যুক্তবর্ণ আছে?',
        explanation: '‘ছোট্ট’ শব্দে ‘ট্ট’ আছে।',
        options: [
            { text: 'ছোট্ট', correct: true },
            { text: 'পাখি', feedback: '‘পাখি’ শব্দে কোনো যুক্তবর্ণ নেই।' },
            { text: 'গান', feedback: '‘গান’ শব্দে কোনো যুক্তবর্ণ নেই।' },
        ],
    },
    {
        type: 'order',
        prompt: 'শব্দগুলো সাজিয়ে বাক্য বানাও',
        explanation: 'আমরা, রাস্তা, পার হই: আমরা রাস্তা পার হই।',
        hint: 'আগে কে, তারপর কী, শেষে কী করে।',
        items: ['আমরা', 'রাস্তা', 'পার হই'],
    },
    {
        type: 'number',
        prompt: '‘শিক্ষক রাস্তা পার হন।’ বাক্যে কয়টি শব্দে যুক্তবর্ণ আছে?',
        explanation: '‘শিক্ষক’ আর ‘রাস্তা’: দুটি শব্দে।',
        hint: 'প্রতিটি শব্দ আলাদা করে দেখো।',
        answer: 2,
    },
];

const DRAFT_QUESTIONS: P5Question[] = [
    {
        type: 'choice',
        prompt: 'কোন শব্দে ‘ন্ত’ আছে?',
        explanation: '‘শান্ত’ শব্দে ‘ন’ আর ‘ত’ মিলে ‘ন্ত’ হয়েছে।',
        options: [
            { text: 'শান্ত', correct: true },
            { text: 'রক্ত', feedback: '‘রক্ত’ শব্দে আছে ‘ক্ত’।', misconception: 'M1' },
            { text: 'কলম', feedback: '‘কলম’ শব্দে কোনো যুক্তবর্ণ নেই।' },
        ],
    },
    {
        type: 'number',
        prompt: '‘শান্ত’, ‘কম্বল’, ‘বই’ — কয়টি শব্দে যুক্তবর্ণ আছে?',
        explanation: '‘শান্ত’ আর ‘কম্বল’ শব্দে যুক্তবর্ণ আছে: দুটি।',
        hint: 'প্রতিটি শব্দের মাঝখানটা ভালো করে দেখো।',
        answer: 2,
    },
];

// ——— Building the world ———

interface InstituteInput {
    head: Account;
    name: { bn: string; en: string };
    type: string;
    eiin: string;
    address: string;
    division: string;
    district: string;
    upazila: string;
    designation: string;
}

/** A head registers the institute (signed in by the registration), adds the recognition letter and submits. */
async function registerInstitute(page: Page, input: InstituteInput): Promise<string> {
    await as(page, null);
    const registered = await ok(
        await call(page, 'POST', '/api/v1/institute-applications/registrations', {
            display_name: input.head.name,
            phone: input.head.identifier,
            password: input.head.password,
            password_confirmation: input.head.password,
            institute_name: input.name.bn,
            institute_name_en: input.name.en,
            institute_type: input.type,
            has_eiin: true,
            eiin: input.eiin,
            address_line: input.address,
            division: input.division,
            district: input.district,
            upazila: input.upazila,
            contact_phone: mobile(),
            head_name: input.head.name,
            head_designation: input.designation,
        }),
    );
    await remember(page, input.head.identifier);
    const applicationId = registered.application.id as string;
    await ok(
        await call(page, 'POST', `/api/v1/institute-applications/${applicationId}/documents`, undefined, {
            file: { name: 'recognition-letter.pdf', mimeType: 'application/pdf', buffer: Buffer.from(PDF) },
        }),
    );
    const draft = await ok(await call(page, 'GET', `/api/v1/institute-applications/${applicationId}`));
    await ok(
        await call(page, 'POST', `/api/v1/institute-applications/${applicationId}/submit`, {
            version: draft.version,
            declaration_accepted: true,
        }),
    );

    return applicationId;
}

/** The Global Admin creates a content staff account; it signs in once and sets the world's password. */
async function contentStaff(page: Page, world: World, account: Account, role: string): Promise<void> {
    await as(page, world.admin);
    const created = await call(page, 'POST', '/api/v1/admin/content-staff', {
        current_password: world.admin.password,
        display_name: account.name,
        email: account.identifier,
        roles: [role],
        locale: 'bn',
    });

    if (created.ok()) {
        await firstSignIn(page, account, (await created.json()).data.credentials.temporary_password);

        return;
    }

    // An earlier run created this account: it signs in with the world's password.
    await as(page, account);
}

/** The Global Admin switches a feature of the example school on or off. */
export async function enableFeature(page: Page, world: World, key: string, enabled: boolean, reason: string) {
    await as(page, world.admin);
    const path = `/api/v1/admin/institutes/${world.institute.id}/features`;
    const feature = (
        (await ok(await call(page, 'GET', path))) as { key: string; version: number; enabled: boolean }[]
    ).find((entry) => entry.key === key);
    expect(feature, `the institute lists the ${key} feature`).toBeTruthy();

    if (feature!.enabled === enabled) {
        return;
    }

    await ok(await call(page, 'PUT', `${path}/${key}`, { enabled, version: feature!.version, reason }));
}

function account(name: string, identifier: string, password: string, mode: LoginMode): Account {
    return { name, identifier, password, mode };
}

/**
 * Builds the whole example world through the API and saves it. Takes a few
 * minutes; every write first reads its record's `version`.
 */
export async function buildWorld(page: Page): Promise<World> {
    sessions.clear();
    const world = {
        createdAt: new Date().toISOString(),
        admin: account('Global Admin', ADMIN_EMAIL, adminPassword(), 'phone_or_email'),
        author: account(PEOPLE.author, 'sabrina.yasmin@vth.example', PASSWORDS.content, 'phone_or_email'),
        reviewer: account(PEOPLE.reviewer, 'kamrul.islam@vth.example', PASSWORDS.content, 'phone_or_email'),
        head: account(PEOPLE.head, mobile(), PASSWORDS.staff, 'phone_or_email'),
        teacher: account(PEOPLE.teacher, mobile(), PASSWORDS.staff, 'phone_or_email'),
        teacher2: account(PEOPLE.teacher2, mobile(), PASSWORDS.staff, 'phone_or_email'),
        applicantTeacher: account(PEOPLE.applicantTeacher, mobile(), PASSWORDS.staff, 'phone_or_email'),
        guardian: account(PEOPLE.guardian, mobile(), PASSWORDS.learner, 'phone'),
        guardian2: account(PEOPLE.guardian2, mobile(), PASSWORDS.learner, 'phone'),
        guardian3: account(PEOPLE.guardian3, mobile(), PASSWORDS.learner, 'phone'),
        sessions: {},
    } as unknown as World;
    current = world;

    // The content team.
    await contentStaff(page, world, world.author, 'content_author');
    await contentStaff(page, world, world.reviewer, 'content_reviewer');

    // The Class 3 Bangla curriculum, published.
    const banglaDraft = await draftCurriculum(page, world, 'bangla', banglaDocument());
    await as(page, world.author);
    expect((await transition(page, banglaDraft.id, 'submit', {}, 'curriculum')).status).toBe('in_review');
    await as(page, world.reviewer);
    const bangla = await transition(page, banglaDraft.id, 'publish', {}, 'curriculum');
    expect(bangla.status).toBe('published');
    const topics = (bangla.chapters as { topics: { id: string; title: { bn: string } }[] }[]).flatMap(
        (chapter) => chapter.topics,
    );
    const topicId = (title: string) => topics.find((topic) => topic.title.bn === title)!.id;
    const conceptId = (key: string) =>
        (bangla.concepts as { learning_concept_id: string; key: string }[]).find((entry) => entry.key === key)!
            .learning_concept_id;
    const misconceptionId = (key: string) =>
        (bangla.misconceptions as { learning_misconception_id: string; key: string }[]).find(
            (entry) => entry.key === key,
        )!.learning_misconception_id;
    world.curriculum = {
        banglaId: banglaDraft.curriculumId,
        banglaVersionId: banglaDraft.id,
        englishVersionId: '',
        mathVersionId: '',
        topics: { B: topicId(TOPIC_TITLES.B.bn), C: topicId(TOPIC_TITLES.C.bn), D: topicId(TOPIC_TITLES.D.bn) },
        concepts: { A: conceptId(KEYS.A), B: conceptId(KEYS.B), C: conceptId(KEYS.C), D: conceptId(KEYS.D) },
        misconceptions: { M1: misconceptionId(KEYS.M1), M2: misconceptionId(KEYS.M2), M3: misconceptionId(KEYS.M3) },
    };
    const linkedCurriculum = { misconceptions: world.curriculum.misconceptions } as unknown as P5Curriculum;
    const { concepts, topics: topicIds } = world.curriculum;
    const curriculumId = world.curriculum.banglaId;

    // Pictures and a narration in the media library.
    await as(page, world.author);
    await page.goto('/staff/login');
    const pictures = {
        ksha: await uploadPicture(
            page,
            { big: 'ক্ষ', word: 'পক্ষী', line: 'ক + ষ = ক্ষ', background: '#dff3ea', accent: '#0b7a53' },
            'ksha-pokkhi.png',
            'ক্ষ — পক্ষী',
        ),
        kta: await uploadPicture(
            page,
            { big: 'ক্ত', word: 'রক্ত', line: 'ক + ত = ক্ত', background: '#fde8e4', accent: '#b4321f' },
            'kta-rokto.png',
            'ক্ত — রক্ত',
        ),
        sta: await uploadPicture(
            page,
            { big: 'স্ত', word: 'রাস্তা', line: 'স + ত = স্ত', background: '#e5edfb', accent: '#1f4fa8' },
            'sta-rasta.png',
            'স্ত — রাস্তা',
        ),
        sentence1: await uploadPicture(
            page,
            {
                big: 'ক্ষ',
                word: 'পক্ষী ডালে বসে।',
                line: 'বাক্যে যুক্তবর্ণ খুঁজি',
                background: '#fff4d6',
                accent: '#9a6a00',
            },
            'sentence-pokkhi.png',
            'বাক্য — পক্ষী ডালে বসে',
        ),
        sentence2: await uploadPicture(
            page,
            {
                big: 'স্ত',
                word: 'রাস্তা পার হই।',
                line: 'বাক্যে যুক্তবর্ণ খুঁজি',
                background: '#efe6fb',
                accent: '#6b3fa8',
            },
            'sentence-rasta.png',
            'বাক্য — রাস্তা পার হই',
        ),
        chha: await uploadPicture(
            page,
            { big: 'চ্ছ', word: 'ইচ্ছা', line: 'চ + ছ = চ্ছ', background: '#e3f4f7', accent: '#0f6b7a' },
            'chchha-ichchha.png',
            'চ্ছ — ইচ্ছা',
        ),
    };
    const narration = await uploadMedia(
        page,
        { name: 'pokkhi-narration.mp3', bytes: silentMp3(40), mime: 'audio/mpeg' },
        'পক্ষী শব্দের বর্ণনা',
    );
    world.media = [...Object.values(pictures), narration];

    // Lessons, a practice set and a question set, published by the reviewer.
    await as(page, world.author);
    const lessonA = await createContent(page, curriculumId, {
        kind: 'lesson',
        anchor: 'concept',
        conceptIds: [concepts.A],
        title: TITLES.lessonA,
        summary: 'স্বরবর্ণ আর ব্যঞ্জনবর্ণ আবার মনে করি।',
        minutes: 5,
        variants: {
            primary: [
                paragraph('বাংলা বর্ণমালায় স্বরবর্ণ আর ব্যঞ্জনবর্ণ আছে।'),
                paragraph('অ, আ, ই — এগুলো স্বরবর্ণ। ক, খ, গ — এগুলো ব্যঞ্জনবর্ণ।'),
            ],
        },
        questions: LESSON_A_QUESTIONS.map((question) => p5QuestionInput(question, concepts.A, linkedCurriculum)),
    });
    const lessonB = await createContent(page, curriculumId, {
        kind: 'lesson',
        anchor: 'topic',
        topicId: topicIds.B,
        conceptIds: [concepts.B],
        title: TITLES.lessonB,
        summary: '‘ক্ষ’ আর ‘ক্ত’ দেখতে কাছাকাছি; দুটি আলাদা করে চিনি।',
        pages: [13, 15],
        minutes: 10,
        variants: {
            primary: [
                heading('দুটি বর্ণ জুড়ে যুক্তবর্ণ'),
                paragraph('দুটি বর্ণ জুড়ে লিখলে যুক্তবর্ণ হয়: ‘ক’ আর ‘ষ’ মিলে ‘ক্ষ’, ‘ক’ আর ‘ত’ মিলে ‘ক্ত’।'),
                example('‘পক্ষী’ শব্দে কোন যুক্তবর্ণ?', ['প', 'ক্ষ', 'ী'], '‘ক্ষ’'),
            ],
            simpler_words: [
                paragraph('‘ক্ষ’ লিখতে ‘ক’-এর সঙ্গে ‘ষ’ জোড়া লাগে।'),
                paragraph('‘ক্ত’ লিখতে ‘ক’-এর সঙ্গে ‘ত’ জোড়া লাগে।'),
            ],
        },
        questions: lessonBQuestions(true).map((question) => p5QuestionInput(question, concepts.B, linkedCurriculum)),
    });
    const lessonC = await createContent(page, curriculumId, {
        kind: 'lesson',
        anchor: 'topic',
        topicId: topicIds.C,
        conceptIds: [concepts.C],
        title: TITLES.lessonC,
        summary: 'ছবির স্লাইডে যুক্তবর্ণের শব্দ দেখি আর পড়ি।',
        pages: [16, 18],
        minutes: 10,
        slides: {
            primary: [
                {
                    type: 'image',
                    visual: pictures.ksha,
                    alt: 'বড় করে লেখা ‘ক্ষ’, পাশে ‘পক্ষী’ শব্দ আর ক + ষ = ক্ষ',
                    caption: 'পক্ষী — এখানে ‘ক্ষ’',
                    narration,
                    transcript: 'এটি ‘ক্ষ’। ‘ক’ আর ‘ষ’ মিলে ‘ক্ষ’। পক্ষী শব্দে ‘ক্ষ’ আছে।',
                    hold: 8,
                },
                {
                    type: 'image',
                    visual: pictures.kta,
                    alt: 'বড় করে লেখা ‘ক্ত’, পাশে ‘রক্ত’ শব্দ আর ক + ত = ক্ত',
                    caption: 'রক্ত — এখানে ‘ক্ত’',
                    hold: 6,
                },
                {
                    type: 'image',
                    visual: pictures.sta,
                    alt: 'বড় করে লেখা ‘স্ত’, পাশে ‘রাস্তা’ শব্দ আর স + ত = স্ত',
                    caption: 'রাস্তা — এখানে ‘স্ত’',
                    hold: 6,
                },
            ],
        },
        variants: {
            simpler_words: [
                heading('যুক্তবর্ণ কী?'),
                paragraph('দুটি বর্ণ একসাথে জুড়ে লিখলে যুক্তবর্ণ হয়।'),
                paragraph('পক্ষী শব্দে ‘ক’ আর ‘ষ’ জুড়ে ‘ক্ষ’ হয়েছে।'),
            ],
            real_life: [example('রাস্তার পাশে সাইনবোর্ডে কী লেখা?', ['রা', 'স্তা'], 'রাস্তা')],
            small_steps: [steps(['শব্দটি ধীরে পড়ো।', 'যুক্তবর্ণটি খুঁজে বের করো।', 'কোন দুটি বর্ণ জুড়েছে বলো।'])],
        },
        questions: LESSON_C_QUESTIONS.map((question) => questionInput(question, concepts.C)),
    });
    const lessonD = await createContent(page, curriculumId, {
        kind: 'lesson',
        anchor: 'topic',
        topicId: topicIds.D,
        conceptIds: [concepts.D],
        title: TITLES.lessonD,
        summary: 'তাল রেখে ছড়া পড়ি আর মিলের শব্দ খুঁজি।',
        pages: [22, 24],
        minutes: 8,
        variants: {
            primary: [
                paragraph('ছড়া পড়ার সময় তাল রেখে পড়ি। প্রতিটি লাইনের শেষে মিলের শব্দ থাকে।'),
                steps(['ছড়াটি একবার চুপচাপ পড়ো।', 'এবার জোরে, তাল রেখে পড়ো।', 'মিলের শব্দগুলো খুঁজে বের করো।']),
            ],
        },
        questions: LESSON_D_QUESTIONS.map((question) => questionInput(question, concepts.D)),
    });
    const practice = await createContent(page, curriculumId, {
        kind: 'practice',
        anchor: 'concept',
        conceptIds: [concepts.B],
        title: TITLES.practice,
        minutes: 5,
        variants: {
            primary: [
                paragraph('‘ক্ষ’ হয় ‘ক’ আর ‘ষ’ মিলে; ‘ক্ত’ হয় ‘ক’ আর ‘ত’ মিলে।'),
                steps(['শব্দটি ধীরে পড়ো।', 'যুক্তবর্ণটি খুঁজে বের করো।', 'কোন দুটি বর্ণ মিলেছে বলো।']),
            ],
        },
        questions: PRACTICE_QUESTIONS.map((question) => p5QuestionInput(question, concepts.B, linkedCurriculum)),
        practiceTarget: world.curriculum.misconceptions.M1,
    });
    const questionSet = await createContent(page, curriculumId, {
        kind: 'question_set',
        anchor: 'topic',
        topicId: topicIds.B,
        conceptIds: [concepts.B],
        title: TITLES.questionSet,
        questions: BANK_QUESTIONS.map((question) => p5QuestionInput(question, concepts.B, linkedCurriculum)),
    });
    const contentIds = {
        lessonA: await publish(page, world, lessonA.id),
        lessonB: await publish(page, world, lessonB.id),
        lessonC: await publish(page, world, lessonC.id),
        lessonD: await publish(page, world, lessonD.id),
        practice: await publish(page, world, practice.id),
        questionSet: await publish(page, world, questionSet.id),
    };

    // A lesson waiting for review and a draft being written.
    await as(page, world.author);
    const review = await createContent(page, curriculumId, {
        kind: 'lesson',
        anchor: 'topic',
        topicId: topicIds.C,
        conceptIds: [concepts.C],
        title: TITLES.review,
        summary: 'ছোট বাক্যে যুক্তবর্ণের শব্দ খুঁজে পড়ি।',
        pages: [19, 20],
        minutes: 8,
        variants: {
            primary: [
                heading('বাক্যে যুক্তবর্ণ খুঁজি'),
                paragraph('বাক্যের প্রতিটি শব্দ ধীরে পড়ি। যে শব্দে দুটি বর্ণ জুড়ে আছে, সেখানে যুক্তবর্ণ।'),
                example('‘পক্ষী ডালে বসে।’ — কোন শব্দে যুক্তবর্ণ?', ['পক্ষী', 'ডালে', 'বসে'], '‘পক্ষী’ শব্দে ‘ক্ষ’'),
            ],
        },
        slides: {
            drawing: [
                {
                    type: 'image',
                    visual: pictures.sentence1,
                    alt: '‘পক্ষী ডালে বসে।’ বাক্য, পাশে বড় করে ‘ক্ষ’',
                    caption: 'পক্ষী ডালে বসে।',
                    hold: 6,
                },
                {
                    type: 'image',
                    visual: pictures.sentence2,
                    alt: '‘রাস্তা পার হই।’ বাক্য, পাশে বড় করে ‘স্ত’',
                    caption: 'রাস্তা পার হই।',
                    hold: 6,
                },
            ],
        },
        questions: REVIEW_QUESTIONS.map((question) => questionInput(question, concepts.C)),
    });
    await submit(page, world, review.id);
    const draft = await createContent(page, curriculumId, {
        kind: 'lesson',
        anchor: 'topic',
        topicId: topicIds.C,
        conceptIds: [concepts.C],
        title: TITLES.draft,
        summary: 'যুক্তবর্ণ খুঁজে বের করার ছোট খেলা।',
        pages: [19, 20],
        minutes: 6,
        variants: {
            primary: [
                heading('যুক্তবর্ণ খুঁজি'),
                paragraph('শব্দের ভেতরে দুটি বর্ণ জুড়ে থাকলে সেটি যুক্তবর্ণ।'),
                imageBlock(pictures.chha, 'বড় করে লেখা ‘চ্ছ’, পাশে ‘ইচ্ছা’ শব্দ', 'ইচ্ছা — এখানে ‘চ্ছ’'),
                steps(['শব্দটি পড়ো।', 'জোড়া লাগা বর্ণ দুটি খুঁজে বের করো।', 'যুক্তবর্ণটি আঙুল দিয়ে দেখাও।']),
            ],
            simpler_words: [paragraph('দুটি বর্ণ একসাথে লেখা থাকলে সেটিই যুক্তবর্ণ।')],
        },
        questions: DRAFT_QUESTIONS.map((question) => p5QuestionInput(question, concepts.C, linkedCurriculum)),
    });
    const questionSetVersion = await ok(await call(page, 'GET', `/api/v1/admin/content-versions/${questionSet.id}`));
    const bankIds = (questionSetVersion.check_questions as { id: string }[]).map((question) => question.id);
    expect(bankIds).toHaveLength(5);
    world.content = {
        ...contentIds,
        questionSetVersion: questionSet.id,
        reviewVersion: review.id,
        draftVersion: draft.id,
    };

    // English waits for review; Mathematics is a draft.
    const english = await draftCurriculum(page, world, 'english', englishDocument());
    await as(page, world.author);
    expect((await transition(page, english.id, 'submit', {}, 'curriculum')).status).toBe('in_review');
    const math = await draftCurriculum(page, world, 'mathematics', mathDocument());
    world.curriculum.englishVersionId = english.id;
    world.curriculum.mathVersionId = math.id;

    // The school: registered, approved and set up; two more schools wait for the Global Admin.
    const schoolEiin = eiin();
    const applicationId = await registerInstitute(page, {
        head: world.head,
        name: INSTITUTE,
        type: 'government_primary',
        eiin: schoolEiin,
        address: 'স্কুল রোড, পাটগাতী',
        division: 'dhaka',
        district: 'gopalganj',
        upazila: 'টুঙ্গিপাড়া',
        designation: 'প্রধান শিক্ষক',
    });
    const padmaEiin = eiin();
    const padmaApplicationId = await registerInstitute(page, {
        head: account(PEOPLE.padmaHead, mobile(), PASSWORDS.staff, 'phone_or_email'),
        name: PADMA,
        type: 'kindergarten',
        eiin: padmaEiin,
        address: 'বড় বাজার রোড',
        division: 'dhaka',
        district: 'rajbari',
        upazila: 'রাজবাড়ী সদর',
        designation: 'অধ্যক্ষ',
    });
    const jamunaApplicationId = await registerInstitute(page, {
        head: account(PEOPLE.jamunaHead, mobile(), PASSWORDS.staff, 'phone_or_email'),
        name: JAMUNA,
        type: 'government_primary',
        eiin: eiin(),
        address: 'নদীর পাড়, ভূঞাপুর',
        division: 'dhaka',
        district: 'tangail',
        upazila: 'ভূঞাপুর',
        designation: 'প্রধান শিক্ষক',
    });
    world.pending = { padmaApplicationId, padmaEiin, jamunaApplicationId };
    const surmaHead = account(PEOPLE.surmaHead, mobile(), PASSWORDS.staff, 'phone_or_email');
    const surmaApplicationId = await registerInstitute(page, {
        head: surmaHead,
        name: SURMA,
        type: 'government_primary',
        eiin: eiin(),
        address: 'জিন্দাবাজার রোড',
        division: 'sylhet',
        district: 'sylhet',
        upazila: 'সিলেট সদর',
        designation: 'প্রধান শিক্ষক',
    });

    await as(page, world.admin);
    const review1 = await ok(await call(page, 'GET', `/api/v1/admin/institute-applications/${applicationId}`));
    const approved = await ok(
        await call(page, 'POST', `/api/v1/admin/institute-applications/${applicationId}/approve`, {
            version: review1.version,
        }),
    );
    const instituteId = approved.institute.id as string;
    world.institute = { id: instituteId, eiin: schoolEiin, name: INSTITUTE.bn, nameEn: INSTITUTE.en, applicationId };
    const surmaReview = await ok(await call(page, 'GET', `/api/v1/admin/institute-applications/${surmaApplicationId}`));
    const surma = await ok(
        await call(page, 'POST', `/api/v1/admin/institute-applications/${surmaApplicationId}/approve`, {
            version: surmaReview.version,
        }),
    );
    world.surma = { id: surma.institute.id as string, head: surmaHead };
    const jamuna = await ok(await call(page, 'GET', `/api/v1/admin/institute-applications/${jamunaApplicationId}`));
    await ok(
        await call(page, 'POST', `/api/v1/admin/institute-applications/${jamunaApplicationId}/request-information`, {
            version: jamuna.version,
            message: 'স্বীকৃতিপত্রের আরও স্পষ্ট একটি কপি যোগ করুন।',
        }),
    );
    await as(page, world.head);
    await ok(await call(page, 'POST', `/api/v1/institutes/${instituteId}/setup/complete`));
    const base = `/api/v1/institutes/${instituteId}`;

    // Teachers: two accounts made by the head, and one teacher's application waiting.
    const teacher = await createInstructor(page, instituteId, world.head.password, {
        displayName: world.teacher.name,
        phone: world.teacher.identifier,
    });
    const teacher2 = await createInstructor(page, instituteId, world.head.password, {
        displayName: world.teacher2.name,
        phone: world.teacher2.identifier,
    });
    await as(page, null);
    await ok(
        await call(page, 'POST', '/api/v1/instructor-applications/registrations', {
            display_name: world.applicantTeacher.name,
            phone: world.applicantTeacher.identifier,
            password: world.applicantTeacher.password,
            password_confirmation: world.applicantTeacher.password,
            requested_institute_id: instituteId,
            designation: 'সহকারী শিক্ষক',
            applicant_message: 'আমি আগে পাঁচ বছর তৃতীয় শ্রেণিতে বাংলা পড়িয়েছি।',
            declaration_accepted: true,
        }),
    );
    await remember(page, world.applicantTeacher.identifier);

    // The 2026 session: Class 3 with sections ক and খ, fifteen children, four teaching assignments.
    await as(page, world.head);
    const year = Number(dhakaDate().slice(0, 4));
    const session = await ok(
        await call(page, 'POST', `${base}/academic-sessions`, {
            name: bn(year),
            starts_on: `${year}-01-01`,
            ends_on: `${year}-12-31`,
        }),
    );
    const catalog = await ok(await call(page, 'GET', `${base}/academic-catalog`));
    const level = catalog.levels.find((entry: { key: string }) => entry.key === 'nctb_class_3');
    const sessionClass = await ok(
        await call(page, 'POST', `${base}/academic-sessions/${session.id}/classes`, { academic_level_id: level.id }),
    );
    const subjectId = (key: string) =>
        sessionClass.subjects.find((entry: { subject: { key: string } }) => entry.subject.key === key).id as string;
    world.subjects = { bangla: subjectId('bangla'), english: subjectId('english'), math: subjectId('mathematics') };
    const ka = await ok(await call(page, 'POST', `${base}/session-classes/${sessionClass.id}/sections`, { name: 'ক' }));
    const kha = await ok(
        await call(page, 'POST', `${base}/session-classes/${sessionClass.id}/sections`, { name: 'খ' }),
    );
    world.session = { id: session.id, classId: sessionClass.id, sections: { ka: ka.id, kha: kha.id } };
    const assign = async (membershipId: string, sectionId: string, classSubjectId: string) =>
        (
            await ok(
                await call(page, 'POST', `${base}/instructor-assignments`, {
                    membership_id: membershipId,
                    class_section_id: sectionId,
                    class_subject_id: classSubjectId,
                }),
            )
        ).id as string;
    world.assignments = {
        banglaKa: await assign(teacher.membershipId, ka.id, world.subjects.bangla),
        mathKa: await assign(teacher.membershipId, ka.id, world.subjects.math),
        englishKa: await assign(teacher2.membershipId, ka.id, world.subjects.english),
        banglaKha: await assign(teacher2.membershipId, kha.id, world.subjects.bangla),
    };

    const temporary = new Map<string, string>();
    let guardianTemporary = '';
    world.children = [];
    const enrol = async (name: string, section: 'ক' | 'খ', roll: number, index: number) => {
        const guardian =
            section === 'ক' && index === 0
                ? { displayName: world.guardian.name, phone: world.guardian.identifier, relationship: 'mother' }
                : section === 'ক' && index === 1
                  ? { displayName: world.teacher.name, phone: world.teacher.identifier, relationship: 'father' }
                  : undefined;
        const created = await createStudent(page, instituteId, world.head.password, name, guardian);

        if (section === 'ক' && index === 0) {
            guardianTemporary = created.guardian?.temporaryPassword ?? '';
        }

        temporary.set(created.username, created.temporaryPassword);
        const enrollment = await ok(
            await call(page, 'POST', `${base}/enrollments`, {
                membership_id: created.membershipId,
                class_section_id: section === 'ক' ? ka.id : kha.id,
                roll_number: String(roll),
            }),
        );
        world.children.push({
            name,
            roll,
            section,
            username: created.username,
            userId: enrollment.student.id as string,
            membershipId: created.membershipId,
            enrollmentId: enrollment.id as string,
            active: false,
        });
    };

    for (const [index, name] of CHILDREN_KA.entries()) {
        await enrol(name, 'ক', index + 1, index);
    }

    for (const [index, name] of CHILDREN_KHA.entries()) {
        await enrol(name, 'খ', index + 1, index);
    }

    const draftSession = await ok(await call(page, 'GET', `${base}/academic-sessions/${session.id}`));
    await ok(
        await call(page, 'POST', `${base}/academic-sessions/${session.id}/activate`, { version: draftSession.version }),
    );

    // Two weeks of learning, written by the guarded testing command; learning and class insights went on then.
    const child = (index: number) => world.children[index]!;
    const history = (index: number, content: string, stepsList: string[], switchOn: string[] = []) =>
        expect(
            learningHistory({
                student: child(index).userId,
                institute: instituteId,
                classSubject: world.subjects.bangla,
                content,
                steps: stepsList,
                switchOn,
            }),
        ).toContain('learning steps written.');
    const { M1, M2 } = world.curriculum.misconceptions;
    history(0, contentIds.lessonA, ['9:clean'], ['learning:14', 'class_insights:14']);
    history(0, contentIds.lessonB, [`5:hit:${M1}`, `3:hit:${M1}`]);
    history(0, contentIds.lessonD, ['1:clean']);
    history(1, contentIds.lessonA, ['9:miss', '8:miss']);
    history(1, contentIds.lessonB, [`3:hit:${M1}`, `1:hit:${M1}`]);
    history(2, contentIds.lessonB, [`6:hit:${M1}`, `5:hit:${M1}`, '3:clean', '2:clean']);
    history(3, contentIds.lessonB, [`2:hit:${M2}`]);

    for (const index of [4, 5, 6, 7]) {
        history(index, contentIds.lessonB, [`2:hit:${M1}`, `1:hit:${M1}`]);
    }

    // Roll 9 learns steadily: the calm example of the learn home and the subject page.
    history(CALM_CHILD, contentIds.lessonB, ['4:clean', '2:clean']);

    // Class checks are switched on by the Global Admin.
    await enableFeature(page, world, 'assessments', true, 'পাইলট প্রতিষ্ঠান হিসেবে শ্রেণির যাচাই চালু করা হলো।');

    // First sign-ins: the teachers, the example child, the children who answer a check and the mother.
    await firstSignIn(page, world.teacher, teacher.temporaryPassword);
    await firstSignIn(page, world.teacher2, teacher2.temporaryPassword);

    for (const index of [0, 1, 2, 3, 4, 5, CALM_CHILD]) {
        const learner = account(child(index).name, child(index).username, PASSWORDS.learner, 'username');
        await firstSignIn(page, learner, temporary.get(child(index).username)!);
        child(index).active = true;
    }

    await firstSignIn(page, world.guardian, guardianTemporary);

    // The teacher is also the father of রাফি: he accepts the school's invitation.
    await as(page, world.teacher);
    const invitations = (await ok(await call(page, 'GET', '/api/v1/guardian/overview'))).invitations as {
        id: string;
        version: number;
    }[];

    if (invitations.length > 0) {
        await ok(
            await call(page, 'POST', `/api/v1/guardian-links/${invitations[0]!.id}/accept`, {
                version: invitations[0]!.version,
            }),
        );
    }

    // Enrolment applications: one approved (the child's password not yet set) and two waiting.
    const apply = async (childName: string, relationship: string, message: string | null) =>
        (
            await ok(
                await call(page, 'POST', '/api/v1/student-applications', {
                    requested_institute_id: instituteId,
                    student_display_name: childName,
                    relationship,
                    applicant_message: message,
                    declaration_accepted: true,
                    submission_key: randomUUID(),
                }),
            )
        ).id as string;
    const register = async (guardian: Account) => {
        await as(page, null);
        await ok(
            await call(page, 'POST', '/api/v1/guardian-accounts/registrations', {
                display_name: guardian.name,
                phone: guardian.identifier,
                password: guardian.password,
                password_confirmation: guardian.password,
                locale: 'bn',
            }),
        );
        await remember(page, guardian.identifier);
    };
    await register(world.guardian2);
    const approvedApplication = await apply(APPLIED_CHILDREN.approved, 'mother', 'তৃতীয় শ্রেণিতে ভর্তি করাতে চাই।');
    await register(world.guardian3);
    const third = await apply(APPLIED_CHILDREN.third, 'father', 'ছেলে তৃতীয় শ্রেণিতে পড়বে।');
    await as(page, world.guardian);
    const second = await apply(APPLIED_CHILDREN.second, 'mother', 'আয়েশার ছোট ভাই, তৃতীয় শ্রেণিতে পড়বে।');
    world.approvedApplicationId = approvedApplication;
    world.pendingApplicationIds = [second, third];
    await as(page, world.head);
    const toApprove = await ok(await call(page, 'GET', `${base}/student-applications/${approvedApplication}`));
    await ok(
        await call(page, 'POST', `${base}/student-applications/${approvedApplication}/approve`, {
            version: toApprove.version,
        }),
    );
    world.guardianChild = { id: '', name: APPLIED_CHILDREN.approved };

    // Class checks of section ক, Bangla: one on phones (four children answered), one on paper, one draft.
    await as(page, world.teacher);
    const teaching = `${base}/my-classes/${world.assignments.banglaKa}`;
    const check = async (title: string, delivery: 'in_app' | 'paper', questionIds: string[], opens: number) => {
        const created = await ok(
            await call(page, 'POST', `${teaching}/assessments`, { create_key: randomUUID(), title, delivery }),
        );

        return ok(
            await call(page, 'PUT', `${teaching}/assessments/${created.id}`, {
                version: created.version,
                title,
                delivery,
                opens_on: dhakaDate(opens),
                closes_on: dhakaDate(opens + 2),
                question_ids: questionIds,
            }),
        );
    };
    const inApp = await check(TITLES.inAppCheck, 'in_app', bankIds.slice(0, 4), 0);
    await ok(await call(page, 'POST', `${teaching}/assessments/${inApp.id}/publish`, { version: inApp.version }));
    const paper = await check(TITLES.paperCheck, 'paper', bankIds.slice(0, 4), 0);
    await ok(await call(page, 'POST', `${teaching}/assessments/${paper.id}/publish`, { version: paper.version }));
    const draftCheck = await check(TITLES.draftCheck, 'in_app', [bankIds[4]!, bankIds[0]!], 3);
    world.checks = { inApp: inApp.id, paper: paper.id, draft: draftCheck.id };

    const [qa, qb, qc, qd] = BANK_QUESTIONS as [P5Question, P5Question, P5Question, P5Question];
    const right = (question: P5Question) => (question.type === 'number' ? question.answer : rightText(question));
    const plans: Record<number, Map<P5Question, string | number>> = {
        1: new Map([[qa, wrongText(qa, 'M1')]]),
        2: new Map(),
        3: new Map([[qd, wrongText(qd, 'M2')]]),
        4: new Map([[qc, 4]]),
        5: new Map(),
    };

    for (const [index, changed] of Object.entries(plans)) {
        const learner = child(Number(index));
        await as(page, account(learner.name, learner.username, PASSWORDS.learner, 'username'));
        await answerAttemptByText(
            page,
            instituteId,
            inApp.id,
            Object.fromEntries(
                [qa, qb, qc, qd].map((question) => [question.prompt, changed.get(question) ?? right(question)]),
            ),
        );
    }

    // Paper answers: রাফি's sheet entered, মিম absent.
    await as(page, world.teacher);
    const sheet = (index: number) => `${teaching}/assessments/${paper.id}/paper-sheets/${child(index).enrollmentId}`;
    const blank = await ok(await call(page, 'GET', sheet(1)));
    const itemOf = (position: number) =>
        (blank.items as { item_id: string; position: number }[]).find((item) => item.position === position)!.item_id;
    const letterOf = (question: P5Question, text: string) =>
        'ABCD'[(question as { options: { text: string }[] }).options.findIndex((option) => option.text === text)];
    await ok(
        await call(page, 'PUT', sheet(1), {
            version: null,
            absent: false,
            marks: [
                { item_id: itemOf(1), option_letter: letterOf(qa, wrongText(qa, 'M1')) },
                { item_id: itemOf(2), option_letter: letterOf(qb, rightText(qb)) },
                { item_id: itemOf(3), number: 2 },
                { item_id: itemOf(4), option_letter: letterOf(qd, rightText(qd)) },
            ],
        }),
    );
    await ok(await call(page, 'PUT', sheet(2), { version: null, absent: true }));

    saveWorld(world);

    return world;
}
