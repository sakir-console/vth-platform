<script setup lang="ts">
/**
 * The results of one class check (T12, §9.3): participation, each question's
 * letter distribution or wrong numbers with the mistake beside them, the
 * mistakes seen in this check with the children's names, and the children in
 * roll order with their "N of M". Not sortable, no average, no ranking
 * (D-213). The view is recorded by the server; nothing is kept outside this
 * page (§9.7).
 */
import '@css/panel/assessments.css';

import { computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';

import type { StudentRef } from '@/api/assessments';
import AssessmentStatusBadge from '@/components/assessment/AssessmentStatusBadge.vue';
import LetterDistribution from '@/components/assessment/LetterDistribution.vue';
import LoadState from '@/components/panel/LoadState.vue';
import { useAssessmentsApi } from '@/composables/useAssessmentsApi';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useRouteScope } from '@/composables/useRouteScope';
import { vScrollRegion } from '@/directives/scrollRegion';
import { useInstructorNav } from '@/composables/usePanelNav';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { participationOf } from '@/utils/assessments';

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();
const route = useRoute();
const api = useAssessmentsApi();

const instituteId = computed(() => String(route.params.instituteId));
const nav = useInstructorNav(instituteId);
const assignmentId = computed(() => String(route.params.assignmentId));
const assessmentId = computed(() => String(route.params.assessmentId));

const { data, loading, error, run } = useLoader(
    (signal) => api.results(instituteId.value, assignmentId.value, assessmentId.value, signal),
    { scope: useRouteScope('instituteId', 'assignmentId', 'assessmentId') },
);

const title = computed(() =>
    data.value ? t('assessments.results.title', { title: data.value.assessment.title }) : t('assessments.list.title'),
);

const students = computed<ReadonlyMap<string, StudentRef>>(
    () => new Map((data.value?.children ?? []).map((row) => [row.student.enrollment_id, row.student])),
);

const participation = computed(() =>
    data.value ? participationOf(data.value.assessment.delivery, data.value.participation, true) : [],
);

/** The children a mistake was seen for, in the server's roll order. */
function namesOf(ids: string[]): string {
    return ids
        .map((id) => students.value.get(id)?.display_name)
        .filter((name): name is string => typeof name === 'string')
        .join(', ');
}

onMounted(run);
</script>

<template>
    <PanelLayout :nav="nav" :title="title">
        <template #back>
            <RouterLink
                class="panel-back"
                :to="{ name: 'instructor-assessment', params: { instituteId, assignmentId, assessmentId } }"
                >{{ t('assessments.results.back') }}</RouterLink
            >
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <div v-if="data" class="check-page">
                <section class="panel-card check-section" aria-labelledby="results-participation">
                    <h2 id="results-participation" class="check-section__title">
                        {{ t('assessments.results.participation') }}
                    </h2>
                    <p>
                        <AssessmentStatusBadge :phase="data.assessment.phase" />
                        {{ t(`assessments.delivery.${data.assessment.delivery}`) }} ·
                        {{ t('assessments.results.participationTotal', { count: formatInteger(data.roster_count) }) }}
                    </p>
                    <ul class="participation-list" data-testid="results-participation">
                        <li v-for="entry in participation" :key="entry.status">
                            {{
                                t('assessments.results.participationLine', {
                                    status: t(`assessments.childStatus.${entry.status}`),
                                    count: formatInteger(entry.count),
                                })
                            }}
                        </li>
                    </ul>
                </section>

                <section class="check-section" aria-labelledby="results-items">
                    <h2 id="results-items" class="check-section__title">{{ t('assessments.results.items') }}</h2>
                    <ol class="result-items">
                        <li v-for="item in data.items" :key="item.item_id" class="panel-card">
                            <LetterDistribution :item="item" />
                        </li>
                    </ol>
                </section>

                <section class="check-section" aria-labelledby="results-mistakes">
                    <h2 id="results-mistakes" class="check-section__title">
                        {{ t('assessments.results.misconceptions') }}
                    </h2>
                    <p v-if="data.misconceptions.length === 0" class="p-empty">
                        {{ t('assessments.results.misconceptionsEmpty') }}
                    </p>
                    <ul v-else class="result-items" data-testid="results-misconceptions">
                        <li
                            v-for="entry in data.misconceptions"
                            :key="entry.misconception.learning_misconception_id"
                            class="panel-card result-item"
                        >
                            <h3 class="check-section__title" :lang="entry.misconception.lang">
                                {{ entry.misconception.title }}
                            </h3>
                            <p>
                                {{
                                    t('assessments.results.misconceptionLine', {
                                        count: formatInteger(entry.enrollment_ids.length),
                                        names: namesOf(entry.enrollment_ids),
                                    })
                                }}
                            </p>
                        </li>
                    </ul>
                </section>

                <section class="check-section" aria-labelledby="results-children">
                    <h2 id="results-children" class="check-section__title">{{ t('assessments.results.children') }}</h2>
                    <p v-if="data.children.length === 0" class="p-empty">
                        {{ t('assessments.results.childrenEmpty') }}
                    </p>
                    <div v-else v-scroll-region class="data-table-wrap">
                        <table class="data-table">
                            <caption class="sr-only">
                                {{
                                    t('assessments.results.children')
                                }}
                            </caption>
                            <thead>
                                <tr>
                                    <th scope="col">{{ t('assessments.results.columns.roll') }}</th>
                                    <th scope="col">{{ t('assessments.results.columns.name') }}</th>
                                    <th scope="col">{{ t('assessments.results.columns.status') }}</th>
                                    <th scope="col">{{ t('assessments.results.columns.result') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="row in data.children"
                                    :key="row.student.enrollment_id"
                                    data-testid="result-child"
                                >
                                    <td class="data-table__nowrap" dir="ltr">
                                        {{ row.student.roll_number ?? t('assessments.results.none') }}
                                    </td>
                                    <th scope="row">{{ row.student.display_name }}</th>
                                    <td>{{ t(`assessments.childStatus.${row.status}`) }}</td>
                                    <td class="data-table__nowrap">
                                        {{
                                            row.result
                                                ? t('assessments.results.result', {
                                                      total: formatInteger(row.result.total),
                                                      correct: formatInteger(row.result.correct),
                                                  })
                                                : t('assessments.results.none')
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
