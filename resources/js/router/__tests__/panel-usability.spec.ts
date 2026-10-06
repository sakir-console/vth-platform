import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory, createRouter, RouterView } from 'vue-router';
import { defineComponent, h } from 'vue';

import type { Me } from '@/api/auth';
import PanelLayout from '@/layouts/PanelLayout.vue';
import AccountPage from '@/pages/account/AccountPage.vue';
import { setAuthApi, useAuthStore } from '@/stores/auth';
import { fakeAuthApi, makeMe } from '@/test-utils/auth';
import { INSTITUTE_ID } from '@/test-utils/institutes';
import { mountWithApp } from '@/test-utils/mount';
import { signInRouteFor } from '@/utils/signIn';

import { createAppRouter } from '..';
import { installPanelFocus } from '../focus';
import { installAuthGuards } from '../guards';

const MEMBERSHIP = '01JABCDEFGHJKMNPQRSTVWXYZ3';

function context(overrides: Record<string, unknown> = {}) {
    return {
        type: 'institute' as const,
        key: `institute:${INSTITUTE_ID}`,
        institute_id: INSTITUTE_ID,
        membership_id: MEMBERSHIP,
        institute_name: 'রূপনগর',
        institute_name_en: null,
        roles: ['instructor'],
        disabled_features: [] as string[],
        paused_permissions: [] as string[],
        ...overrides,
    };
}

function setup(...answers: Me[]) {
    const pinia = createPinia();
    setActivePinia(pinia);
    const me = vi.fn();
    answers.forEach((answer) => me.mockResolvedValueOnce(answer));
    const api = fakeAuthApi({ me });
    setAuthApi(api);
    const router = createAppRouter(createMemoryHistory());
    installAuthGuards(router, pinia);

    return { router, api, auth: useAuthStore(pinia) };
}

const applicationsPage = `/institute/${INSTITUTE_ID}/instructor-applications`;

describe('refused panel pages', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
    });

    it('names the paused feature of the refused page while other features are off as well', async () => {
        const paused = makeMe({
            contexts: [
                context({
                    disabled_features: ['instructor_onboarding', 'learning', 'class_insights', 'assessments'],
                    paused_permissions: ['institute.instructor_applications.view', 'institute.assessments.manage'],
                }),
            ],
            permissions: [
                { scope: 'institute', institute_id: INSTITUTE_ID, keys: ['institute.instructor_workspace.view'] },
            ],
        });
        const { router, auth } = setup(paused, paused);

        await router.push(applicationsPage);

        expect(router.currentRoute.value.name).toBe('account');
        expect(auth.accessDenial).toEqual({ reason: 'feature_disabled', feature: 'instructor_onboarding' });
    });

    it('confirms a paused feature from /me and names it when exactly one feature is off', async () => {
        const paused = makeMe({
            contexts: [
                context({
                    disabled_features: ['instructor_onboarding'],
                    paused_permissions: ['institute.instructor_applications.view'],
                }),
            ],
            permissions: [
                { scope: 'institute', institute_id: INSTITUTE_ID, keys: ['institute.instructor_workspace.view'] },
            ],
        });
        const { router, auth, api } = setup(paused, paused);

        await router.push(applicationsPage);

        expect(router.currentRoute.value.name).toBe('account');
        expect(auth.accessDenial).toEqual({ reason: 'feature_disabled', feature: 'instructor_onboarding' });
        // Read once, refreshed once before refusing, and never again: no redirect loop.
        expect(api.me).toHaveBeenCalledTimes(2);
    });

    it('distinguishes an inactive membership, a missing permission and an unknown institute', async () => {
        const inactive = makeMe({
            memberships: [
                {
                    id: MEMBERSHIP,
                    status: 'suspended',
                    usable: false,
                    institute: { id: INSTITUTE_ID, name: 'রূপনগর', name_en: null, status: 'active' },
                    roles: ['instructor'],
                },
            ] as unknown as Me['memberships'],
        });
        let result = setup(inactive, inactive);
        await result.router.push(applicationsPage);
        expect(result.auth.accessDenial).toEqual({ reason: 'membership_inactive' });

        const noPermission = makeMe({
            contexts: [context()],
            permissions: [
                { scope: 'institute', institute_id: INSTITUTE_ID, keys: ['institute.instructor_workspace.view'] },
            ],
        });
        result = setup(noPermission, noPermission);
        await result.router.push(applicationsPage);
        expect(result.auth.accessDenial).toEqual({ reason: 'permission_denied' });

        result = setup(makeMe(), makeMe());
        await result.router.push(applicationsPage);
        expect(result.router.currentRoute.value.name).toBe('account');
        expect(result.auth.accessDenial).toEqual({ reason: 'unknown' });
    });

    it('opens the page without a notice when refreshed /me grants it', async () => {
        const stale = makeMe({ contexts: [context()], permissions: [] });
        const fresh = makeMe({
            contexts: [context()],
            permissions: [
                { scope: 'institute', institute_id: INSTITUTE_ID, keys: ['institute.instructor_applications.view'] },
            ],
        });
        const { router, auth } = setup(stale, fresh);

        await router.push(applicationsPage);

        expect(router.currentRoute.value.name).toBe('institute-instructor-applications');
        expect(auth.accessDenial).toBeNull();
    });

    it('shows the localized notice on the account page and clears it when the page is left', async () => {
        setAuthApi(fakeAuthApi());
        const Root = defineComponent({ render: () => h(RouterView) });
        const { wrapper, router, pinia } = mountWithApp(Root, { locale: 'en' });
        const auth = useAuthStore(pinia);
        auth.user = makeMe();
        auth.denyAccess({ reason: 'feature_disabled', feature: 'guardian_links' });

        await router.push('/account');
        await flushPromises();

        expect(wrapper.text()).toContain('That page could not be opened');
        expect(wrapper.text()).toContain('“Guardian links” is turned off at this institute for now');

        await router.push('/');
        await flushPromises();

        expect(auth.accessDenial).toBeNull();
    });
});

