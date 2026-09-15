<script setup lang="ts">
/**
 * Search the institutes that accept instructors by name or EIIN and choose
 * one. Results are an ordinary radio group, so keyboard and screen-reader
 * users choose the same way as with any form control. The chosen institute
 * is only the application's target; the server validates it again.
 */
import { computed, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';

import type { DirectoryInstitute, DirectoryPurpose } from '@/api/instructors';
import { useInstructorApi } from '@/composables/useInstructorApi';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { errorMessageOf, fieldErrorsOf } from '@/utils/apiErrors';
import { localizedName } from '@/utils/institutes';
import { instituteLocation } from '@/utils/instructors';

import FormField from './FormField.vue';

/** `purpose` lists only institutes whose matching feature is enabled; the server refuses a disabled one again. */
const props = withDefaults(defineProps<{ error?: string; purpose?: DirectoryPurpose }>(), {
    error: '',
    purpose: 'instructor',
});

const model = defineModel<DirectoryInstitute | null>({ required: true });

const { t, locale } = useI18n();
const { formatNumber } = useLocaleFormat();
const api = useInstructorApi();

const query = ref('');
const results = ref<DirectoryInstitute[] | null>(null);
const searching = ref(false);
const searchError = ref('');
const legendId = useId();

const resultStatus = computed(() => {
    if (results.value === null) {
        return '';
    }

    return results.value.length === 0
        ? t('instructors.directory.empty')
        : t('instructors.directory.count', { count: formatNumber(results.value.length) });
});

function nameOf(institute: DirectoryInstitute): string {
    return localizedName(locale.value, institute.name, institute.name_en);
}

async function search(): Promise<void> {
    searchError.value = '';
    const term = query.value.trim();

    if (term === '') {
        searchError.value = t('instructors.directory.queryRequired');

        return;
    }

    searching.value = true;

    try {
        results.value = await api.searchDirectory(term, props.purpose);
    } catch (failure) {
        results.value = null;
        searchError.value = fieldErrorsOf(failure).q ?? errorMessageOf(failure, t);
    } finally {
        searching.value = false;
    }
}
</script>

<template>
    <div class="p-directory">
        <FormField
            v-slot="{ id, describedBy, invalid }"
            :label="t('instructors.directory.label')"
            :hint="t('instructors.directory.hint')"
            :error="searchError || error"
        >
            <div class="p-directory__search">
                <input
                    :id="id"
                    v-model="query"
                    class="p-field__control"
                    type="search"
                    name="institute_search"
                    maxlength="100"
                    autocomplete="off"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid ? 'true' : undefined"
                    @keydown.enter.prevent="search"
                />
                <button
                    type="button"
                    class="btn btn--ghost"
                    :disabled="searching"
                    :aria-busy="searching ? 'true' : undefined"
                    @click="search"
                >
                    {{ searching ? t('instructors.directory.searching') : t('panel.common.search') }}
                </button>
            </div>
        </FormField>

        <p class="p-note" role="status" aria-live="polite">{{ resultStatus }}</p>

        <fieldset v-if="results && results.length" class="p-choice p-choice--stacked" :aria-labelledby="legendId">
            <legend :id="legendId">{{ t('instructors.directory.resultsLegend') }}</legend>
            <label v-for="institute in results" :key="institute.id">
                <input
                    type="radio"
                    name="requested_institute_id"
                    :value="institute.id"
                    :checked="model?.id === institute.id"
                    @change="model = institute"
                />
                <span>
                    <strong>{{ nameOf(institute) }}</strong>
                    <span class="p-facts__meta"
                        >{{ instituteLocation(institute, t) }} · {{ t(`panel.instituteTypes.${institute.type}`) }}</span
                    >
                </span>
            </label>
        </fieldset>

        <p v-if="model" class="p-note">{{ t('instructors.directory.selected', { name: nameOf(model) }) }}</p>
    </div>
</template>
