import { watchEffect } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute } from 'vue-router';

import { DEFAULT_LOCALE, isSupportedLocale, LOCALE_TAGS } from '@/i18n';

export type MetaKey =
    | 'home'
    | 'login'
    | 'staffLogin'
    | 'account'
    | 'accountPassword'
    | 'instituteRegistration'
    | 'applications'
    | 'adminPanel'
    | 'contentPanel'
    | 'institutePanel'
    | 'instructorRegistration'
    | 'instructorApplications'
    | 'instructorPanel'
    | 'guardianRegistration'
    | 'guardianPanel'
    | 'studentPanel'
    | 'help'
    | 'notFound';

function setMeta(attribute: 'name' | 'property', key: string, content: string): void {
    let element = document.head.querySelector<HTMLMetaElement>(`meta[${attribute}="${key}"]`);

    if (element === null) {
        element = document.createElement('meta');
        element.setAttribute(attribute, key);
        document.head.appendChild(element);
    }

    element.setAttribute('content', content);
}

/**
 * Keeps the document title, description, Open Graph tags and <html lang> in
 * step with the current route and interface language. The server renders the
 * Bangla values for the first paint; this updates them after navigation or a
 * language change.
 */
export function useDocumentMeta(): void {
    const route = useRoute();
    const { t, locale } = useI18n();

    watchEffect(() => {
        const key: MetaKey = route.meta.metaKey ?? 'notFound';
        const current = isSupportedLocale(locale.value) ? locale.value : DEFAULT_LOCALE;
        const title = t(`meta.${key}.title`);
        const description = t(`meta.${key}.description`);

        document.title = title;
        document.documentElement.lang = current;
        setMeta('name', 'description', description);
        setMeta('property', 'og:title', title);
        setMeta('property', 'og:description', description);
        setMeta('property', 'og:locale', LOCALE_TAGS[current].openGraph);
    });
}
