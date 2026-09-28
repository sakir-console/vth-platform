<script setup lang="ts">
/**
 * Modal confirmation with optional fields. Focus moves into the dialog, stays
 * there while it is open and returns afterwards; Escape cancels.
 */
import { ref, toRef, useId } from 'vue';
import { useI18n } from 'vue-i18n';

import { useFocusTrap } from '@/composables/useFocusTrap';

import PanelAlert from './PanelAlert.vue';

const props = withDefaults(
    defineProps<{
        open: boolean;
        title: string;
        text?: string;
        confirmLabel: string;
        busy?: boolean;
        danger?: boolean;
        error?: string;
    }>(),
    { text: '', busy: false, danger: false, error: '' },
);

const emit = defineEmits<{ close: []; confirm: [] }>();

const { t } = useI18n();
const dialog = ref<HTMLElement | null>(null);
const titleId = useId();
const textId = useId();

useFocusTrap(dialog, toRef(props, 'open'));

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && !props.busy) {
        emit('close');
    }
}
</script>

<template>
    <div v-if="open" class="p-dialog-backdrop" @keydown="onKeydown">
        <div
            ref="dialog"
            class="p-dialog"
            role="dialog"
            aria-modal="true"
            :aria-labelledby="titleId"
            :aria-describedby="text ? textId : undefined"
        >
            <h2 :id="titleId" class="p-dialog__title">{{ title }}</h2>
            <p v-if="text" :id="textId">{{ text }}</p>
            <PanelAlert v-if="error" :message="error" />

            <form class="p-form" novalidate @submit.prevent.stop="emit('confirm')">
                <slot />
                <div class="p-actions">
                    <button
                        type="submit"
                        class="btn"
                        :class="danger ? 'btn--danger' : 'btn--brand'"
                        :disabled="busy"
                        :aria-busy="busy ? 'true' : undefined"
                    >
                        {{ confirmLabel }}
                    </button>
                    <button type="button" class="btn btn--ghost" :disabled="busy" @click="emit('close')">
                        {{ t('panel.common.cancel') }}
                    </button>
                </div>
            </form>
        </div>
    </div>
</template>
