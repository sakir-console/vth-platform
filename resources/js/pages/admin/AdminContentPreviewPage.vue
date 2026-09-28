<script setup lang="ts">
/**
 * A lesson version as learners will see it, rendered by the library's
 * `LessonView`, in Bangla or English. The API answers in Bangla when the
 * version is not complete in English (§5.10), and says which languages it
 * has. Media come from the studio's own media route.
 */
import '@css/panel/authoring.css';

import { computed, onMounted, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';

import type { Locale } from '@/api/contentTypes';
import LessonView from '@/components/lesson/LessonView.vue';
import LoadState from '@/components/panel/LoadState.vue';
import { useContentApi } from '@/composables/useContentApi';
import { useLoader } from '@/composables/useLoader';
import { useAdminNav } from '@/composables/usePanelNav';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';

const LOCALES: readonly Locale[] = ['bn', 'en'];

const { t, locale } = useI18n();
const route = useRoute();
const api = useContentApi();
const nav = useAdminNav();
const legendId = useId();

const versionId = computed(() => String(route.params.contentVersionId));
const requested = ref<Locale>(locale.value === 'en' ? 'en' : 'bn');

const { data, loading, error, run } = useLoader((signal) => api.preview(versionId.value, requested.value, signal), {
    scope: useRouteScope('contentVersionId'),
});

const title = computed(() =>
    data.value ? t('authoring.preview.title', { title: data.value.title }) : t('authoring.preview.loading'),
);
/**
 * English was asked for but the version is only complete in Bangla. When the
 * interface is in English, `LessonView` already says so; this covers a
 * Bangla interface, where it would stay silent.
 */
const onlyBangla = computed(
    () =>
        data.value !== null &&
        requested.value === 'en' &&
        data.value.locale !== 'en' &&
        data.value.locale === locale.value,
);

function choose(value: Locale): void {
    if (value !== requested.value) {
        requested.value = value;
        void run();
    }
}

onMounted(run);
</script>

<template>
    <PanelLayout :title="title" :nav="nav" :nav-label="t('admin.navLabelContent')">
        <template #back>
            <RouterLink
                class="panel-back"
                :to="{ name: 'admin-content-version', params: { contentVersionId: versionId } }"
                >{{ t('authoring.preview.back') }}</RouterLink
            >
        </template>

        <!-- The card gives the spacing; the fieldset inside it keeps the plain choice-group layout. -->
        <div class="panel-card">
            <fieldset class="p-choice" :aria-labelledby="legendId" data-testid="preview-locale">
                <legend :id="legendId">{{ t('authoring.preview.language') }}</legend>
                <label v-for="entry in LOCALES" :key="entry">
                    <input
                        type="radio"
                        name="preview-locale"
                        :value="entry"
                        :checked="requested === entry"
                        @change="choose(entry)"
                    />
                    <span>{{ t(`lessons.languages.${entry}`) }}</span>
                </label>
            </fieldset>
        </div>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="data">
                <p v-if="onlyBangla" class="p-note" role="status">{{ t('authoring.preview.onlyBangla') }}</p>
                <LessonView :delivery="data" />
            </template>
        </LoadState>
    </PanelLayout>
</template>
