<script setup lang="ts">
/**
 * Six one-digit boxes for a verification code. Reusable and independent of
 * any SMS provider: it only collects digits.
 *
 * - Bengali or Latin digits; each box shows the interface language's digits
 * - typing moves forward; Backspace in an empty box moves back and clears it
 * - Left/Right arrows move between boxes
 * - a pasted or autofilled code is spread across the boxes
 * - `complete` fires once every box is filled
 */
import { onBeforeUnmount, ref, watch } from 'vue';

import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { digitsOnly } from '@/utils/digits';

const props = withDefaults(
    defineProps<{
        groupLabel: string;
        digitLabel: (position: number) => string;
        length?: number;
        invalid?: boolean;
    }>(),
    { length: 6, invalid: false },
);

const model = defineModel<string>({ default: '' });

const emit = defineEmits<{ complete: [code: string] }>();

const { formatDigits } = useLocaleFormat();

const values = ref<string[]>(Array.from({ length: props.length }, (_, index) => model.value[index] ?? ''));
const inputs: HTMLInputElement[] = [];

let completeTimer: number | undefined;

watch(model, (value) => {
    if (value !== values.value.join('')) {
        values.value = Array.from({ length: props.length }, (_, index) => value[index] ?? '');
    }
});

function commit(): void {
    model.value = values.value.join('');
}

function isComplete(): boolean {
    return values.value.every((value) => value !== '');
}

function focusBox(index: number): void {
    inputs[index]?.focus();
}

function onInput(index: number, event: Event): void {
    const element = event.target as HTMLInputElement;
    const digit = digitsOnly(element.value).slice(-1);

    values.value[index] = digit;
    element.value = digit ? formatDigits(digit) : '';
    commit();

    if (digit && index < props.length - 1) {
        focusBox(index + 1);
    }

    if (isComplete()) {
        // A short pause after the last digit, as in the approved design.
        window.clearTimeout(completeTimer);
        completeTimer = window.setTimeout(() => emit('complete', values.value.join('')), 120);
    }
}

function onKeydown(index: number, event: KeyboardEvent): void {
    if (event.key === 'Backspace' && values.value[index] === '' && index > 0) {
        event.preventDefault();
        values.value[index - 1] = '';
        commit();
        focusBox(index - 1);
    } else if (event.key === 'ArrowLeft' && index > 0) {
        event.preventDefault();
        focusBox(index - 1);
    } else if (event.key === 'ArrowRight' && index < props.length - 1) {
        event.preventDefault();
        focusBox(index + 1);
    }
}

function onPaste(event: ClipboardEvent): void {
    const digits = digitsOnly(event.clipboardData?.getData('text') ?? '');

    if (digits === '') {
        return;
    }

    event.preventDefault();

    digits
        .slice(0, props.length)
        .split('')
        .forEach((digit, index) => {
            values.value[index] = digit;
        });

    commit();
    focusBox(Math.min(digits.length, props.length - 1));

    if (isComplete()) {
        emit('complete', values.value.join(''));
    }
}

function focusFirstEmpty(): void {
    const index = values.value.findIndex((value) => value === '');

    focusBox(index === -1 ? 0 : index);
}

onBeforeUnmount(() => {
    window.clearTimeout(completeTimer);
});

defineExpose({ focusFirstEmpty, focusBox });
</script>

<template>
    <div class="otp" :class="{ 'is-invalid': invalid }" role="group" :aria-label="groupLabel">
        <input
            v-for="(value, index) in values"
            :key="index"
            :ref="(element) => (inputs[index] = element as HTMLInputElement)"
            type="text"
            inputmode="numeric"
            maxlength="1"
            :value="value ? formatDigits(value) : ''"
            :class="{ 'is-filled': value !== '' }"
            :aria-label="digitLabel(index + 1)"
            :autocomplete="index === 0 ? 'one-time-code' : undefined"
            :aria-invalid="invalid ? 'true' : undefined"
            @input="onInput(index, $event)"
            @keydown="onKeydown(index, $event)"
            @paste="onPaste"
        />
    </div>
</template>
