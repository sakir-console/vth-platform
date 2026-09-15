<script setup lang="ts">
/**
 * Chooses one file and checks type and size before sending it. The server
 * inspects the actual content again and is the only authority.
 */
import { ref } from 'vue';
import { useI18n } from 'vue-i18n';

import type { DocumentLimits } from '@/api/institutes';

import FormField from './FormField.vue';

const ACCEPTED = ['pdf', 'jpg', 'jpeg', 'png'];

const props = withDefaults(defineProps<{ limits: DocumentLimits; count: number; busy?: boolean; error?: string }>(), {
    busy: false,
    error: '',
});

const emit = defineEmits<{ upload: [file: File] }>();

const { t } = useI18n();
const input = ref<HTMLInputElement | null>(null);
const file = ref<File | null>(null);
const localError = ref('');

function choose(event: Event): void {
    const chosen = (event.target as HTMLInputElement).files?.[0] ?? null;
    localError.value = '';
    file.value = null;

    if (chosen === null) {
        return;
    }

    const extension = chosen.name.split('.').pop()?.toLowerCase() ?? '';

    if (!ACCEPTED.includes(extension)) {
        localError.value = t('applications.documents.invalidType');
    } else if (chosen.size > props.limits.max_document_bytes) {
        localError.value = t('applications.documents.tooLarge');
    } else {
        file.value = chosen;
    }
}

function submit(): void {
    if (file.value !== null) {
        emit('upload', file.value);
    }
}

function reset(): void {
    file.value = null;
    localError.value = '';

    if (input.value !== null) {
        input.value.value = '';
    }
}

defineExpose({ reset });
</script>

<template>
    <p v-if="count >= limits.max_documents" class="p-note">{{ t('applications.documents.limitReached') }}</p>
    <form v-else class="p-form" novalidate @submit.prevent="submit">
        <FormField
            v-slot="{ id, describedBy, invalid }"
            :label="t('applications.documents.choose')"
            :error="localError || error"
        >
            <input
                :id="id"
                ref="input"
                class="p-field__control"
                type="file"
                name="file"
                accept=".pdf,.jpg,.jpeg,.png,application/pdf,image/jpeg,image/png"
                :aria-describedby="describedBy"
                :aria-invalid="invalid ? 'true' : undefined"
                @change="choose"
            />
        </FormField>
        <div class="p-actions">
            <button
                type="submit"
                class="btn btn--brand btn--sm"
                :disabled="busy || file === null"
                :aria-busy="busy ? 'true' : undefined"
            >
                {{ busy ? t('applications.documents.uploading') : t('applications.documents.upload') }}
            </button>
        </div>
    </form>
</template>
