<script setup lang="ts">
/**
 * One returning mistake of the class (§9.3, section 3): the staff title, its
 * concept, how many children it keeps coming back for (names in roll order
 * behind a disclosure), seen and fading counts, children who showed it in
 * this section's checks, the teacher tip, and the practice sheet when
 * practice material exists. Staff texts only; a child never sees this.
 */
import '@css/panel/insights.css';

import { computed, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import type { StudentRef } from '@/api/assessments';
import type { MisconceptionInsight } from '@/api/insights';
import { useDateFormat } from '@/composables/useDateFormat';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { localDateInstant } from '@/utils/learning';

const props = defineProps<{
    insight: MisconceptionInsight;
    students: ReadonlyMap<string, StudentRef>;
    instituteId: string;
    assignmentId: string;
}>();

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();
const { formatDate } = useDateFormat();
const open = ref(false);
const namesId = useId();
const titleId = useId();

/** Roster children in the order the server sent them (roll order); ids of children no longer listed are left out. */
function childrenOf(ids: string[]): StudentRef[] {
    return ids.map((id) => props.students.get(id)).filter((student): student is StudentRef => student !== undefined);
}

const recurring = computed(() => childrenOf(props.insight.recurring_ids));
const inTests = computed(() => childrenOf(props.insight.in_tests_ids));
const hasNames = computed(() => recurring.value.length > 0 || inTests.value.length > 0);
const misconception = computed(() => props.insight.misconception);
</script>

<template>
    <article class="panel-card insight-row" :aria-labelledby="titleId" data-testid="misconception-group">
        <h3 :id="titleId" class="insight-row__title" :lang="misconception.lang">{{ misconception.title }}</h3>
        <p class="insight-meta" :lang="insight.concept.lang">
            {{ t('insights.class.conceptOf', { concept: insight.concept.name }) }}
        </p>
        <ul class="insight-list" data-testid="misconception-counts">
            <li>{{ t('insights.class.recurringCount', { count: formatInteger(insight.recurring_ids.length) }) }}</li>
            <li v-if="insight.seen_count > 0">
                {{ t('insights.class.seenCount', { count: formatInteger(insight.seen_count) }) }}
            </li>
            <li v-if="insight.fading_count > 0">
                {{ t('insights.class.fadingCount', { count: formatInteger(insight.fading_count) }) }}
            </li>
            <li v-if="insight.last_seen_on" class="insight-meta">
                {{ t('insights.class.lastSeen', { date: formatDate(localDateInstant(insight.last_seen_on)) }) }}
            </li>
        </ul>
        <template v-if="hasNames">
            <button
                type="button"
                class="btn btn--ghost btn--sm insight-disclosure"
                :aria-expanded="open ? 'true' : 'false'"
                :aria-controls="namesId"
                data-testid="misconception-names-toggle"
                @click="open = !open"
            >
                {{ open ? t('insights.class.hideNames') : t('insights.class.showNames') }}
            </button>
            <div v-show="open" :id="namesId" class="insight-row" data-testid="misconception-names">
                <ul v-if="recurring.length > 0" class="insight-names" data-testid="recurring-names">
                    <li v-for="student in recurring" :key="student.enrollment_id">
                        <RouterLink
                            :to="{
                                name: 'instructor-student-insight',
                                params: { instituteId, assignmentId, enrollmentId: student.enrollment_id },
                            }"
                            >{{ student.display_name }}</RouterLink
                        >
                    </li>
                </ul>
                <p v-if="inTests.length > 0" data-testid="in-tests">
                    {{
                        t('insights.class.inTests', {
                            names: inTests.map((student) => student.display_name).join(', '),
                        })
                    }}
                </p>
            </div>
        </template>
        <div v-if="misconception.teacher_tip" class="insight-tip" data-testid="teacher-tip">
            <p class="insight-tip__title">{{ t('insights.class.teacherTip') }}</p>
            <p :lang="misconception.lang">{{ misconception.teacher_tip }}</p>
        </div>
        <div class="insight-practice">
            <span
                class="status-badge"
                :class="insight.practice_available ? 'status-badge--success' : 'status-badge--warning'"
                >{{
                    insight.practice_available
                        ? t('insights.class.practiceAvailable')
                        : t('insights.class.practiceMissing')
                }}</span
            >
            <RouterLink
                v-if="insight.practice_available"
                class="btn btn--ghost btn--sm"
                :to="{
                    name: 'instructor-practice-sheet',
                    params: { instituteId, assignmentId, misconceptionId: misconception.learning_misconception_id },
                }"
                data-testid="print-practice"
                >{{ t('insights.class.printPractice') }}</RouterLink
            >
        </div>
    </article>
</template>
