/**
 * Visual fixtures for the login interface. Used only by the visual fixture
 * route, which exists solely when the server runs with APP_ENV=local or
 * testing. Nothing here authenticates, sends codes or stores data.
 */
import type { LearnerProfileOption } from '@/components/auth/ProfileStep.vue';
import type { AppLocale } from '@/i18n';

export const LOGIN_FIXTURE_STATES = [
    'phone',
    'phone-error',
    'loading',
    'otp',
    'otp-error',
    'profile',
    'welcome',
] as const;

export type LoginFixtureState = (typeof LOGIN_FIXTURE_STATES)[number];

export function isLoginFixtureState(value: unknown): value is LoginFixtureState {
    return typeof value === 'string' && (LOGIN_FIXTURE_STATES as readonly string[]).includes(value);
}

/** Example number shown in the fixtures (national format, Latin digits). */
export const FIXTURE_PHONE = '1712345678';

const PROFILES: Record<AppLocale, LearnerProfileOption[]> = {
    bn: [
        { id: 'sajid', name: 'সাজিদ', initials: 'সা', grade: '৩য় শ্রেণি', tone: 'a' },
        { id: 'rumi', name: 'রুমি', initials: 'রু', grade: '৩য় শ্রেণি', tone: 'b' },
        { id: 'mim', name: 'মিম', initials: 'মি', grade: '৩য় শ্রেণি', tone: 'c' },
    ],
    en: [
        { id: 'sajid', name: 'Sajid', initials: 'S', grade: 'Class 3', tone: 'a' },
        { id: 'rumi', name: 'Rumi', initials: 'R', grade: 'Class 3', tone: 'b' },
        { id: 'mim', name: 'Mim', initials: 'M', grade: 'Class 3', tone: 'c' },
    ],
};

export function fixtureProfiles(locale: AppLocale): LearnerProfileOption[] {
    return PROFILES[locale];
}
