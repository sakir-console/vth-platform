import { createPinia } from 'pinia';
import { createApp, watch } from 'vue';
import { createWebHistory } from 'vue-router';

import App from './App.vue';
import { applyLocale, createAppI18n } from './i18n';
import { createAppRouter, visualFixturesEnabled } from './router';
import { useLocaleStore } from './stores/locale';

const app = createApp(App);
const pinia = createPinia();

app.use(pinia);

const localeStore = useLocaleStore(pinia);
const i18n = createAppI18n(localeStore.locale);

watch(
    () => localeStore.locale,
    (locale) => applyLocale(i18n, locale),
    { immediate: true },
);

app.use(i18n);
app.use(createAppRouter(createWebHistory(), { visualFixtures: visualFixturesEnabled() }));

app.mount('#app');
