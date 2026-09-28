import { flushPromises, mount } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h, withDirectives } from 'vue';
import { RouterView } from 'vue-router';

import { ApiError } from '@/api/errors';
import type { InstituteAdminView } from '@/api/institutes';
import type { InstructorApi } from '@/api/instructors';
import LoadState from '@/components/panel/LoadState.vue';
import { setInstituteApi } from '@/composables/useInstituteApi';
import { setInstructorApi } from '@/composables/useInstructorApi';
import { vScrollRegion } from '@/directives/scrollRegion';
import InstituteInstructorNewPage from '@/pages/institute/InstituteInstructorNewPage.vue';
import InstituteOverviewPage from '@/pages/institute/InstituteOverviewPage.vue';
import { setAuthApi, useAuthStore } from '@/stores/auth';
import { apiError, fakeAuthApi, makeMe } from '@/test-utils/auth';
import { fakeInstituteApi, makeInstituteView } from '@/test-utils/institutes';
import { fakeInstructorApi } from '@/test-utils/instructors';
import { mountWithApp } from '@/test-utils/mount';

const A = '01JABCDEFGHJKMNPQRSTVWXYZA';
const B = '01JABCDEFGHJKMNPQRSTVWXYZB';
const C = '01JABCDEFGHJKMNPQRSTVWXYZC';

const Root = defineComponent({ render: () => h(RouterView) });

type InstructorAccountResult = Awaited<ReturnType<InstructorApi['createAccount']>>;

function deferred<T>() {
    let resolve!: (value: T) => void;
    let reject!: (reason: unknown) => void;
    const promise = new Promise<T>((done, fail) => {
        resolve = done;
        reject = fail;
    });

    return { promise, resolve, reject };
}

describe('LoadState actions', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
    });

    it('explains a paused feature, offers the account instead of a retry and refreshes /me', async () => {
        const me = vi.fn().mockResolvedValue(makeMe());
        setAuthApi(fakeAuthApi({ me }));
        const { wrapper, pinia } = mountWithApp(LoadState, {
            locale: 'en',
            props: { loading: false, error: null },
        });
        useAuthStore(pinia).user = makeMe();
        useAuthStore(pinia).status = 'authenticated';

        await wrapper.setProps({ error: apiError(403, 'institute.feature_disabled', { feature: 'guardian_links' }) });
        await flushPromises();

        expect(wrapper.text()).toContain('VTH has turned off “Guardian links” at this institute for now.');
        expect(wrapper.find('button').exists()).toBe(false);
        expect(wrapper.get('a').attributes('href')).toBe('/account');
        expect(wrapper.get('a').text()).toBe('Go to my account');
        expect(me).toHaveBeenCalledTimes(1);
    });

    it.each([
        [
            apiError(403, 'institute.membership_inactive'),
            'Your membership of this institute, or the institute itself, is not active.',
        ],
        [apiError(403, 'auth.forbidden'), 'You do not have permission to do this.'],
        [apiError(404, 'resource.not_found'), 'We could not find this, or you do not have access to it.'],
    ])('gives a refusal or missing record a way back rather than a blind retry', (error, message) => {
        setAuthApi(fakeAuthApi());
        const { wrapper } = mountWithApp(LoadState, { locale: 'en', props: { loading: false, error } });

        expect(wrapper.text()).toContain(message);
        expect(wrapper.find('button').exists()).toBe(false);
        expect(wrapper.get('a').attributes('href')).toBe('/account');
    });

    it('keeps retry for network and server failures and a sign-in link for an ended session', async () => {
        setAuthApi(fakeAuthApi());
        const network = mountWithApp(LoadState, {
            locale: 'en',
            props: { loading: false, error: new ApiError(0, 'client.network_error', '') },
        }).wrapper;
        await network.get('button').trigger('click');
        expect(network.emitted('retry')).toHaveLength(1);

        const server = mountWithApp(LoadState, {
            locale: 'en',
            props: { loading: false, error: apiError(503, 'server.unavailable') },
        }).wrapper;
        expect(server.get('button').text()).toBe('Try again');

        const { wrapper, router } = mountWithApp(LoadState, {
            locale: 'en',
            props: { loading: false, error: apiError(401, 'auth.unauthenticated') },
        });
        await router.push(`/student/${A}`);
        await flushPromises();
        expect(wrapper.text()).toContain('Your session has ended.');
        expect(wrapper.get('a').attributes('href')).toBe(`/login?redirect=/student/${A}`);
    });
});

