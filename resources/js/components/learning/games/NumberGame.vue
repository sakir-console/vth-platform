<script setup lang="ts">
/**
 * A whole-number answer. Bengali and Latin digits are both accepted and
 * shown in the interface's digits; the answer is sent with Latin digits and
 * the server normalises it again (§6.5).
 */
import '@css/panel/learning.css';

import { useId } from 'vue';
import { useI18n } from 'vue-i18n';

import type { CheckQuestionView } from '@/api/learning';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { toLatinDigits } from '@/utils/digits';

defineProps<{ question: CheckQuestionView; modelValue: string; disabled?: boolean }>();
const emit = defineEmits<{ 'update:modelValue': [value: string] }>();

const { t } = useI18n();
const { formatDigits } = useLocaleFormat();
const inputId = useId();
const hintId = useId();

/** Keeps a leading minus and at most five digits, in the interface's digits. */
function onInput(event: Event): void {
    const input = event.target as HTMLInputElement;
    const latin = toLatinDigits(input.value).replace(/[−–]/g, '-');
    const negative = latin.trimStart().startsWith('-');
    const digits = latin.replace(/\D/g, '').slice(0, 5);
    const value = formatDigits(`${negative ? '-' : ''}${digits}`);

    input.value = value;
    emit('update:modelValue', value);
}
</script>

<template>
    <fieldset class="learn-game" data-testid="game-number">
        <legend class="learn-game__prompt" :lang="question.lang">{{ question.prompt }}</legend>
        <p class="learn-game__hint">{{ t('learning.games.number') }}</p>
        <div class="p-field learn-number">
            <label class="p-field__label" :for="inputId">{{ t('learning.check.numberLabel') }}</label>
            <input
                :id="inputId"
                class="p-field__control learn-number__input"
                type="text"
                inputmode="numeric"
                autocomplete="off"
                maxlength="6"
                :value="modelValue"
                :disabled="disabled"
                :aria-describedby="hintId"
                @input="onInput"
            />
            <span :id="hintId" class="p-field__hint">{{ t('learning.check.numberHint') }}</span>
        </div>
    </fieldset>
</template>
