<script setup lang="ts">
/**
 * The Institute Admin's learning summary (O1, §9.3): per class of the active
 * session, per subject, how many children were active this week and finished
 * a lesson, the concepts and mistakes that affect enough children, and the
 * class checks — as numbers in text with CSS bars and a table alternative.
 * A count that could single out fewer than `min_group_size` children arrives
 * suppressed and reads "দেখানো হয় না"; a small class shows its enrolment
 * only (D-214). Never a child's name or id.
 */
import '@css/panel/insights.css';

import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute } from 'vue-router';

import CountBand from '@/components/insights/CountBand.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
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
const api = useInsightsApi();

const instituteId = computed(() => String(route.params.instituteId));
const nav = useInstituteNav(instituteId);
/** Class rows whose table alternative is open. */
const tables = ref<Set<string>>(new Set());

const { data, loading, error, run } = useLoader((signal) => api.learningOverview(instituteId.value, signal), {
    scope: useRouteScope('instituteId'),
    reset: () => {
        tables.value = new Set();
    },
});

function toggle(id: string): void {
    const next = new Set(tables.value);

    if (next.has(id)) {
        next.delete(id);
    } else {
        next.add(id);
    }

    tables.value = next;
}

function width(count: number, of: number): string {
    return of > 0 ? `${Math.min(100, Math.round((count / of) * 100))}%` : '0%';
}

const level = (value: { name: string; name_en: string }) => localizedName(locale.value, value.name, value.name_en);

onMounted(run);
</script>

