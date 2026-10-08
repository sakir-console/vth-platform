import { flushPromises } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';

import AuthLayout from '@/layouts/AuthLayout.vue';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { setAuthApi, useAuthStore } from '@/stores/auth';
import { fakeAuthApi, makeMe } from '@/test-utils/auth';
import { mountWithApp } from '@/test-utils/mount';

beforeEach(() => {
    vi.stubGlobal('scrollTo', vi.fn());
    setAuthApi(fakeAuthApi());
});

describe('links into the user guide', () => {
    it('the sign-in pages’ “Get help” opens the guide, no longer marked as coming soon', () => {
        const { wrapper } = mountWithApp(AuthLayout, { slots: { default: 'ফর্ম' } });
        const link = wrapper.findAll('.auth__help a').find((candidate) => candidate.text().includes('সহায়তা নিন'));

        expect(link?.attributes('href')).toBe('/help');
        expect(link?.attributes('aria-disabled')).toBeUndefined();
        expect(link?.attributes('data-coming-soon')).toBeUndefined();
        expect(link?.text()).toBe('সহায়তা নিন');
        expect(wrapper.find('[data-coming-soon]').exists()).toBe(false);
    });

    it('reads “Get help” in English', () => {
        const { wrapper } = mountWithApp(AuthLayout, { slots: { default: 'Form' }, locale: 'en' });

        expect(wrapper.get('.auth__help a[href="/help"]').text()).toBe('Get help');
    });

    it('the panel header has a Help link beside the account controls', async () => {
        const { wrapper, pinia, router } = mountWithApp(PanelLayout, { props: { title: 'প্যানেল' } });
        useAuthStore(pinia).user = makeMe();
        await router.push('/account');
        await flushPromises();
        await nextTick();

        const help = wrapper.get('a.panel-header__help');
        expect(help.attributes('href')).toBe('/help');
        expect(help.text()).toBe('সাহায্য');
        expect(help.get('svg').attributes('aria-hidden')).toBe('true');
        expect(help.element.nextElementSibling?.classList.contains('panel-header__tools')).toBe(true);
        expect(wrapper.get('.panel-header__tools').text()).toContain('আমার অ্যাকাউন্ট');
    });

    it('the panel header’s Help link is there before signing in too (institute registration)', () => {
        const { wrapper } = mountWithApp(PanelLayout, { props: { title: 'Register' }, locale: 'en' });

        expect(wrapper.get('a.panel-header__help').text()).toBe('Help');
    });
});
