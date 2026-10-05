<script setup lang="ts">
/** What stops a draft check from being published (§5.6 problems), each in words; nothing when there is none. */
import '@css/panel/assessments.css';

import { useI18n } from 'vue-i18n';

import type { AssessmentProblem } from '@/api/assessments';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

defineProps<{ problems: AssessmentProblem[] }>();

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();
</script>

<template>
    <div
        v-if="problems.length > 0"
        class="panel-alert panel-alert--warning check-problems"
        role="status"
        data-testid="assessment-problems"
    >
        <p class="panel-alert__title">{{ t('assessments.problems.title') }}</p>
        <ul>
            <li v-for="(problem, index) in problems" :key="`${problem.code}-${problem.position ?? index}`">
                {{ t(`assessments.problems.${problem.code}`, { position: formatInteger(problem.position ?? 0) }) }}
            </li>
        </ul>
    </div>
</template>
