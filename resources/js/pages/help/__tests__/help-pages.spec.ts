import { flushPromises } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { RouterView } from 'vue-router';

import { HelpGuideMissingError, loadHelpGuide } from '@/help/content';
import { HELP_ROLES, type HelpRole, type LoadedHelpGuide } from '@/help/types';
import type { AppLocale } from '@/i18n';
import { mountWithApp } from '@/test-utils/mount';

vi.mock('@/help/content', async (importOriginal) => {
    const original = await importOriginal<typeof import('@/help/content')>();

    return { ...original, loadHelpGuide: vi.fn() };
});

vi.mock('@/help/shots.json', () => ({
    default: { bn: { 'guardian-register': { w: 1280, h: 760 } }, en: { 'guardian-register': { w: 1280, h: 760 } } },
}));

const load = vi.mocked(loadHelpGuide);

function guide(role: HelpRole, lang: AppLocale): LoadedHelpGuide {
    const english = lang === 'en';

    return {
        lang,
        title: english ? `${role} guide` : `${role} নির্দেশিকা`,
        intro: english ? 'Who it is for.' : 'কার জন্য।',
        sections: [
            {
                id: 'register',
                title: english ? 'Opening an account' : 'অ্যাকাউন্ট খোলা',
                blocks: [
                    { type: 'steps', items: [english ? 'Press “Log in”.' : '“লগইন” চাপুন।'] },
                    {
                        type: 'shot',
                        id: 'guardian-register',
                        alt: english ? 'The form' : 'ফর্ম',
                        caption: english ? 'Register' : 'নিবন্ধন',
                    },
                ],
            },
            {
                id: 'child-week',
                title: english ? 'Your child’s week' : 'সন্তানের সপ্তাহ',
                blocks: [{ type: 'p', text: english ? 'See the week.' : 'সপ্তাহ দেখুন।' }],
            },
        ],
    };
}

const App = defineComponent({ render: () => h(RouterView) });

async function open(path: string, locale: AppLocale = 'bn') {
    const mounted = mountWithApp(App, { locale, attachTo: document.body });

    await mounted.router.push(path);
    await flushPromises();

    return mounted;
}

beforeEach(() => {
    vi.stubGlobal('scrollTo', vi.fn());
    window.localStorage.clear();
    document.title = '';
    load.mockReset();
    load.mockImplementation(async (role, locale) => guide(role, locale));
});

describe('help routes', () => {
    it('are public pages with the help metadata, and an unknown role is not found', () => {
        const { router } = mountWithApp(App);

        for (const path of ['/help', ...HELP_ROLES.map((role) => `/help/${role}`)]) {
            const route = router.resolve(path);

            expect(route.name, path).toBe(path === '/help' ? 'help' : 'help-role');
            expect(route.meta).toMatchObject({ metaKey: 'help' });
            expect(route.meta.requiresAuth).toBeUndefined();
            expect(route.meta.guestOnly).toBeUndefined();
        }

        expect(router.resolve('/help/teacher').name).toBe('not-found');
        expect(router.resolve('/help/guardian/extra').name).toBe('not-found');
        // The server matches the role case-sensitively; so does the page.
        expect(router.resolve('/help/Guardian').name).toBe('not-found');
    });
});

describe('HelpIndexPage', () => {
    it('lets the reader pick a role: one card per role, linked to its guide', async () => {
        const { wrapper } = await open('/help');

        expect(wrapper.get('main#main h1').text()).toBe('ভিটিএইচ ব্যবহারের নির্দেশিকা');
        expect(wrapper.find('nav[aria-label="ভূমিকা অনুযায়ী নির্দেশিকা"]').exists()).toBe(true);
        expect(wrapper.findAll('.help-role h2 a').map((link) => link.attributes('href'))).toEqual(
            HELP_ROLES.map((role) => `/help/${role}`),
        );
        expect(load).not.toHaveBeenCalled();
    });

    it('is in English when the reader chose English', async () => {
        const { wrapper } = await open('/help', 'en');

        expect(wrapper.get('h1').text()).toBe('VTH user guide');
        expect(wrapper.findAll('.help-role h2').map((heading) => heading.text())).toContain('Institute Admin');
    });
});

