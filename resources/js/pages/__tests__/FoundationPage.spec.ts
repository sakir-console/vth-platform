import { flushPromises, mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import { beforeEach, describe, expect, it, vi } from 'vitest';

import { ApiError } from '@/api/errors';
import { createAppI18n } from '@/i18n';
import { useLocaleStore } from '@/stores/locale';

const fetchMeta = vi.hoisted(() => vi.fn());

vi.mock('@/api/meta', () => ({ fetchMeta }));

import FoundationPage from '../FoundationPage.vue';

const meta = { api_version: 'v1', locale: 'bn', default_locale: 'bn', supported_locales: [] };

function mountPage() {
    const pinia = createPinia();
    setActivePinia(pinia);

    return mount(FoundationPage, { global: { plugins: [pinia, createAppI18n()] } });
}

describe('FoundationPage', () => {
    beforeEach(() => {
        window.localStorage.clear();
        fetchMeta.mockReset();
    });

    it('shows a loading state, then the API metadata', async () => {
        fetchMeta.mockResolvedValue(meta);

        const wrapper = mountPage();
        expect(wrapper.find('[data-testid="api-loading"]').exists()).toBe(true);

        await flushPromises();

        expect(wrapper.find('[data-testid="api-ready"]').text()).toContain('v1');
        expect(wrapper.text()).toContain('সংযুক্ত');
    });

    it('shows the localized server message and retries on request', async () => {
        fetchMeta.mockRejectedValueOnce(new ApiError(503, 'server.unavailable', 'সেবাটি সাময়িকভাবে বন্ধ আছে।'));
        fetchMeta.mockResolvedValueOnce(meta);

        const wrapper = mountPage();
        await flushPromises();

        const alert = wrapper.find('[role="alert"]');
        expect(alert.text()).toContain('সেবাটি সাময়িকভাবে বন্ধ আছে।');

        await alert.find('button').trigger('click');
        await flushPromises();

        expect(fetchMeta).toHaveBeenCalledTimes(2);
        expect(wrapper.find('[data-testid="api-ready"]').exists()).toBe(true);
    });

    it('uses a client translation for network failures', async () => {
        fetchMeta.mockRejectedValue(ApiError.network(new TypeError('Failed to fetch')));

        const wrapper = mountPage();
        await flushPromises();

        expect(wrapper.find('[role="alert"]').text()).toContain('সার্ভারের সঙ্গে সংযোগ করা যায়নি');
    });

    it('re-queries the API when the language changes', async () => {
        fetchMeta.mockResolvedValue(meta);

        mountPage();
        await flushPromises();

        useLocaleStore().setLocale('en');
        await flushPromises();

        expect(fetchMeta).toHaveBeenCalledTimes(2);
    });

    it('aborts an in-flight request when unmounted', async () => {
        let received: AbortSignal | undefined;
        fetchMeta.mockImplementation((signal?: AbortSignal) => {
            received = signal;

            return new Promise(() => {});
        });

        const wrapper = mountPage();
        await flushPromises();
        wrapper.unmount();

        expect(received?.aborted).toBe(true);
    });
});
