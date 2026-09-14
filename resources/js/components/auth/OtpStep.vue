<script setup lang="ts">
/**
 * Verification-code step (visual). Checks that all six digits are present and
 * emits the code; it never verifies anything itself. Real verification is
 * connected to the API in Phase 1C.
 */
import { ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

import AppIcon from '@/components/ui/AppIcon.vue';
import OtpCodeInput from '@/components/forms/OtpCodeInput.vue';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useStepFocus } from '@/composables/useStepFocus';

import ResendCountdown from './ResendCountdown.vue';

const props = withDefaults(
    defineProps<{
        phone: string;
        busy?: boolean;
        initialError?: boolean;
    }>(),
    { busy: false, initialError: false },
);

const emit = defineEmits<{
    verify: [code: string];
    changePhone: [];
    resend: [];
}>();

const CODE_LENGTH = 6;

const { t } = useI18n();
const { formatDigits } = useLocaleFormat();

const code = ref('');
const incomplete = ref(props.initialError);
const otp = ref<InstanceType<typeof OtpCodeInput> | null>(null);
const changeButton = ref<HTMLButtonElement | null>(null);

// The design focuses the step's first control: the "change number" button.
useStepFocus(() => {
    if (props.initialError) {
        otp.value?.focusFirstEmpty();

        return null;
    }

    return changeButton.value;
});

watch(code, () => {
    incomplete.value = false;
});

function verify(): void {
    if (code.value.length < CODE_LENGTH) {
        incomplete.value = true;
        otp.value?.focusFirstEmpty();

        return;
    }

    emit('verify', code.value);
}

function resend(): void {
    code.value = '';
    incomplete.value = false;
    otp.value?.focusBox(0);
    emit('resend');
}
</script>

<template>
    <form class="auth-step is-active" data-step="otp" novalidate @submit.prevent="verify">
        <h2 class="auth-step__title">{{ t('auth.otp.title') }}</h2>
        <p class="auth-step__sub">
            <i18n-t keypath="auth.otp.subtitle" scope="global">
                <template #phone>
                    <b>{{ t('auth.phone.prefix') }} {{ formatDigits(phone) }}</b>
                </template>
            </i18n-t>
            <!-- The approved markup separates the sentence and the button with a space. -->
            {{ ' '
            }}<button ref="changeButton" type="button" class="auth-step__edit" @click="emit('changePhone')">
                <AppIcon name="edit" /> {{ t('auth.otp.change') }}
            </button>
        </p>

        <OtpCodeInput
            ref="otp"
            v-model="code"
            :length="CODE_LENGTH"
            :invalid="incomplete"
            :group-label="t('auth.otp.groupLabel')"
            :digit-label="(position: number) => t(`auth.otp.digitLabels.${position}`)"
            @complete="verify"
        />
        <p class="field__err otp-err" role="alert">{{ incomplete ? t('auth.otp.incomplete') : '' }}</p>

        <button class="btn btn--brand btn--block btn--lg" :class="{ 'is-busy': busy }" type="submit">
            {{ t('auth.otp.submit') }} <AppIcon name="check" />
        </button>

        <ResendCountdown @resend="resend" />
    </form>
</template>
