import { mount } from '@vue/test-utils';
import { createPinia, setActivePinia } from 'pinia';
import type { Component } from 'vue';
import { createMemoryHistory } from 'vue-router';

import { type AppLocale, createAppI18n } from '@/i18n';
import { createAppRouter } from '@/router';

type MountOptions = Parameters<typeof mount>[1] & { locale?: AppLocale };

/** Mount a component with the application's Pinia, i18n and (memory) router. */
export function mountWithApp(component: Component, options: MountOptions = {}) {
    const { locale = 'bn', global = {}, ...rest } = options;
    const pinia = createPinia();

    setActivePinia(pinia);

    const i18n = createAppI18n(locale);
    const router = createAppRouter(createMemoryHistory());

    return {
        wrapper: mount(component, {
            ...rest,
            global: { ...global, plugins: [pinia, i18n, router, ...(global.plugins ?? [])] },
        }),
        i18n,
        router,
        pinia,
    };
}