<template>
    <PanelLayout
        :title="t('insights.overview.title')"
        :lede="t('insights.overview.lede')"
        :nav="nav"
        :nav-label="t('institute.navLabel')"
    >
        <LoadState :loading="loading" :error="error" @retry="run">
            <div v-if="data" class="insight-page">
                <div class="insight-notice" role="note">
                    <p class="insight-notice__title">{{ t('insights.overview.legendTitle') }}</p>
                    <p>{{ t('insights.overview.noNames') }}</p>
                    <p data-testid="overview-legend">
                        {{ t('insights.overview.legend', { min: formatInteger(data.min_group_size) }) }}
                    </p>
                    <p class="insight-notice__since" data-testid="data-since">
                        {{ t('insights.dataSince', { date: formatDate(localDateInstant(data.data_since)) }) }}
                    </p>
                </div>
                <PanelAlert
                    v-if="data.learning_paused"
                    tone="warning"
                    :message="t('insights.overview.learningPaused')"
                />

                <p v-if="data.session === null" class="p-empty">{{ t('insights.overview.noSession') }}</p>
                <template v-else>
                    <p class="insight-others">{{ t('insights.overview.session', { name: data.session.name }) }}</p>
                    <p v-if="data.classes.length === 0" class="p-empty">{{ t('insights.overview.empty') }}</p>

                    <section
                        v-for="row in data.classes"
                        :key="row.session_class_id"
                        class="panel-card overview-class"
                        :aria-labelledby="`class-${row.session_class_id}`"
                        data-testid="overview-class"
                    >
                        <h2 :id="`class-${row.session_class_id}`" class="panel-card__title">{{ level(row.level) }}</h2>
                        <p v-if="row.suppressed" class="insight-others" data-testid="small-class">
                            {{ t('insights.overview.smallClass', { count: formatInteger(row.enrolled) }) }}
                        </p>
                        <template v-else>
                            <p class="insight-meta">
                                {{ t('insights.overview.enrolled') }}:
                                {{ t('insights.overview.enrolledCount', { count: formatInteger(row.enrolled) }) }}
                            </p>
                            <ul class="overview-subjects">
                                <li
                                    v-for="subject in row.subjects"
                                    :key="subject.class_subject_id"
                                    class="overview-subject"
                                    data-testid="overview-subject"
                                >
                                    <h3 class="overview-subject__title">
                                        {{ localizedName(locale, subject.subject.name, subject.subject.name_en) }}
                                    </h3>
                                    <dl class="overview-subject__facts">
                                        <div>
                                            <dt>{{ t('insights.overview.active7d') }}</dt>
                                            <dd><CountBand :band="subject.active_7d" :of="row.enrolled" /></dd>
                                        </div>
                                        <div>
                                            <dt>{{ t('insights.overview.finishedLesson7d') }}</dt>
                                            <dd><CountBand :band="subject.finished_lesson_7d" :of="row.enrolled" /></dd>
                                        </div>
                                        <div>
                                            <dt>{{ t('insights.overview.struggling') }}</dt>
                                            <dd>
                                                <ul
                                                    v-if="subject.struggling_concepts.length > 0"
                                                    class="overview-entries"
                                                >
                                                    <li
                                                        v-for="entry in subject.struggling_concepts"
                                                        :key="entry.concept.name"
                                                    >
                                                        <span class="count-band__bar" aria-hidden="true"
                                                            ><span
                                                                class="count-band__fill"
                                                                :style="{ width: width(entry.children, row.enrolled) }"
                                                        /></span>
                                                        <span :lang="entry.concept.lang">{{
                                                            t('insights.overview.entryLine', {
                                                                name: entry.concept.name,
                                                                count: formatInteger(entry.children),
                                                            })
                                                        }}</span>
                                                    </li>
                                                </ul>
                                                <span v-else>{{ t('insights.overview.noEntries') }}</span>
                                            </dd>
                                        </div>
                                        <div>
                                            <dt>{{ t('insights.overview.recurring') }}</dt>
                                            <dd>
                                                <ul
                                                    v-if="subject.recurring_misconceptions.length > 0"
                                                    class="overview-entries"
                                                >
                                                    <li
                                                        v-for="entry in subject.recurring_misconceptions"
                                                        :key="entry.title"
                                                    >
                                                        <span class="count-band__bar" aria-hidden="true"
                                                            ><span
                                                                class="count-band__fill"
                                                                :style="{ width: width(entry.children, row.enrolled) }"
                                                        /></span>
                                                        <span :lang="entry.lang">{{
                                                            t('insights.overview.entryLine', {
                                                                name: entry.title,
                                                                count: formatInteger(entry.children),
                                                            })
                                                        }}</span>
                                                    </li>
                                                </ul>
                                                <span v-else>{{ t('insights.overview.noEntries') }}</span>
                                            </dd>
                                        </div>
                                        <div>
                                            <dt>{{ t('insights.overview.assessments') }}</dt>
                                            <dd>
                                                {{
                                                    t('insights.overview.assessmentsLine', {
                                                        published: formatInteger(subject.assessments.published),
                                                        closed: formatInteger(subject.assessments.closed),
                                                    })
                                                }}
                                            </dd>
                                        </div>
                                    </dl>
                                </li>
                            </ul>

                            <button
                                v-if="row.subjects.length > 0"
                                type="button"
                                class="btn btn--ghost btn--sm insight-disclosure"
                                :aria-expanded="tables.has(row.session_class_id) ? 'true' : 'false'"
                                :aria-controls="`table-${row.session_class_id}`"
                                data-testid="overview-table-toggle"
                                @click="toggle(row.session_class_id)"
                            >
                                {{
                                    tables.has(row.session_class_id)
                                        ? t('insights.overview.hideTable')
                                        : t('insights.overview.showTable')
                                }}
                            </button>
                            <div
                                v-show="tables.has(row.session_class_id)"
                                :id="`table-${row.session_class_id}`"
                                v-scroll-region
                                class="data-table-wrap"
                            >
                                <table class="data-table">
                                    <caption>
                                        {{
                                            t('insights.overview.tableCaption', { class: level(row.level) })
                                        }}
                                    </caption>
                                    <thead>
                                        <tr>
                                            <th scope="col">{{ t('insights.overview.subject') }}</th>
                                            <th scope="col">{{ t('insights.overview.active7d') }}</th>
                                            <th scope="col">{{ t('insights.overview.finishedLesson7d') }}</th>
                                            <th scope="col">{{ t('insights.overview.struggling') }}</th>
                                            <th scope="col">{{ t('insights.overview.recurring') }}</th>
                                            <th scope="col">{{ t('insights.overview.assessments') }}</th>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <tr v-for="subject in row.subjects" :key="subject.class_subject_id">
                                            <th scope="row">
                                                {{
                                                    localizedName(locale, subject.subject.name, subject.subject.name_en)
                                                }}
                                            </th>
                                            <td><CountBand :band="subject.active_7d" /></td>
                                            <td><CountBand :band="subject.finished_lesson_7d" /></td>
                                            <td>
                                                {{
                                                    subject.struggling_concepts
                                                        .map((entry) =>
                                                            t('insights.overview.entryLine', {
                                                                name: entry.concept.name,
                                                                count: formatInteger(entry.children),
                                                            }),
                                                        )
                                                        .join(', ') || t('insights.overview.noEntries')
                                                }}
                                            </td>
                                            <td>
                                                {{
                                                    subject.recurring_misconceptions
                                                        .map((entry) =>
                                                            t('insights.overview.entryLine', {
                                                                name: entry.title,
                                                                count: formatInteger(entry.children),
                                                            }),
                                                        )
                                                        .join(', ') || t('insights.overview.noEntries')
                                                }}
                                            </td>
                                            <td class="data-table__nowrap">
                                                {{
                                                    t('insights.overview.assessmentsLine', {
                                                        published: formatInteger(subject.assessments.published),
                                                        closed: formatInteger(subject.assessments.closed),
                                                    })
                                                }}
                                            </td>
                                        </tr>
                                    </tbody>
                                </table>
                            </div>
                        </template>
                    </section>
                </template>
            </div>
        </LoadState>
    </PanelLayout>
</template>
