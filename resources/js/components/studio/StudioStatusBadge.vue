<script setup lang="ts">
/** A curriculum or lesson version status, always with its text label. */
import '@css/panel/studio.css';

import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{ status: string }>();

const TONES: Record<string, string> = {
    draft: 'status-badge--info',
    in_review: 'status-badge--warning',
    published: 'status-badge--success',
    withdrawn: 'status-badge--danger',
};
const KNOWN = ['draft', 'in_review', 'published', 'superseded', 'withdrawn', 'discarded'];

const { t } = useI18n();
const label = computed(() =>
    KNOWN.includes(props.status) ? t(`studio.statuses.${props.status}`) : t('studio.statuses.unknown'),
);
</script>

<template>
    <span class="status-badge studio-status" :class="TONES[status]">{{ label }}</span>
</template>
