<script setup lang="ts">
/**
 * The Institute Admin's class-check oversight (O2, §9.3): the session's
 * published, closed and cancelled checks with how many children took part, as
 * a small-count band (a section of fewer than `min_group_size` children is
 * always hidden, D-214). No results and no child's name or id.
 */
import '@css/panel/insights.css';

import { computed, onMounted, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';

import type { AssessmentOversightRow } from '@/api/insights';
import AssessmentStatusBadge from '@/components/assessment/AssessmentStatusBadge.vue';
import CountBand from '@/components/insights/CountBand.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PaginationNav from '@/components/panel/PaginationNav.vue';
import { useDateFormat } from '@/composables/useDateFormat';
import { useInsightsApi } from '@/composables/useInsightsApi';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useInstituteNav } from '@/composables/usePanelNav';
import { useRouteScope } from '@/composables/useRouteScope';
import { vScrollRegion } from '@/directives/scrollRegion';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { localizedName } from '@/utils/institutes';
import { localDateInstant } from '@/utils/learning';

const { t, locale } = useI18n();
const { formatDate } = useDateFormat();
const { formatInteger } = useLocaleFormat();
const route = useRoute();
const router = useRouter();
const api = useInsightsApi();

const instituteId = computed(() => String(route.params.instituteId));
const nav = useInstituteNav(instituteId);
const page = computed(() => {
    const value = Number(route.query.page ?? 1);

    return Number.isInteger(value) && value > 0 ? value : 1;
});

const { data, loading, error, run } = useLoader(
    (signal) => api.assessmentOversight(instituteId.value, { page: page.value }, signal),
    { scope: useRouteScope('instituteId') },
);

function dates(row: AssessmentOversightRow): string {
    return row.opens_on && row.closes_on
        ? t('assessments.list.dates', {
              start: formatDate(localDateInstant(row.opens_on)),
              end: formatDate(localDateInstant(row.closes_on)),
          })
        : t('assessments.list.noDates');
}

function go(next: number): void {
    void router.replace({ query: { ...route.query, page: String(next) } });
}

watch(page, run);
onMounted(run);
</script>

<template>
    <PanelLayout
        :title="t('insights.oversight.title')"
        :lede="t('insights.oversight.lede')"
        :nav="nav"
        :nav-label="t('institute.navLabel')"
    >
        <LoadState :loading="loading" :error="error" @retry="run">
            <div v-if="data" class="insight-page">
                <div class="insight-notice" role="note">
                    <p>{{ t('insights.oversight.noResults') }}</p>
                    <p data-testid="oversight-legend">
                        {{ t('insights.oversight.legend', { min: formatInteger(data.min_group_size) }) }}
                    </p>
                </div>
                <p v-if="data.data.length === 0" class="p-empty">{{ t('insights.oversight.empty') }}</p>
                <template v-else>
                    <div v-scroll-region class="data-table-wrap">
                        <table class="data-table data-table--cards">
                            <caption class="sr-only">
                                {{
                                    t('insights.oversight.title')
                                }}
                            </caption>
                            <thead>
                                <tr>
                                    <th scope="col">{{ t('insights.oversight.columns.title') }}</th>
                                    <th scope="col">{{ t('insights.oversight.columns.class') }}</th>
                                    <th scope="col">{{ t('insights.oversight.columns.subject') }}</th>
                                    <th scope="col">{{ t('insights.oversight.columns.delivery') }}</th>
                                    <th scope="col">{{ t('insights.oversight.columns.phase') }}</th>
                                    <th scope="col">{{ t('insights.oversight.columns.dates') }}</th>
                                    <th scope="col">{{ t('insights.oversight.columns.participation') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="row in data.data" :key="row.id" data-testid="oversight-row">
                                    <th scope="row">
                                        {{ row.title }}
                                        <span class="data-table__meta">{{
                                            t('assessments.list.items', { count: formatInteger(row.item_count) })
                                        }}</span>
                                        <span v-if="row.created_by.display_name" class="data-table__meta">{{
                                            t('assessments.list.createdBy', { name: row.created_by.display_name })
                                        }}</span>
                                    </th>
                                    <td :data-label="t('insights.oversight.columns.class')">
                                        {{
                                            t('insights.oversight.classLine', {
                                                class: localizedName(locale, row.level.name, row.level.name_en),
                                                section: row.section.name,
                                            })
                                        }}
                                    </td>
                                    <td :data-label="t('insights.oversight.columns.subject')">
                                        {{ localizedName(locale, row.subject.name, row.subject.name_en) }}
                                    </td>
                                    <td :data-label="t('insights.oversight.columns.delivery')">
                                        {{ t(`assessments.delivery.${row.delivery}`) }}
                                    </td>
                                    <td :data-label="t('insights.oversight.columns.phase')">
                                        <AssessmentStatusBadge :phase="row.phase" />
                                    </td>
                                    <td :data-label="t('insights.oversight.columns.dates')">{{ dates(row) }}</td>
                                    <td :data-label="t('insights.oversight.columns.participation')">
                                        <CountBand :band="row.participation" />
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <PaginationNav v-if="data.meta.last_page > 1" :meta="data.meta" @page="go" />
                </template>
            </div>
        </LoadState>
    </PanelLayout>
</template>