describe('table scroll regions', () => {
    afterEach(() => {
        vi.restoreAllMocks();
    });

    function mountTable(caption: boolean, scrollWidth: number) {
        vi.spyOn(HTMLElement.prototype, 'scrollWidth', 'get').mockReturnValue(scrollWidth);
        vi.spyOn(HTMLElement.prototype, 'clientWidth', 'get').mockReturnValue(300);

        return mount(
            defineComponent({
                render: () =>
                    withDirectives(
                        h('div', { class: 'data-table-wrap' }, [
                            h('table', [caption ? h('caption', 'Members') : null]),
                        ]),
                        [[vScrollRegion]],
                    ),
            }),
        );
    }

    it('makes an overflowing table a focusable region named by its caption and adds no tab stop otherwise', () => {
        const wide = mountTable(true, 600).get('.data-table-wrap');
        expect(wide.attributes()).toMatchObject({ tabindex: '0', role: 'region', 'aria-label': 'Members' });

        expect(mountTable(true, 300).get('.data-table-wrap').attributes('tabindex')).toBeUndefined();
        expect(mountTable(false, 600).get('.data-table-wrap').attributes('role')).toBeUndefined();
    });

    it('marks the edge that hides columns, for the scroll shadow, and follows the scroll position', async () => {
        const wrapper = mountTable(true, 600);
        const wrap = wrapper.get('.data-table-wrap');
        const element = wrap.element as HTMLElement;
        let scrolled = 0;
        Object.defineProperty(element, 'scrollLeft', { configurable: true, get: () => scrolled });

        // At the start the row actions at the end are hidden.
        expect(wrap.attributes()).toHaveProperty('data-more-end');
        expect(wrap.attributes()).not.toHaveProperty('data-more-start');

        scrolled = 150;
        await wrap.trigger('scroll');
        expect(wrap.attributes()).toHaveProperty('data-more-start');
        expect(wrap.attributes()).toHaveProperty('data-more-end');

        scrolled = 300;
        await wrap.trigger('scroll');
        expect(wrap.attributes()).toHaveProperty('data-more-start');
        expect(wrap.attributes()).not.toHaveProperty('data-more-end');

        // A table that fits marks neither edge.
        const fits = mountTable(true, 300).get('.data-table-wrap');
        expect(fits.attributes()).not.toHaveProperty('data-more-start');
        expect(fits.attributes()).not.toHaveProperty('data-more-end');

        // The scroll listener goes with the table.
        wrapper.unmount();
        scrolled = 0;
        element.dispatchEvent(new Event('scroll'));
        expect(element.hasAttribute('data-more-start')).toBe(true);
    });
});

describe('switching records within a page', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
        setAuthApi(fakeAuthApi());
    });

    afterEach(() => {
        setInstituteApi(null);
        setInstructorApi(null);
        document.body.innerHTML = '';
    });

    it('never shows institute A under B when A answers last, and shows only the refusal for an unauthorised C', async () => {
        const answers: Record<string, ReturnType<typeof deferred<InstituteAdminView>>> = {
            [A]: deferred<InstituteAdminView>(),
            [B]: deferred<InstituteAdminView>(),
            [C]: deferred<InstituteAdminView>(),
        };
        const calls: { id: string; signal: AbortSignal }[] = [];
        const api = fakeInstituteApi({
            getInstitute: vi.fn((id: string, signal: AbortSignal) => {
                calls.push({ id, signal });

                return answers[id]!.promise;
            }),
        });
        setInstituteApi(api);
        // Rendered by the router, as in the app, so the page mounts for a resolved route.
        const { wrapper, router } = mountWithApp(Root, { locale: 'en' });
        await router.push(`/institute/${A}`);
        await flushPromises();
        expect(wrapper.findComponent(InstituteOverviewPage).exists()).toBe(true);

        answers[A]!.resolve(makeInstituteView({ id: A, name: 'Institute A' }));
        await flushPromises();
        expect(wrapper.text()).toContain('Institute A');

        await router.push(`/institute/${C}`);
        await router.push(`/institute/${B}`);
        await flushPromises();
        expect(wrapper.text()).not.toContain('Institute A');
        expect(calls.map((call) => [call.id, call.signal.aborted])).toEqual([
            [A, false],
            [C, true],
            [B, false],
        ]);

        answers[B]!.resolve(makeInstituteView({ id: B, name: 'Institute B' }));
        await flushPromises();
        answers[C]!.resolve(makeInstituteView({ id: C, name: 'Late institute C' }));
        await flushPromises();
        expect(wrapper.text()).toContain('Institute B');
        expect(wrapper.text()).not.toContain('Late institute C');

        answers[C] = deferred<InstituteAdminView>();
        await router.push(`/institute/${C}`);
        answers[C]!.reject(apiError(403, 'auth.forbidden'));
        await flushPromises();
        expect(wrapper.text()).not.toContain('Institute B');
        expect(wrapper.text()).toContain('You do not have permission to do this.');
        // The header still has its language and theme buttons; the refusal offers no retry.
        expect(wrapper.findAll('button').some((button) => button.text() === 'Try again')).toBe(false);
        expect(wrapper.findAll('a').some((link) => link.text() === 'Go to my account')).toBe(true);
    });

    it('clears a draft for another institute and drops a temporary password that arrives after switching', async () => {
        const created = deferred<InstructorAccountResult>();
        const createAccount = vi.fn().mockReturnValue(created.promise);
        setInstructorApi(fakeInstructorApi({ createAccount }));
        const { wrapper, router } = mountWithApp(Root, { locale: 'en', attachTo: document.body });
        await router.push(`/institute/${A}/instructors/new`);
        await flushPromises();
        expect(wrapper.findComponent(InstituteInstructorNewPage).exists()).toBe(true);

        await wrapper.get('input[name="display_name"]').setValue('Nasrin');
        await wrapper.get('input[name="phone"]').setValue('01955555555');
        await wrapper.get('input[name="current_password"]').setValue('admin pass phrase');
        await wrapper.get('form').trigger('submit');
        expect(createAccount).toHaveBeenCalledWith(A, expect.objectContaining({ display_name: 'Nasrin' }));

        await router.push(`/institute/${B}/instructors/new`);
        await flushPromises();
        expect((wrapper.get('input[name="display_name"]').element as HTMLInputElement).value).toBe('');

        created.resolve({
            membership: { user: { display_name: 'Nasrin' } },
            credentials: { temporary_password: 'Kq7mPz3xRt9wHb2N', expires_at: '2026-09-20T00:00:00Z' },
        } as unknown as InstructorAccountResult);
        await flushPromises();

        expect(document.body.textContent).not.toContain('Kq7mPz3xRt9wHb2N');
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
    });
});
