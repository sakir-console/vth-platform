<script setup lang="ts">
/**
 * One child of the teacher's own section (T2, §9.3): concept states, the
 * child's mistakes with their state and dates, mistakes shown in this
 * section's checks, 14 study days, lessons and practice done in this subject,
 * and this section's checks as "N of M". Never stars, badges, streaks,
 * answers, taps or a free-text field (D-215). The view is recorded by the
 * server; nothing is kept outside this page (§9.7).
 */
import '@css/panel/insights.css';

import { computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';

import type { MasteryState } from '@/api/learning';
import AssessmentStatusBadge from '@/components/assessment/AssessmentStatusBadge.vue';
import InsightsNotice from '@/components/insights/InsightsNotice.vue';
import StudyDays from '@/components/insights/StudyDays.vue';
import LoadState from '@/components/panel/LoadState.vue';
import { useDateFormat } from '@/composables/useDateFormat';
import { useInsightsApi } from '@/composables/useInsightsApi';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useRouteScope } from '@/composables/useRouteScope';
import { vScrollRegion } from '@/directives/scrollRegion';
import { useInstructorNav } from '@/composables/usePanelNav';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { localDateInstant } from '@/utils/learning';

const { t } = useI18n();
const { formatDate } = useDateFormat();
const { formatInteger } = useLocaleFormat();
const route = useRoute();
const api = useInsightsApi();

const instituteId = computed(() => String(route.params.instituteId));
const nav = useInstructorNav(instituteId);
const assignmentId = computed(() => String(route.params.assignmentId));
const enrollmentId = computed(() => String(route.params.enrollmentId));

const { data, loading, error, run } = useLoader(
    (signal) => api.studentInsight(instituteId.value, assignmentId.value, enrollmentId.value, signal),
    { scope: useRouteScope('instituteId', 'assignmentId', 'enrollmentId') },
);

const title = computed(() =>
    data.value ? t('insights.student.title', { name: data.value.student.display_name }) : t('insights.class.title'),
);

/** Concepts of this class first, then the foundation concepts from earlier classes (both in version order). */
const conceptGroups = computed(() => {
    const concepts = data.value?.concepts ?? [];

    return [
        {
            key: 'taught',
            title: t('insights.student.taughtConcepts'),
            rows: concepts.filter((row) => row.concept.role === 'taught'),
        },
        {
            key: 'foundation',
            title: t('insights.student.foundationConcepts'),
            rows: concepts.filter((row) => row.concept.role === 'foundation'),
        },
    ].filter((group) => group.rows.length > 0);
});

const TONES: Record<MasteryState, string> = {
    struggling: 'status-badge--warning',
    learning: 'status-badge--info',
    provisional: 'status-badge--info',
    mastered: 'status-badge--success',
    not_started: '',
};

const day = (date: string | null) => (date ? formatDate(localDateInstant(date)) : t('insights.student.none'));

onMounted(run);
</script>

