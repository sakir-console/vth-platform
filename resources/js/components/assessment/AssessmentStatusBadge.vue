<script setup lang="ts">
/** The phase of a class check as a badge; the words carry the meaning, the dot is decoration. */
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

import type { AssessmentPhase } from '@/api/assessments';

const props = defineProps<{ phase: AssessmentPhase }>();

const { t } = useI18n();

const TONES: Record<AssessmentPhase, string> = {
    draft: 'status-badge--info',
    upcoming: 'status-badge--info',
    open: 'status-badge--success',
    ended: 'status-badge--warning',
    closed: '',
    cancelled: 'status-badge--danger',
};

const tone = computed(() => TONES[props.phase]);
</script>

<template>
    <span class="status-badge" :class="tone" :data-phase="phase" data-testid="assessment-phase">{{
        t(`assessments.phase.${phase}`)
    }}</span>
</template>
