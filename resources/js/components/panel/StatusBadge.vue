<script setup lang="ts">
/** A status with its text label; colour is never the only signal. */
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{
    kind:
        | 'application'
        | 'instructorApplication'
        | 'studentApplication'
        | 'guardianLink'
        | 'institute'
        | 'membership'
        | 'account';
    status: string;
}>();

const TONES: Record<string, 'success' | 'danger' | 'warning' | 'info' | 'neutral'> = {
    approved: 'success',
    active: 'success',
    verified: 'success',
    pending_verification: 'info',
    pending_guardian_acceptance: 'info',
    rejected: 'danger',
    suspended: 'danger',
    revoked: 'danger',
    more_information_required: 'warning',
    pending_global_approval: 'info',
    pending_institute_approval: 'info',
    pending: 'info',
};

const { t } = useI18n();
const tone = computed(() => TONES[props.status] ?? 'neutral');
</script>

<template>
    <span class="status-badge" :class="`status-badge--${tone}`">{{ t(`panel.status.${kind}.${status}`) }}</span>
</template>
