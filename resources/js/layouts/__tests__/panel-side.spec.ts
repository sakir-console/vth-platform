import { flushPromises } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';

import type { Me } from '@/api/auth';
import { useInstructorNav } from '@/composables/usePanelNav';
import PanelLayout from '@/layouts/PanelLayout.vue';
import type { PanelNav } from '@/layouts/panelNav';
import { setAuthApi, useAuthStore } from '@/stores/auth';
import { fakeAuthApi, makeMe } from '@/test-utils/auth';
import { INSTITUTE_ID } from '@/test-utils/institutes';
import { mountWithApp } from '@/test-utils/mount';

const CHILD = '01JABCDEFGHJKMNPQRSTVWXYZ5';
const ASSIGNMENT = '01JABCDEFGHJKMNPQRSTVWXYZ6';

beforeEach(() => {
    vi.stubGlobal('scrollTo', vi.fn());
    setAuthApi(fakeAuthApi());
});

function member(roles: string[], keys: string[] = []): Me {
    return makeMe({
        contexts: [
            {
                type: 'institute',
                key: `institute:${INSTITUTE_ID}`,
                institute_id: INSTITUTE_ID,
                membership_id: '01JABCDEFGHJKMNPQRSTVWXYZ3',
                institute_name: 'মধুমতি আদর্শ প্রাথমিক বিদ্যালয়',
                institute_name_en: 'Madhumati Adarsha Primary School',
                roles,
            },
        ] as Me['contexts'],
        permissions: [{ scope: 'institute', institute_id: INSTITUTE_ID, keys }],
    });
}

const guardianNav: PanelNav = {
    role: 'guardian',
    items: [
        { to: { name: 'guardian' }, label: 'অভিভাবক প্যানেল', short: 'হোম', icon: 'home', match: ['guardian-child'] },
        { to: { name: 'guardian-enrolment-new' }, label: 'সন্তানের ভর্তির আবেদন', short: 'ভর্তি', icon: 'user-plus' },
        {
            to: { name: 'guardian-link-new' },
            label: 'বিদ্যমান শিক্ষার্থীর সঙ্গে যুক্ত হোন',
            short: 'যুক্ত হোন',
            icon: 'link',
        },
    ],
};

async function mountAt(path: string, nav: PanelNav | null, me: Me = makeMe(), locale: 'bn' | 'en' = 'bn') {
    const mounted = mountWithApp(PanelLayout, { props: { title: 'প্যানেল', nav }, locale });
    useAuthStore(mounted.pinia).user = me;
    await mounted.router.push(path);
    await flushPromises();

    return mounted;
}