describe('signing out', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
    });

    const staffAndGuardian = makeMe({
        contexts: [context(), { type: 'guardian', key: 'guardian' }],
    });
    const studentOnly = makeMe({ contexts: [context({ roles: ['student'] })] });

    it('chooses the sign-in page of the workspace in use, then of the account', () => {
        expect(signInRouteFor({ meta: { audience: 'learner' } }, staffAndGuardian)).toBe('login');
        expect(signInRouteFor({ meta: { audience: 'staff' } }, studentOnly)).toBe('staff-login');
        expect(signInRouteFor({ meta: {} }, studentOnly)).toBe('login');
        expect(signInRouteFor({ meta: {} }, staffAndGuardian)).toBe('staff-login');
        expect(signInRouteFor({ meta: {} }, null)).toBe('login');
    });

    it.each([
        [`/student/${INSTITUTE_ID}`, 'login'],
        ['/guardian/links/new', 'login'],
        [`/instructor/${INSTITUTE_ID}`, 'staff-login'],
    ])('logs a multi-role account out of %s to %s', async (path, destination) => {
        const endSession = vi.fn().mockResolvedValue(undefined);
        setAuthApi(fakeAuthApi({ endSession }));
        const Page = defineComponent({ render: () => h(PanelLayout, { title: 'Panel' }) });
        const { wrapper, router, pinia } = mountWithApp(Page, { locale: 'en' });
        useAuthStore(pinia).user = staffAndGuardian;
        await router.push(path);
        await flushPromises();

        await wrapper
            .findAll('button')
            .find((button) => button.text() === 'Log out')!
            .trigger('click');
        await flushPromises();

        expect(endSession).toHaveBeenCalledTimes(1);
        // The sign-in pages are loaded lazily.
        await vi.waitFor(() => expect(router.currentRoute.value.name).toBe(destination), { timeout: 5000 });
    });

    it('decides from the account before it is cleared when logging out of the account page', async () => {
        setAuthApi(fakeAuthApi());
        const { wrapper, router, pinia } = mountWithApp(AccountPage, { locale: 'en' });
        const auth = useAuthStore(pinia);
        auth.user = staffAndGuardian;
        await router.push('/account');
        await flushPromises();

        await wrapper.get('button.btn--brand').trigger('click');
        await flushPromises();

        expect(auth.user).toBeNull();
        await vi.waitFor(() => expect(router.currentRoute.value.name).toBe('staff-login'), { timeout: 5000 });
    });
});

describe('focus after panel navigation', () => {
    const Panel = (title: string) =>
        defineComponent({
            render: () =>
                h('div', [
                    h('input', { id: 'filter' }),
                    h('main', { id: 'panel-main', tabindex: '-1', 'aria-labelledby': 'title' }, [
                        h('h1', { id: 'title' }, title),
                    ]),
                ]),
        });

    async function mountRouter() {
        const router = createRouter({
            history: createMemoryHistory(),
            routes: [
                { path: '/one', component: Panel('One') },
                { path: '/two', component: Panel('Two') },
                { path: '/plain', component: defineComponent({ render: () => h('p', 'No panel') }) },
            ],
        });
        installPanelFocus(router);
        const wrapper = mount(defineComponent({ render: () => h(RouterView) }), {
            global: { plugins: [router] },
            attachTo: document.body,
        });
        await router.push('/one');
        await flushPromises();

        return { router, wrapper };
    }

    afterEach(() => {
        document.body.innerHTML = '';
    });

    it('leaves the first page load alone and focuses the new page title region after navigation', async () => {
        const { router, wrapper } = await mountRouter();
        expect(document.activeElement).toBe(document.body);

        await router.push('/two');
        await flushPromises();

        expect(document.activeElement?.id).toBe('panel-main');
        expect(document.activeElement?.textContent).toBe('Two');
        wrapper.unmount();
    });

    it('keeps focus in place for query changes, pages without a panel and open dialogs', async () => {
        const { router, wrapper } = await mountRouter();
        const filter = document.getElementById('filter') as HTMLInputElement;
        filter.focus();

        await router.push('/one?status=open');
        await flushPromises();
        expect(document.activeElement).toBe(filter);

        const dialog = document.createElement('div');
        dialog.setAttribute('aria-modal', 'true');
        document.body.appendChild(dialog);
        await router.push('/two');
        await flushPromises();
        expect(document.activeElement?.id).not.toBe('panel-main');
        dialog.remove();

        await router.push('/plain');
        await flushPromises();
        expect(document.getElementById('panel-main')).toBeNull();
        wrapper.unmount();
    });
});
