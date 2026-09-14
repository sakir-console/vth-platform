/**
 * Structure of the public homepage: order, anchors, icons, tones and the
 * numbers that are not copy. All visible text lives in the i18n files under
 * the keys referenced here.
 */
import type { ImageName } from './images';

export type Tone = 'brand' | 'accent' | 'gold' | 'danger' | 'success' | 'violet' | 'teal';

export interface MegaLink {
    key: string;
    href: string;
    icon: string;
    tone: Tone;
    chip?: boolean;
}

export interface NavGroup {
    id: 'what' | 'textbooks' | 'cost';
    wide?: boolean;
    links: MegaLink[];
}

export const NAV_GROUPS: NavGroup[] = [
    {
        id: 'what',
        links: [
            { key: 'how', href: '#how', icon: 'book', tone: 'brand' },
            { key: 'reality', href: '#mentors', icon: 'users', tone: 'gold' },
            { key: 'stories', href: '#stories', icon: 'heart', tone: 'teal' },
        ],
    },
    {
        id: 'textbooks',
        wide: true,
        links: [
            { key: 'bangla', href: '#categories', icon: 'book', tone: 'accent' },
            { key: 'math', href: '#categories', icon: 'chart', tone: 'danger' },
            { key: 'english', href: '#categories', icon: 'pen', tone: 'violet' },
            { key: 'science', href: '#categories', icon: 'spark', tone: 'success' },
            { key: 'world', href: '#categories', icon: 'compass', tone: 'gold' },
            { key: 'bySubject', href: '#guideline', icon: 'layers', tone: 'brand', chip: true },
        ],
    },
    {
        id: 'cost',
        links: [
            { key: 'free', href: '#packages', icon: 'spark', tone: 'success' },
            { key: 'family', href: '#packages', icon: 'users', tone: 'danger' },
            { key: 'school', href: '#packages', icon: 'cap', tone: 'gold' },
        ],
    },
];

export interface DrawerLink {
    label: string;
    href: string;
}

/** The mobile drawer lists a slightly different set of links than the mega menus. */
export const DRAWER_GROUPS: { id: NavGroup['id']; links: DrawerLink[] }[] = [
    {
        id: 'what',
        links: [
            { label: 'home.drawer.howItWorks', href: '#how' },
            { label: 'home.header.what.reality.title', href: '#mentors' },
            { label: 'home.header.what.stories.title', href: '#stories' },
        ],
    },
    {
        id: 'textbooks',
        links: [
            { label: 'home.header.textbooks.bangla.title', href: '#categories' },
            { label: 'home.header.textbooks.math.title', href: '#categories' },
            { label: 'home.header.textbooks.english.title', href: '#categories' },
            { label: 'home.header.textbooks.science.title', href: '#categories' },
            { label: 'home.header.textbooks.bySubject.title', href: '#guideline' },
        ],
    },
    {
        id: 'cost',
        links: [
            { label: 'home.header.cost.free.title', href: '#packages' },
            { label: 'home.header.cost.family.title', href: '#packages' },
            { label: 'home.header.cost.school.title', href: '#packages' },
        ],
    },
];

export const HERO_KICKER = ['textbooks', 'notUnderstood', 'repeat'] as const;

export const HERO_CHIPS = ['class3', 'bangla', 'math', 'english', 'science'] as const;

export const STATS = [
    { key: 'subjects', icon: 'book', target: 6 },
    { key: 'ways', icon: 'clock', target: 4 },
    { key: 'practice', icon: 'download', target: 5 },
    { key: 'routine', icon: 'users', target: 20 },
] as const;

export const TICKER_ITEMS = [
    { key: 'conjuncts', chip: true },
    { key: 'addSubtract', chip: false },
    { key: 'multiply', chip: true },
    { key: 'sentences', chip: false },
    { key: 'plantsAnimals', chip: true },
    { key: 'divide', chip: false },
    { key: 'society', chip: true },
    { key: 'religion', chip: true },
] as const;

export const HOW_STEPS = [
    { key: 'explain', icon: 'headset', tone: 'brand' },
    { key: 'ask', icon: 'pen', tone: 'accent' },
    { key: 'again', icon: 'spark', tone: 'violet' },
    { key: 'back', icon: 'layers', tone: 'success' },
] as const;

