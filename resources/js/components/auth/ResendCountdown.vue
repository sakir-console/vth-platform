<script setup lang="ts">
import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';

import { useLocaleFormat } from '@/composables/useLocaleFormat';

const props = withDefaults(defineProps<{ seconds?: number }>(), { seconds: 60 });

const emit = defineEmits<{ resend: [] }>();

const { t } = useI18n();
const { formatDigits } = useLocaleFormat();

const remaining = ref(props.seconds);
let timer: number | undefined;

const timerText = computed(() => {
    const pad = (value: number) => String(value).padStart(2, '0');

    return formatDigits(`${pad(Math.floor(remaining.value / 60))}:${pad(remaining.value % 60)}`);
});

function stop(): void {
    window.clearInterval(timer);
    timer = undefined;
}

function start(): void {
    stop();
    remaining.value = props.seconds;
    timer = window.setInterval(() => {
        remaining.value = Math.max(0, remaining.value - 1);

        if (remaining.value === 0) {
            stop();
        }
    }, 1000);
}

function resend(): void {
    emit('resend');
    start();
}

onMounted(start);
onBeforeUnmount(stop);

defineExpose({ start, stop, remaining });
</script>

<template>
    <p class="auth-step__note">
        {{ t('auth.otp.notReceived') }}
        <button type="button" class="link-btn" :disabled="remaining > 0" @click="resend">
            {{ t('auth.otp.resend') }}
        </button>
        <!-- The approved markup separates the button and timer with a space. -->
        {{ ' ' }}<span v-if="remaining > 0" class="auth-step__timer">{{ timerText }}</span>
    </p>
</template>
