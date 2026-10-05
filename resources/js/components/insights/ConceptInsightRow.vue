<script setup lang="ts">
/**
 * One concept of the class insights (§9.3, section 2): its topic, the state
 * counts, the foundation hint and a disclosure with the struggling children in
 * roll order (the order of `struggling_ids`, never re-sorted).
 */
import '@css/panel/insights.css';

import { computed, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import type { StudentRef } from '@/api/assessments';
import type { ConceptInsight } from '@/api/insights';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

import StateCounts from './StateCounts.vue';

const props = defineProps<{
    insight: ConceptInsight;
    students: ReadonlyMap<string, StudentRef>;
    instituteId: string;
    assignmentId: string;
}>();

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();
const open = ref(false);
const namesId = useId();
const titleId = useId();

const struggling = computed(() =>
    props.insight.struggling_ids
        .map((id) => props.students.get(id))
        .filter((student): student is StudentRef => student !== undefined),
);
</script>

<template>
    <article class="panel-card insight-row" :aria-labelledby="titleId" data-testid="concept-insight">
        <p v-if="insight.topic" class="insight-meta" :lang="insight.topic.lang">{{ insight.topic.title }}</p>
        <h3 :id="titleId" class="insight-row__title" :lang="insight.concept.lang">{{ insight.concept.name }}</h3>
        <StateCounts :counts="insight.counts" :label="insight.concept.name" />
        <p v-if="insight.foundation_hint" class="insight-hint" data-testid="foundation-hint">
            {{
                t('insights.class.foundationHint', {
                    concept: insight.foundation_hint.concept.name,
                    count: formatInteger(insight.foundation_hint.students),
                })
            }}
        </p>
        <template v-if="struggling.length > 0">
            <button
                type="button"
                class="btn btn--ghost btn--sm insight-disclosure"
                :aria-expanded="open ? 'true' : 'false'"
                :aria-controls="namesId"
                data-testid="struggling-toggle"
                @click="open = !open"
            >
                {{ t('insights.class.strugglingNames', { count: formatInteger(struggling.length) }) }}
            </button>
            <ul v-show="open" :id="namesId" class="insight-names" data-testid="struggling-names">
                <li v-for="student in struggling" :key="student.enrollment_id">
                    <RouterLink
                        :to="{
                            name: 'instructor-student-insight',
                            params: { instituteId, assignmentId, enrollmentId: student.enrollment_id },
                        }"
                        >{{ student.display_name }}</RouterLink
                    >
                </li>
            </ul>
        </template>
    </article>
</template>
