<script setup lang="ts">
/**
 * Phone number step. Accepts Bengali or Latin digits, strips a pasted +880 or
 * leading 0, shows digits in the interface language, and validates on submit.
 * It never sends anything itself: a valid number is emitted to the page.
 */
import { computed, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';

import AppIcon from '@/components/ui/AppIcon.vue';
import ComingSoonLink from '@/components/ui/ComingSoonLink.vue';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useStepFocus } from '@/composables/useStepFocus';
import { BD_NATIONAL_LENGTH, type BdMobileError, normaliseBdMobile, validateBdMobile } from '@/utils/phone';

const props = withDefaults(
    defineProps<{
        busy?: boolean;
        initialValue?: string;
        initialError?: BdMobileError | null;
        notice?: string;
        autofocus?: boolean;
    }>(),
    { busy: false, initialValue: '', initialError: null, notice: '', autofocus: true },
);

const emit = defineEmits<{
    submit: [national: string];
    edit: [];
}>();

const { t } = useI18n();
const { formatDigits } = useLocaleFormat();

const inputId = useId();
const errorId = useId();
const input = ref<HTMLInputElement | null>(null);
const national = ref(normaliseBdMobile(props.initialValue).slice(0, BD_NATIONAL_LENGTH));
const error = ref<BdMobileError | null>(props.initialError);

const display = computed(() => formatDigits(national.value));

useStepFocus(() => input.value, props.autofocus);

function onInput(event: Event): void {
    const element = event.target as HTMLInputElement;

    national.value = normaliseBdMobile(element.value).slice(0, BD_NATIONAL_LENGTH);
    element.value = display.value;
    error.value = null;
    emit('edit');
}

function submit(): void {
    const problem = validateBdMobile(national.value);

    if (problem !== null) {
        error.value = problem;
        input.value?.focus();

        return;
    }

    emit('submit', national.value);
}
</script>

<template>
    <form class="auth-step is-active" data-step="phone" novalidate @submit.prevent="submit">
        <h2 class="auth-step__title">{{ t('auth.phone.title') }}</h2>
        <p class="auth-step__sub">{{ t('auth.phone.subtitle') }}</p>

        <label class="field" :class="{ 'is-invalid': error }" :for="inputId">
            <span class="field__label">{{ t('auth.phone.label') }}</span>
            <span class="field__box">
                <span class="field__prefix">{{ t('auth.phone.prefix') }}</span>
                <input
                    :id="inputId"
                    ref="input"
                    :value="display"
                    name="phone"
                    type="tel"
                    inputmode="numeric"
                    autocomplete="tel-national"
                    :placeholder="t('auth.phone.placeholder')"
                    :aria-describedby="errorId"
                    :aria-invalid="error ? 'true' : undefined"
                    maxlength="13"
                    required
                    @input="onInput"
                />
            </span>
            <span :id="errorId" class="field__err" role="alert">{{
                error ? t(`auth.phone.errors.${error}`) : ''
            }}</span>
        </label>

        <button
            class="btn btn--brand btn--block btn--lg"
            :class="{ 'is-busy': busy }"
            type="submit"
            :aria-busy="busy ? 'true' : undefined"
        >
            {{ t('auth.phone.submit') }} <AppIcon name="arrow-right" />
        </button>

        <p v-if="notice" class="auth-step__note auth-notice" role="status">{{ notice }}</p>

        <i18n-t keypath="auth.phone.consent" tag="p" class="auth-step__note" scope="global">
            <template #terms>
                <ComingSoonLink>{{ t('auth.phone.terms') }}</ComingSoonLink>
            </template>
            <template #privacy>
                <ComingSoonLink>{{ t('auth.phone.privacy') }}</ComingSoonLink>
            </template>
        </i18n-t>
    </form>
</template>