export const SUBJECT_CARDS = [
    { key: 'bangla', variant: 'orange', icon: 'book' },
    { key: 'math', variant: 'red', icon: 'chart' },
    { key: 'english', variant: 'purple', icon: 'pen' },
    { key: 'science', variant: 'green', icon: 'spark' },
    { key: 'world', variant: 'gold', icon: 'compass' },
    { key: 'religion', variant: 'indigo', icon: 'heart' },
] as const;

export const FEATURE_CARDS = [
    { key: 'notUnderstood', icon: 'spark', tone: null, pill: 'gold', dark: true },
    { key: 'rootCause', icon: 'search', tone: 'violet', pill: 'violet', dark: false },
    { key: 'textbook', icon: 'book', tone: 'accent', pill: 'orange', dark: false },
    { key: 'mistakes', icon: 'list', tone: 'danger', pill: 'red', dark: false },
    { key: 'practice', icon: 'clock', tone: 'success', pill: 'green', dark: false },
    { key: 'siblings', icon: 'users', tone: 'brand', pill: 'blue', dark: false },
    { key: 'offline', icon: 'download', tone: 'teal', pill: 'blue', dark: false },
] as const;

export const DEMO_FACTS = [
    { key: 'routine', value: 20 },
    { key: 'books', value: 6 },
    { key: 'cost', value: 0 },
] as const;

export const OPTION_KEYS = ['a', 'b', 'c', 'd'] as const;

export type OptionKey = (typeof OPTION_KEYS)[number];

export const DEMO_QUESTIONS: { key: string; answer: OptionKey }[] = [
    { key: 'multiply', answer: 'b' },
    { key: 'conjunct', answer: 'a' },
    { key: 'plants', answer: 'b' },
    { key: 'divide', answer: 'b' },
];

/** The demo timer starts at 19:45 of the 20-minute routine and loops from 14:59. */
export const DEMO_TIMER = { start: 1185, loop: 899 } as const;

/** Autoplay timings from the approved design (ms). */
export const DEMO_TIMINGS = { reveal: 2400, advance: 3600, afterAnswer: 4200 } as const;

export interface PackagePlan {
    key: string;
    icon: string;
    tone: Tone;
    chip: 'success' | 'danger' | 'brand' | 'gold' | null;
    featured?: boolean;
    price: { now?: number; was?: number; onRequest?: boolean };
    features: { key: string; included: boolean }[];
    cta: 'brand' | 'accent';
    href: string;
}

export const PACKAGES: PackagePlan[] = [
    {
        key: 'free',
        icon: 'spark',
        tone: 'success',
        chip: 'success',
        price: { now: 0 },
        features: [
            { key: 'daily', included: true },
            { key: 'subjects', included: true },
            { key: 'offline', included: false },
        ],
        cta: 'brand',
        href: '#download',
    },
    {
        key: 'monthly',
        icon: 'book',
        tone: 'brand',
        chip: null,
        price: { now: 49 },
        features: [
            { key: 'all', included: true },
            { key: 'offline', included: true },
            { key: 'voice', included: true },
        ],
        cta: 'brand',
        href: '#download',
    },
    {
        key: 'family',
        icon: 'users',
        tone: 'danger',
        chip: 'danger',
        featured: true,
        price: { was: 1188, now: 499 },
        features: [
            { key: 'profiles', included: true },
            { key: 'subjects', included: true },
            { key: 'offline', included: true },
        ],
        cta: 'accent',
        href: '#download',
    },
    {
        key: 'annual',
        icon: 'clock',
        tone: 'violet',
        chip: 'brand',
        price: { was: 588, now: 299 },
        features: [
            { key: 'all', included: true },
            { key: 'offline', included: true },
            { key: 'voice', included: true },
        ],
        cta: 'brand',
        href: '#download',
    },
    {
        key: 'school',
        icon: 'cap',
        tone: 'gold',
        chip: 'gold',
        price: { onRequest: true },
        features: [
            { key: 'profiles', included: true },
            { key: 'sheets', included: true },
            { key: 'progress', included: true },
        ],
        cta: 'brand',
        href: '#faq',
    },
];

export const IMPACT_CARDS: { key: string; image: ImageName }[] = [
    { key: 'afterSchool', image: 'students-school' },
    { key: 'sharedPhone', image: 'siblings-shared-phone' },
    { key: 'studyGroup', image: 'study-group-textbook' },
    { key: 'teacher', image: 'teacher-classroom' },
];

