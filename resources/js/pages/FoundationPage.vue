<script setup lang="ts">
/**
 * Temporary Phase 1A page proving the Vue ↔ API ↔ i18n wiring.
 * Deliberately unstyled; removed when the approved homepage lands (Phase 1B).
 */
import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

import { ApiError } from '@/api/errors';
import { type ApiMeta, fetchMeta } from '@/api/meta';
import { useLocaleStore } from '@/stores/locale';

type Status = 'loading' | 'ready' | 'error';

const { t } = useI18n();
const localeStore = useLocaleStore();

const status = ref<Status>('loading');
const meta = ref<ApiMeta | null>(null);
const errorMessage = ref('');

let controller: AbortController | null = null;

async function load(): Promise<void> {
    controller?.abort();
    controller = new AbortController();
    status.value = 'loading';

    try {
        meta.value = await fetchMeta(controller.signal);
        status.value = 'ready';
    } catch (error) {
        if (error instanceof DOMException && error.name === 'AbortError') {
            return;
        }

        errorMessage.value =
            error instanceof ApiError && error.message !== ''
                ? error.message
                : t(error instanceof ApiError && error.isNetworkError ? 'errors.network' : 'errors.unexpected');
        status.value = 'error';
    }
}

onMounted(load);

// Re-query so the API's response language follows the chosen language.
watch(() => localeStore.locale, load);

onBeforeUnmount(() => controller?.abort());
</script>

<template>
    <main id="main" class="foundation">
        <h1>{{ t('app.fullName') }}</h1>
        <p>{{ t('foundation.notice') }}</p>

        <section aria-labelledby="language-heading">
            <h2 id="language-heading">{{ t('language.label') }}</h2>
            <div role="group" :aria-label="t('language.choose')">
                <button
                    v-for="code in localeStore.supported"
                    :key="code"
                    type="button"
                    :lang="code"
                    :aria-pressed="localeStore.locale === code"
                    @click="localeStore.setLocale(code)"
                >
                    {{ t(`language.${code}`) }}
                </button>
            </div>
        </section>

        <section aria-labelledby="api-heading" aria-live="polite">
            <h2 id="api-heading">{{ t('foundation.apiHeading') }}</h2>

            <p v-if="status === 'loading'" data-testid="api-loading">{{ t('foundation.checking') }}</p>

            <dl v-else-if="status === 'ready' && meta" data-testid="api-ready">
                <dt>{{ t('foundation.status') }}</dt>
                <dd>{{ t('foundation.connected') }}</dd>
                <dt>{{ t('foundation.apiVersion') }}</dt>
                <dd>{{ meta.api_version }}</dd>
                <dt>{{ t('foundation.responseLanguage') }}</dt>
                <dd>{{ meta.locale }}</dd>
            </dl>

            <div v-else role="alert" data-testid="api-error">
                <p>{{ errorMessage }}</p>
                <button type="button" @click="load">{{ t('foundation.retry') }}</button>
            </div>
        </section>
    </main>
</template>
