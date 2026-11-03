import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { createMemoryHistory, type Router } from 'vue-router';

import type { Me } from '@/api/auth';
import { useAdminNav } from '@/composables/usePanelNav';
import { createAppI18n } from '@/i18n';
import { setAuthApi, useAuthStore } from '@/stores/auth';
import { fakeAuthApi, makeMe } from '@/test-utils/auth';

import { createAppRouter } from '..';
import { installAuthGuards } from '../guards';
import { platformMeta } from '../meta';

const GLOBAL_ADMIN = [
    'platform.institute_applications.view',
    'platform.institutes.view',
    'platform.curriculum.view',
    'platform.content.view',
    'platform.content_staff.view',
    'platform.content_staff.manage',
];
const AUTHOR = [
    'platform.curriculum.view',
    'platform.curriculum.author',
    'platform.content.view',
    'platform.content.author',
];
const REVIEWER = [
    'platform.curriculum.view',
    'platform.curriculum.review',
    'platform.content.view',
    'platform.content.review',
];

const Blank = defineComponent({ render: () => null });

function platformAccount(keys: string[]): Me {
    return makeMe({
        contexts: [{ type: 'platform', key: 'platform' }],
        permissions: keys.length > 0 ? [{ scope: 'platform', keys }] : [],
    });
}

/**
 * The studio pages belong to later slices; stand-ins with the pinned names and
 * permissions make the landing order testable whatever this build registers.
 * The media page is removed so the navigation's route check is exercised.
 */
function withStudioPages(router: Router): void {
    const pages: [string, string, string | string[]][] = [
        ['/admin/review', 'admin-review', ['platform.curriculum.review', 'platform.content.review']],
        ['/admin/curricula', 'admin-curricula', 'platform.curriculum.view'],
        ['/admin/contents', 'admin-contents', 'platform.content.view'],
    ];

    for (const [path, name, permission] of pages) {
        if (!router.hasRoute(name)) {
            router.addRoute({ path, name, component: Blank, meta: platformMeta(permission, 'contentPanel') });
        }
    }

    if (router.hasRoute('admin-media')) {
        router.removeRoute('admin-media');
    }
}

function setup(me: Me) {
    const pinia = createPinia();
    setActivePinia(pinia);
    setAuthApi(fakeAuthApi({ me: vi.fn().mockResolvedValue(me) }));

    const router = createAppRouter(createMemoryHistory());
    installAuthGuards(router, pinia);
    withStudioPages(router);

    return { router, auth: useAuthStore(pinia) };
}

describe('platform route guards (navigation only)', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
    });

    it.each([
        ['a Global Admin', GLOBAL_ADMIN, 'admin-applications'],
        ['a content author', AUTHOR, 'admin-curricula'],
        ['a content reviewer', REVIEWER, 'admin-review'],
        ['an author and reviewer', [...AUTHOR, ...REVIEWER], 'admin-review'],
    ])('sends %s from /admin to the first page they may open', async (_actor, keys, expected) => {
        const { router, auth } = setup(platformAccount(keys));

        await router.push('/admin');

        expect(router.currentRoute.value.name).toBe(expected);
        expect(auth.accessDenial).toBeNull();
    });

    it('sends a platform account without any permitted page to the account page', async () => {
        const { router, auth } = setup(platformAccount([]));

        await router.push('/admin');

        expect(router.currentRoute.value.name).toBe('account');
        expect(auth.accessDenial).toEqual({ reason: 'permission_denied' });
    });

    it('keeps accounts without a platform context out of /admin', async () => {
        const { router, auth } = setup(makeMe({ permissions: [{ scope: 'platform', keys: GLOBAL_ADMIN }] }));

        await router.push('/admin');

        expect(router.currentRoute.value.name).toBe('account');
        expect(auth.accessDenial).toEqual({ reason: 'permission_denied' });
    });

    it('refuses a content author the Global Admin pages', async () => {
        const { router, auth } = setup(platformAccount(AUTHOR));

        await router.push('/admin/applications');
        expect(router.currentRoute.value.name).toBe('account');
        expect(auth.accessDenial).toEqual({ reason: 'permission_denied' });

        await router.push('/admin/institutes');
        expect(router.currentRoute.value.name).toBe('account');

        await router.push('/admin/content-staff');
        expect(router.currentRoute.value.name).toBe('account');

        await router.push('/admin/curricula');
        expect(router.currentRoute.value.name).toBe('admin-curricula');
    });

    it('opens the Global Admin pages and content staff for a Global Admin, but not the review queue', async () => {
        const { router } = setup(platformAccount(GLOBAL_ADMIN));

        await router.push('/admin/institutes');
        expect(router.currentRoute.value.name).toBe('admin-institutes');

        await router.push('/admin/content-staff');
        expect(router.currentRoute.value.name).toBe('admin-content-staff');

        await router.push('/admin/review');
        expect(router.currentRoute.value.name).toBe('account');
    });
});

describe('useAdminNav', () => {
    function navLabels(keys: string[]): string[] {
        const pinia = createPinia();
        setActivePinia(pinia);
        const router = createAppRouter(createMemoryHistory());
        withStudioPages(router);
        useAuthStore(pinia).user = platformAccount(keys);

        const Nav = defineComponent({
            setup() {
                const nav = useAdminNav();

                return () =>
                    h(
                        'ul',
                        nav.value.items.map((item) => h('li', item.label)),
                    );
            },
        });

        const wrapper = mount(Nav, { global: { plugins: [pinia, createAppI18n('en'), router] } });

        return wrapper.findAll('li').map((item) => item.text());
    }

    it('shows only the pages this build registers and the account may open', () => {
        // The media page is not registered here, so no one sees it even with the permission.
        expect(navLabels(GLOBAL_ADMIN)).toEqual([
            'Application review',
            'Registered institutes',
            'Content staff',
            'Curricula',
            'Lessons',
        ]);
        expect(navLabels(AUTHOR)).toEqual(['Curricula', 'Lessons']);
        expect(navLabels(REVIEWER)).toEqual(['Curricula', 'Lessons', 'Review queue']);
        expect(navLabels([])).toEqual([]);
    });
});