export const GUIDELINE_SUBJECTS: { key: string; points: { key: string; icon: string; tone: Tone }[] }[] = [
    {
        key: 'bangla',
        points: [
            { key: 'conjuncts', icon: 'book', tone: 'brand' },
            { key: 'spelling', icon: 'pen', tone: 'accent' },
            { key: 'comprehension', icon: 'list', tone: 'success' },
            { key: 'rhymes', icon: 'spark', tone: 'gold' },
        ],
    },
    {
        key: 'math',
        points: [
            { key: 'tables', icon: 'chart', tone: 'brand' },
            { key: 'division', icon: 'layers', tone: 'accent' },
            { key: 'revision', icon: 'grid', tone: 'success' },
            { key: 'geometry', icon: 'target', tone: 'gold' },
        ],
    },
    {
        key: 'english',
        points: [
            { key: 'spelling', icon: 'pen', tone: 'brand' },
            { key: 'sentences', icon: 'book', tone: 'accent' },
            { key: 'listening', icon: 'headset', tone: 'success' },
            { key: 'answers', icon: 'list', tone: 'gold' },
        ],
    },
    {
        key: 'science',
        points: [
            { key: 'living', icon: 'spark', tone: 'brand' },
            { key: 'environment', icon: 'compass', tone: 'accent' },
            { key: 'health', icon: 'heart', tone: 'success' },
            { key: 'safety', icon: 'shield', tone: 'gold' },
        ],
    },
    {
        key: 'world',
        points: [
            { key: 'family', icon: 'users', tone: 'brand' },
            { key: 'country', icon: 'compass', tone: 'accent' },
            { key: 'places', icon: 'building', tone: 'success' },
            { key: 'liberation', icon: 'book', tone: 'gold' },
        ],
    },
];

export const STORIES = ['rehana', 'sajid', 'jahangir', 'malek'] as const;

export const FAQ_ITEMS = [
    'difference',
    'notUnderstood',
    'weakBasics',
    'newBooks',
    'replaceTutor',
    'weakInternet',
    'guardianProgress',
    'cost',
] as const;

export const STORE_BADGES = [
    { key: 'googlePlay', icon: 'gplay-c' },
    { key: 'appStore', icon: 'appstore-c' },
    { key: 'windows', icon: 'windows-c' },
    { key: 'macos', icon: 'mac-c' },
] as const;

export type StoreKey = (typeof STORE_BADGES)[number]['key'];

export const PHONE_ROWS = [
    { key: 'today', icon: 'book', accent: true },
    { key: 'listen', icon: 'headset', accent: false },
    { key: 'foundation', icon: 'layers', accent: false },
    { key: 'offline', icon: 'download', accent: false },
    { key: 'profiles', icon: 'users', accent: false },
] as const;

/** Footer links; `null` marks a destination that does not exist yet. */
export const FOOTER_COLUMNS: { key: string; links: { key: string; href: string | null }[] }[] = [
    {
        key: 'vth',
        links: [
            { key: 'how', href: '#how' },
            { key: 'reality', href: '#features' },
            { key: 'cost', href: '#packages' },
            { key: 'sample', href: '#demo' },
            { key: 'stories', href: '#mentors' },
        ],
    },
    {
        key: 'features',
        links: [
            { key: 'notUnderstood', href: '#features' },
            { key: 'rootCause', href: '#features' },
            { key: 'textbook', href: '#features' },
            { key: 'mistakes', href: '#features' },
            { key: 'practice', href: '#features' },
        ],
    },
    {
        key: 'subjects',
        links: [
            { key: 'bangla', href: '#categories' },
            { key: 'math', href: '#categories' },
            { key: 'english', href: '#categories' },
            { key: 'science', href: '#categories' },
            { key: 'world', href: '#categories' },
        ],
    },
    {
        key: 'support',
        links: [
            { key: 'faq', href: '#faq' },
            { key: 'schools', href: '#faq' },
            { key: 'privacy', href: null },
            { key: 'terms', href: null },
            { key: 'contact', href: null },
        ],
    },
];

export const SOCIALS = [
    { key: 'facebook', icon: 'fb' },
    { key: 'youtube', icon: 'yt' },
    { key: 'linkedin', icon: 'li' },
    { key: 'x', icon: 'x' },
] as const;