<template>
    <PanelLayout :nav="nav" :title="title">
        <template #back>
            <RouterLink
                class="panel-back"
                :to="{ name: 'instructor-class-insights', params: { instituteId, assignmentId } }"
                >{{ t('insights.student.back') }}</RouterLink
            >
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <div v-if="data" class="insight-page">
                <p class="insight-others" data-testid="student-roll">
                    {{
                        data.student.roll_number
                            ? t('insights.student.roll', { roll: data.student.roll_number })
                            : t('insights.student.noRoll')
                    }}
                </p>
                <InsightsNotice :data-since="data.data_since" />

                <section class="insight-section" aria-labelledby="student-concepts">
                    <h2 id="student-concepts" class="insight-section__title">{{ t('insights.student.concepts') }}</h2>
                    <p v-if="conceptGroups.length === 0" class="p-empty">{{ t('insights.student.conceptsEmpty') }}</p>
                    <div
                        v-for="group in conceptGroups"
                        :key="group.key"
                        v-scroll-region
                        class="data-table-wrap"
                        data-testid="student-concepts"
                    >
                        <table class="data-table">
                            <caption>
                                {{
                                    group.title
                                }}
                            </caption>
                            <thead>
                                <tr>
                                    <th scope="col">{{ t('insights.student.conceptColumns.concept') }}</th>
                                    <th scope="col">{{ t('insights.student.conceptColumns.state') }}</th>
                                    <th scope="col">{{ t('insights.student.conceptColumns.lastEvidence') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="row in group.rows" :key="row.concept.learning_concept_id">
                                    <th scope="row" :lang="row.concept.lang">{{ row.concept.name }}</th>
                                    <td>
                                        <span class="status-badge" :class="TONES[row.state]" :data-state="row.state">{{
                                            t(`insights.states.${row.state}`)
                                        }}</span>
                                    </td>
                                    <td class="data-table__nowrap">{{ day(row.last_evidence_on) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="insight-section" aria-labelledby="student-mistakes">
                    <h2 id="student-mistakes" class="insight-section__title">{{ t('insights.student.mistakes') }}</h2>
                    <p v-if="data.misconceptions.length === 0" class="p-empty">
                        {{ t('insights.student.mistakesEmpty') }}
                    </p>
                    <ul v-else class="insight-list">
                        <li
                            v-for="row in data.misconceptions"
                            :key="row.misconception.learning_misconception_id"
                            class="panel-card insight-row"
                            data-testid="student-mistake"
                        >
                            <h3 class="insight-row__title" :lang="row.misconception.lang">
                                {{ row.misconception.title }}
                            </h3>
                            <p>
                                <span
                                    class="status-badge"
                                    :class="{ 'status-badge--warning': row.state === 'recurring' }"
                                    >{{ t(`insights.misconceptionStates.${row.state}`) }}</span
                                >
                            </p>
                            <p class="insight-meta">
                                {{ t('insights.student.lastSeen', { date: day(row.last_seen_on) }) }} ·
                                {{ t('insights.student.hitDates', { count: formatInteger(row.hit_dates) }) }}
                            </p>
                            <p class="insight-meta">
                                {{
                                    row.practice_available
                                        ? t('insights.class.practiceAvailable')
                                        : t('insights.class.practiceMissing')
                                }}
                            </p>
                        </li>
                    </ul>
                    <template v-if="data.in_tests.length > 0">
                        <h3 class="insight-row__title">{{ t('insights.student.inTests') }}</h3>
                        <ul class="insight-list" data-testid="student-in-tests">
                            <li v-for="row in data.in_tests" :key="row.misconception.learning_misconception_id">
                                <span :lang="row.misconception.lang">{{
                                    t('insights.student.inTestsLine', {
                                        title: row.misconception.title,
                                        count: formatInteger(row.assessments),
                                    })
                                }}</span>
                            </li>
                        </ul>
                    </template>
                </section>

                <section class="insight-section" aria-labelledby="student-activity">
                    <h2 id="student-activity" class="insight-section__title">{{ t('insights.student.activity') }}</h2>
                    <p class="insight-meta">
                        {{ t('insights.student.activityLede', { days: formatInteger(data.activity.days.length) }) }}
                    </p>
                    <StudyDays :days="data.activity.days" />
                    <ul class="insight-list">
                        <li>
                            {{
                                t('insights.student.lessonsFinished', {
                                    count: formatInteger(data.activity.lessons_finished),
                                })
                            }}
                        </li>
                        <li>
                            {{
                                t('insights.student.practiceDone', {
                                    count: formatInteger(data.activity.practice_done),
                                })
                            }}
                        </li>
                    </ul>
                </section>

                <section class="insight-section" aria-labelledby="student-assessments">
                    <h2 id="student-assessments" class="insight-section__title">
                        {{ t('insights.student.assessments') }}
                    </h2>
                    <p v-if="data.assessments.length === 0" class="p-empty">
                        {{ t('insights.student.assessmentsEmpty') }}
                    </p>
                    <div v-else v-scroll-region class="data-table-wrap">
                        <table class="data-table">
                            <caption class="sr-only">
                                {{
                                    t('insights.student.assessments')
                                }}
                            </caption>
                            <thead>
                                <tr>
                                    <th scope="col">{{ t('insights.student.assessmentColumns.title') }}</th>
                                    <th scope="col">{{ t('insights.student.assessmentColumns.delivery') }}</th>
                                    <th scope="col">{{ t('insights.student.assessmentColumns.phase') }}</th>
                                    <th scope="col">{{ t('insights.student.assessmentColumns.status') }}</th>
                                    <th scope="col">{{ t('insights.student.assessmentColumns.result') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="row in data.assessments" :key="row.id" data-testid="student-assessment-row">
                                    <th scope="row">{{ row.title }}</th>
                                    <td>{{ t(`assessments.delivery.${row.delivery}`) }}</td>
                                    <td><AssessmentStatusBadge :phase="row.phase" /></td>
                                    <td>{{ t(`assessments.childStatus.${row.status}`) }}</td>
                                    <td class="data-table__nowrap">
                                        {{
                                            row.result
                                                ? t('insights.student.result', {
                                                      total: formatInteger(row.result.total),
                                                      correct: formatInteger(row.result.correct),
                                                  })
                                                : t('insights.student.none')
                                        }}
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </div>
        </LoadState>
    </PanelLayout>
</template>