describe('the panel sidebar', () => {
    it('shows the account card, an icon for every link, and the role’s guide', async () => {
        const { wrapper } = await mountAt('/guardian', guardianNav);

        expect(wrapper.get('.panel-me__avatar').text()).toBe('র');
        expect(wrapper.get('.panel-me__avatar').attributes('aria-hidden')).toBe('true');
        expect(wrapper.get('.panel-me__name').text()).toBe('রহিম');
        expect(wrapper.get('.panel-me__role').text()).toBe('অভিভাবক');
        expect(wrapper.find('.panel-me__place').exists()).toBe(false);

        const links = wrapper.findAll('.panel-nav__link');
        expect(links.map((link) => link.get('use').attributes('href'))).toEqual(['#i-home', '#i-user-plus', '#i-link']);
        expect(links.every((link) => link.get('svg').attributes('aria-hidden') === 'true')).toBe(true);
        // The sprite for the sidebar's own icons is on the page.
        expect(wrapper.find('symbol#i-user-plus').exists()).toBe(true);

        const help = wrapper.get('a.panel-side__help');
        expect(help.attributes('href')).toBe('/help/guardian');
        expect(help.text()).toContain('সাহায্য দরকার?');
        expect(help.text()).toContain('আপনার নির্দেশিকা দেখুন');
    });

    it('marks the open page, and its section on deeper pages', async () => {
        const onPanel = await mountAt('/guardian', guardianNav);
        const first = onPanel.wrapper.findAll('.panel-nav__link')[0]!;
        expect(first.attributes('aria-current')).toBe('page');
        expect(first.classes()).toContain('is-current');
        expect(onPanel.wrapper.findAll('[aria-current]')).toHaveLength(1);

        const onChild = await mountAt(`/guardian/children/${CHILD}`, guardianNav);
        const links = onChild.wrapper.findAll('.panel-nav__link');
        expect(links[0]!.attributes('aria-current')).toBe('true');
        expect(links[0]!.classes()).toContain('is-current');
        expect(links[1]!.attributes('aria-current')).toBeUndefined();
        expect(links[1]!.classes()).not.toContain('is-current');
    });

    it('gives students and guardians a phone tab bar with short labels; the full label stays the link name', async () => {
        const { wrapper } = await mountAt('/guardian', guardianNav);

        expect(wrapper.get('.panel').classes()).toContain('panel--tabs');
        const link = wrapper.findAll('.panel-nav__link')[1]!;
        expect(link.get('.panel-nav__label').text()).toBe('সন্তানের ভর্তির আবেদন');
        expect(link.get('.panel-nav__short').text()).toBe('ভর্তি');
        expect(link.get('.panel-nav__short').attributes('aria-hidden')).toBe('true');
    });

    it('keeps staff panels and one-link panels off the tab bar', async () => {
        const staff: PanelNav = {
            role: 'institute',
            instituteId: INSTITUTE_ID,
            items: [
                {
                    to: { name: 'institute-overview', params: { instituteId: INSTITUTE_ID } },
                    label: 'সারসংক্ষেপ',
                    icon: 'home',
                },
                {
                    to: { name: 'institute-members', params: { instituteId: INSTITUTE_ID } },
                    label: 'সদস্য',
                    icon: 'users',
                },
            ],
        };
        const institute = await mountAt(`/institute/${INSTITUTE_ID}`, staff, member(['institute_admin']));
        expect(institute.wrapper.get('.panel').classes()).not.toContain('panel--tabs');
        expect(institute.wrapper.find('.panel-nav__short').exists()).toBe(false);

        const single: PanelNav = { ...guardianNav, items: guardianNav.items.slice(0, 1) };
        const guardian = await mountAt('/guardian', single);
        expect(guardian.wrapper.get('.panel').classes()).not.toContain('panel--tabs');
    });

    it('names the Institute Admin and the institute, in the reader’s language', async () => {
        const nav: PanelNav = {
            role: 'institute',
            instituteId: INSTITUTE_ID.toLowerCase(),
            items: [
                {
                    to: { name: 'institute-overview', params: { instituteId: INSTITUTE_ID } },
                    label: 'Overview',
                    icon: 'home',
                },
            ],
        };
        const { wrapper } = await mountAt(`/institute/${INSTITUTE_ID}`, nav, member(['institute_admin']), 'en');

        expect(wrapper.get('.panel-me__role').text()).toBe('Institute Admin');
        expect(wrapper.get('.panel-me__place').text()).toBe('Madhumati Adarsha Primary School');
        expect(wrapper.get('a.panel-side__help').attributes('href')).toBe('/help/institute-admin');
        expect(wrapper.get('.panel-side__help').text()).toContain('Need help?');
    });

    it('calls an instructor on delegated institute pages an instructor, with the instructor guide', async () => {
        const nav: PanelNav = {
            role: 'institute',
            instituteId: INSTITUTE_ID,
            items: [
                {
                    to: { name: 'institute-overview', params: { instituteId: INSTITUTE_ID } },
                    label: 'সারসংক্ষেপ',
                    icon: 'home',
                },
            ],
        };
        const { wrapper } = await mountAt(`/institute/${INSTITUTE_ID}`, nav, member(['instructor']));

        expect(wrapper.get('.panel-me__role').text()).toBe('শিক্ষক');
        expect(wrapper.get('.panel-me__place').text()).toBe('মধুমতি আদর্শ প্রাথমিক বিদ্যালয়');
        expect(wrapper.get('a.panel-side__help').attributes('href')).toBe('/help/instructor');
    });

    it('shows a person icon when the account has no display name', async () => {
        const { wrapper } = await mountAt('/guardian', guardianNav, makeMe({ display_name: null }));

        expect(wrapper.get('.panel-me__avatar use').attributes('href')).toBe('#i-user');
        expect(wrapper.find('.panel-me__name').exists()).toBe(false);
        expect(wrapper.get('.panel-me__role').text()).toBe('অভিভাবক');
    });

    it('has no sidebar without section links', async () => {
        const { wrapper } = await mountAt('/account', null);

        expect(wrapper.find('.panel-side').exists()).toBe(false);
        expect(wrapper.find('.panel-body').classes()).not.toContain('panel-body--with-nav');
        expect(wrapper.find('symbol#i-home').exists()).toBe(false);
    });
});

describe('useInstructorNav', () => {
    function navFor(me: Me): PanelNav {
        let result: PanelNav = { role: 'instructor', items: [] };
        const Probe = defineComponent({
            setup() {
                useAuthStore().user = me;
                const nav = useInstructorNav(INSTITUTE_ID);

                return () => {
                    result = nav.value;

                    return h('div');
                };
            },
        });

        mountWithApp(Probe);

        return result;
    }

    it('lists the instructor panel, then classes and delegated pages only with their permissions', () => {
        const all = navFor(
            member(
                ['instructor'],
                ['institute.assigned_classes.view', 'institute.profile.view', 'institute.instructor_applications.view'],
            ),
        );

        expect(all.role).toBe('instructor');
        expect(all.items.map((item) => [item.to.name, item.label, item.icon])).toEqual([
            ['instructor-workspace', 'শিক্ষক প্যানেল', 'home'],
            ['instructor-classes', 'আমার ক্লাস', 'users'],
            ['institute-overview', 'প্রতিষ্ঠানের প্রোফাইল', 'building'],
            ['institute-instructor-applications', 'শিক্ষকের আবেদন', 'inbox'],
        ]);
        expect(navFor(member(['instructor'])).items.map((item) => item.to.name)).toEqual(['instructor-workspace']);
    });

    it('keeps “My classes” highlighted on every class page', async () => {
        const me = member(['instructor'], ['institute.assigned_classes.view']);
        const nav = navFor(me);
        const { wrapper } = await mountAt(`/instructor/${INSTITUTE_ID}/classes/${ASSIGNMENT}/insights`, nav, me);

        expect(nav.items[1]!.match).toContain('instructor-assessment-marks');
        expect(wrapper.findAll('.panel-nav__link')[1]!.attributes('aria-current')).toBe('true');
        expect(wrapper.get('a.panel-side__help').attributes('href')).toBe('/help/instructor');
    });
});
