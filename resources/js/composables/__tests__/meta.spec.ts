import { flushPromises } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h, nextTick, withDirectives } from 'vue';
import { RouterView } from 'vue-router';

import { vReveal } from '@/directives/reveal';
import { useLocaleStore } from '@/stores/locale';
import { mountWithApp } from '@/test-utils/mount';

import { useDocumentMeta } from '../useDocumentMeta';

describe('useDocumentMeta', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
        document.head.innerHTML = '';
    });

    it('follows the route and the interface language', async () => {
        const Shell = defineComponent({
            setup() {
                useDocumentMeta();

                return () => h(RouterView);
            },
        });

        const { router, i18n } = mountWithApp(Shell);

        await router.push('/login');
        await flushPromises();

        expect(document.title).toBe('লগইন — ভিটিএইচ');
        expect(document.documentElement.lang).toBe('bn');
        expect(document.head.querySelector('meta[property="og:locale"]')?.getAttribute('content')).toBe('bn_BD');

        useLocaleStore().setLocale('en');
        i18n.global.locale.value = 'en';
        await nextTick();

        expect(document.title).toBe('Log in — VTH');
        expect(document.documentElement.lang).toBe('en');
        expect(document.head.querySelector('meta[name="description"]')?.getAttribute('content')).toContain(
            'mobile number',
        );
        expect(document.head.querySelector('meta[property="og:title"]')?.getAttribute('content')).toBe('Log in — VTH');
        expect(document.head.querySelector('meta[property="og:locale"]')?.getAttribute('content')).toBe('en_GB');

        await router.push('/missing');
        await flushPromises();
        expect(document.title).toBe('Page not found — VTH');
    });
});

describe('v-reveal', () => {
    it('reveals immediately without IntersectionObserver and survives class re-patching', async () => {
        const Host = defineComponent({
            props: { active: Boolean },
            setup(props) {
                return () =>
                    withDirectives(h('div', { class: ['reveal', { 'is-active': props.active }] }), [[vReveal, 90]]);
            },
        });

        const { wrapper } = mountWithApp(Host, { props: { active: false } });

        expect(wrapper.classes()).toContain('is-in');
        expect((wrapper.element as HTMLElement).style.getPropertyValue('--reveal-delay')).toBe('90ms');

        await wrapper.setProps({ active: true });

        expect(wrapper.classes()).toContain('is-active');
        expect(wrapper.classes()).toContain('is-in');
    });
});