describe('HelpRolePage', () => {
    it('shows the title, intro, "On this page" links, the sections and the other guides', async () => {
        const { wrapper } = await open('/help/guardian');

        expect(load).toHaveBeenCalledWith('guardian', 'bn');
        expect(wrapper.get('h1').text()).toBe('guardian নির্দেশিকা');
        expect(wrapper.get('.help-head__intro').text()).toBe('কার জন্য।');

        const toc = wrapper.get('nav.help-toc');
        expect(toc.get('h2').text()).toBe('এই পাতায়');
        expect(toc.findAll('a').map((link) => [link.attributes('href'), link.text()])).toEqual([
            ['#register', 'অ্যাকাউন্ট খোলা'],
            ['#child-week', 'সন্তানের সপ্তাহ'],
        ]);

        const sections = wrapper.findAll('section.help-section');
        expect(sections.map((section) => section.get('h2').attributes('id'))).toEqual(['register', 'child-week']);
        expect(sections[0]!.find('ol.help-steps').text()).toBe('“লগইন” চাপুন।');
        expect(sections[0]!.get('img').attributes('alt')).toBe('ফর্ম');
        expect(sections[1]!.get('p.help-p').text()).toBe('সপ্তাহ দেখুন।');

        const more = wrapper.get('nav.help-more');
        expect(more.get('h2').text()).toBe('অন্য নির্দেশিকা');
        expect(more.get('.help-more__all a').attributes('href')).toBe('/help');
        expect(more.findAll('.help-role a').map((link) => link.attributes('href'))).toEqual(
            HELP_ROLES.filter((role) => role !== 'guardian').map((role) => `/help/${role}`),
        );
        expect(wrapper.get('nav.help-crumbs [aria-current="page"]').text()).toBe('অভিভাবক');
    });

    it('keeps the heading order: one h1, then h2 for "On this page", each section and the other guides', async () => {
        const { wrapper } = await open('/help/guardian');

        expect(wrapper.findAll('main h1')).toHaveLength(1);
        expect(wrapper.findAll('main h2').map((heading) => heading.text())).toEqual([
            'এই পাতায়',
            'অ্যাকাউন্ট খোলা',
            'সন্তানের সপ্তাহ',
            'অন্য নির্দেশিকা',
        ]);
        expect(wrapper.findAll('main h3')).toHaveLength(HELP_ROLES.length - 1);
    });

    it('names the guide in the document title', async () => {
        await open('/help/student');

        expect(document.title).toBe('student নির্দেশিকা — ভিটিএইচ');
    });

    it('says it is loading until the guide arrives', async () => {
        let resolve: (value: LoadedHelpGuide) => void = () => undefined;
        load.mockImplementation(() => new Promise((done) => (resolve = done)));

        const { wrapper } = await open('/help/instructor');

        expect(wrapper.get('[role="status"]').text()).toBe('নির্দেশিকা খোলা হচ্ছে…');
        expect(wrapper.get('h1').text()).toBe('শিক্ষক');
        expect(wrapper.find('.help-toc').exists()).toBe(false);

        resolve(guide('instructor', 'bn'));
        await flushPromises();

        expect(wrapper.find('[role="status"]').exists()).toBe(false);
        expect(wrapper.get('h1').text()).toBe('instructor নির্দেশিকা');
    });

    it('offers to try again when the guide cannot be opened', async () => {
        load.mockRejectedValueOnce(new TypeError('Failed to fetch'));

        const { wrapper } = await open('/help/content');
        const alert = wrapper.get('[role="alert"]');

        expect(alert.text()).toContain('নির্দেশিকাটি খোলা গেল না।');
        expect(wrapper.find('.help-toc').exists()).toBe(false);

        await alert.get('button').trigger('click');
        await flushPromises();

        expect(load).toHaveBeenCalledTimes(2);
        expect(wrapper.find('[role="alert"]').exists()).toBe(false);
        expect(wrapper.get('h1').text()).toBe('content নির্দেশিকা');
    });

    it('shows the error for a guide that does not exist', async () => {
        load.mockRejectedValue(new HelpGuideMissingError('global-admin'));

        const { wrapper } = await open('/help/global-admin');

        expect(wrapper.find('[role="alert"]').exists()).toBe(true);
    });

    it('loads the English guide in English, and the new guide when the role changes', async () => {
        const { wrapper, router } = await open('/help/guardian', 'en');

        expect(load).toHaveBeenLastCalledWith('guardian', 'en');
        expect(wrapper.get('nav.help-toc h2').text()).toBe('On this page');
        expect(wrapper.get('h1').attributes('lang')).toBeUndefined();

        await router.push('/help/student');
        await flushPromises();

        expect(load).toHaveBeenLastCalledWith('student', 'en');
        expect(wrapper.get('h1').text()).toBe('student guide');
        expect(wrapper.findAll('nav.help-more .help-role a').map((link) => link.attributes('href'))).toContain(
            '/help/guardian',
        );
    });

    it('marks a Bangla fallback guide as Bangla inside the English page', async () => {
        load.mockImplementation(async (role) => guide(role, 'bn'));

        const { wrapper } = await open('/help/start', 'en');

        expect(wrapper.get('nav.help-toc h2').text()).toBe('On this page');
        expect(wrapper.get('nav.help-toc h2').attributes('lang')).toBeUndefined();
        expect(wrapper.get('h1').attributes('lang')).toBe('bn');
        expect(wrapper.get('.help-toc ol').attributes('lang')).toBe('bn');
        expect(wrapper.findAll('section.help-section').every((section) => section.attributes('lang') === 'bn')).toBe(
            true,
        );
        expect(wrapper.get('figcaption .help-shot__label').attributes('lang')).toBe('en');
    });

    it('reloads the guide in the new language when the reader switches language, keeping it on screen meanwhile', async () => {
        const { wrapper, i18n } = await open('/help/guardian');
        let resolve: (value: LoadedHelpGuide) => void = () => undefined;
        load.mockImplementation(() => new Promise((done) => (resolve = done)));

        i18n.global.locale.value = 'en';
        await flushPromises();

        expect(load).toHaveBeenLastCalledWith('guardian', 'en');
        expect(wrapper.get('h1').text()).toBe('guardian নির্দেশিকা');

        resolve(guide('guardian', 'en'));
        await flushPromises();

        expect(wrapper.get('h1').text()).toBe('guardian guide');
        expect(document.title).toBe('guardian guide — VTH');
    });

    it('moves focus to the guide title after in-app navigation from another page', async () => {
        const { wrapper, router } = await open('/help');
        vi.spyOn(router.options.history, 'state', 'get').mockReturnValue({ back: '/help' });

        await router.push('/help/guardian');
        await flushPromises();

        expect(document.activeElement).toBe(wrapper.get('h1').element);
    });

    it('goes to the section named in the address once the guide has loaded', async () => {
        const scrollIntoView = vi.fn();
        Object.defineProperty(Element.prototype, 'scrollIntoView', { value: scrollIntoView, configurable: true });

        try {
            const { wrapper } = await open('/help/guardian#child-week');

            expect(scrollIntoView).toHaveBeenCalledTimes(1);
            expect(scrollIntoView.mock.contexts[0]).toBe(wrapper.get('#child-week').element);
            expect(scrollIntoView).toHaveBeenCalledWith({ block: 'start', behavior: 'instant' });
        } finally {
            delete (Element.prototype as { scrollIntoView?: unknown }).scrollIntoView;
        }
    });

    it('still shows the guide when the address ends in a malformed section name', async () => {
        const { wrapper } = await open('/help/guardian#100%');

        expect(wrapper.find('h1').text()).toBe('guardian নির্দেশিকা');
        expect(wrapper.find('#child-week').exists()).toBe(true);
    });

    it('leaves focus alone on the first page of a visit', async () => {
        const { wrapper } = await open('/help/guardian');

        expect(document.activeElement).not.toBe(wrapper.get('h1').element);
    });
});
