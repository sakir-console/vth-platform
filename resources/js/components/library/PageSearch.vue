<script setup lang="ts">
/**
 * Finds the topics, problems and lessons on one textbook page. Page numbers
 * typed with Bengali digits are accepted and normalised before searching.
 */
import '@css/panel/lesson.css';

import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

import FormField from '@/components/panel/FormField.vue';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { toLatinDigits } from '@/utils/digits';

const props = defineProps<{ modelValue: number | null }>();
const emit = defineEmits<{ search: [page: number | null] }>();

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();
const text = ref('');
const error = ref('');

watch(
    () => props.modelValue,
    (page) => {
        text.value = page === null ? '' : formatInteger(page);
        error.value = '';
    },
    { immediate: true },
);

function submit(): void {
    const value = toLatinDigits(text.value.trim());

    if (value === '') {
        error.value = '';
        emit('search', null);

        return;
    }

    const page = /^\d{1,3}$/.test(value) ? Number(value) : 0;

    if (page < 1 || page > 999) {
        error.value = t('lessons.search.invalid');

        return;
    }

    error.value = '';
    emit('search', page);
}

function clear(): void {
    text.value = '';
    error.value = '';
    emit('search', null);
}
</script>

<template>
    <form class="panel-card" role="search" novalidate data-testid="page-search" @submit.prevent="submit">
        <div class="library-search">
            <FormField
                v-slot="{ id, describedBy, invalid }"
                :label="t('lessons.search.label')"
                :hint="t('lessons.search.hint')"
                :error="error"
            >
                <input
                    :id="id"
                    v-model="text"
                    class="p-field__control"
                    name="textbook_page"
                    inputmode="numeric"
                    autocomplete="off"
                    maxlength="3"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid ? 'true' : undefined"
                />
            </FormField>
            <div class="p-actions">
                <button type="submit" class="btn btn--brand btn--sm">{{ t('lessons.search.submit') }}</button>
                <button v-if="modelValue !== null" type="button" class="btn btn--ghost btn--sm" @click="clear">
                    {{ t('lessons.search.clear') }}
                </button>
            </div>
        </div>
    </form>
</template>
