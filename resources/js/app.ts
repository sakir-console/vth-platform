import { createPinia } from 'pinia';
import { createApp, watch } from 'vue';
import { createWebHistory } from 'vue-router';

import App from './App.vue';
import { applyLocale, createAppI18n } from './i18n';
import { createAppRouter } from './router';
import { installPanelFocus } from './router/focus';
import { installAuthGuards } from './router/guards';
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

const router = createAppRouter(createWebHistory());

installAuthGuards(router, pinia);
installPanelFocus(router);

app.use(i18n);
app.use(router);

app.mount('#app');
