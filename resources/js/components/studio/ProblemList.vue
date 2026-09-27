<script setup lang="ts">
/**
 * What must be fixed before a version can be submitted or published. Codes
 * are worded through the studio allow-list; the page may add where each
 * problem is (a chapter, topic, concept or block).
 */
import '@css/panel/studio.css';

import { computed, useId } from 'vue';
import { useI18n } from 'vue-i18n';

import type { Problem } from '@/api/contentTypes';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { studioProblemKey } from '@/utils/studio';

const props = withDefaults(
    defineProps<{ problems: Problem[]; problemCount: number; describe?: (problem: Problem) => string }>(),
    { describe: () => '' },
);

const { t } = useI18n();
const { formatNumber } = useLocaleFormat();
const titleId = useId();

const more = computed(() => Math.max(0, props.problemCount - props.problems.length));
</script>

<template>
    <section
        v-if="problems.length"
        class="panel-card studio-problems"
        :aria-labelledby="titleId"
        data-testid="problem-list"
    >
        <h2 :id="titleId" class="panel-card__title">
            {{ t('studio.problemsTitle', { count: formatNumber(problemCount) }) }}
        </h2>
        <ul class="studio-problems__list">
            <li v-for="(problem, index) in problems" :key="index">
                {{ t(studioProblemKey(problem.code)) }}
                <span v-if="describe(problem)" class="studio-problems__where">{{ describe(problem) }}</span>
            </li>
        </ul>
        <p v-if="more > 0" class="p-note">{{ t('studio.problemsMore', { count: formatNumber(more) }) }}</p>
    </section>
</template>
