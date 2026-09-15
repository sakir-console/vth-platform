<script setup lang="ts">
/**
 * Label, hint and error for one control. The slot receives the control id,
 * the ids that describe it and whether it is invalid.
 */
import { computed, useId } from 'vue';
import { useI18n } from 'vue-i18n';

const props = withDefaults(
    defineProps<{ label: string; error?: string; hint?: string; optional?: boolean; full?: boolean }>(),
    { error: '', hint: '', optional: false, full: false },
);

const { t } = useI18n();
const id = useId();
const hintId = useId();
const errorId = useId();

const slotProps = computed(() => ({
    id,
    describedBy: [props.hint ? hintId : '', errorId].filter(Boolean).join(' '),
    invalid: props.error !== '',
}));
</script>

<template>
    <div class="p-field" :class="{ 'is-invalid': error, 'p-form__full': full }">
        <label class="p-field__label" :for="id"
            >{{ label
            }}<span v-if="optional" class="p-field__optional"> ({{ t('panel.common.optional') }})</span></label
        >
        <slot v-bind="slotProps" />
        <span v-if="hint" :id="hintId" class="p-field__hint">{{ hint }}</span>
        <span :id="errorId" class="p-field__error">{{ error }}</span>
    </div>
</template>
