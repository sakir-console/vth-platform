<script setup lang="ts">
/**
 * The teacher's class insights (T1, §9.3): phone-first, one page with an
 * in-page table of contents — who needs a little help, where the class is
 * stuck, which mistakes keep coming back, and which lessons had the most
 * "বুঝিনি". Children are always in roll order (D-213); there is no sort
 * control anywhere. Every view is recorded by the server (D-217) and nothing
 * is kept outside this page (§9.7).
 */
import '@css/panel/insights.css';

import { computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';

import type { StudentRef } from '@/api/assessments';
import ConceptInsightRow from '@/components/insights/ConceptInsightRow.vue';
import InsightsNotice from '@/components/insights/InsightsNotice.vue';
import MisconceptionGroup from '@/components/insights/MisconceptionGroup.vue';
import NeedsHelpList from '@/components/insights/NeedsHelpList.vue';
import StuckSpots from '@/components/insights/StuckSpots.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useDateFormat } from '@/composables/useDateFormat';
import { useInsightsApi } from '@/composables/useInsightsApi';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useInstructorNav } from '@/composables/usePanelNav';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { localizedName } from '@/utils/institutes';
import { localDateInstant } from '@/utils/learning';

const { t, locale } = useI18n();
const { formatDate } = useDateFormat();
const { formatInteger } = useLocaleFormat();
const route = useRoute();
const api = useInsightsApi();
const auth = useAuthStore();

const instituteId = computed(() => String(route.params.instituteId));
const nav = useInstructorNav(instituteId);
const assignmentId = computed(() => String(route.params.assignmentId));
const canManageChecks = computed(() => auth.hasInstitutePermission(instituteId.value, 'institute.assessments.manage'));

const { data, loading, error, run } = useLoader(
    (signal) => api.classInsights(instituteId.value, assignmentId.value, signal),
    { scope: useRouteScope('instituteId', 'assignmentId') },
);

const subjectName = computed(() =>
    data.value
        ? localizedName(locale.value, data.value.assignment.subject.name, data.value.assignment.subject.name_en)
        : '',
);

const title = computed(() =>
    data.value
        ? t('insights.class.titleFor', { subject: subjectName.value, section: data.value.assignment.section.name })
        : t('insights.class.title'),
);

/** The section's children by enrolment id, so every `*_ids` list is shown in the server's roll order. */
const students = computed<ReadonlyMap<string, StudentRef>>(
    () => new Map((data.value?.students ?? []).map((row) => [row.student.enrollment_id, row.student])),
);

/** Nothing learned yet: no study day, no state beyond "not started", no mistake and no stuck spot. */
const hasData = computed(() => {
    const insights = data.value;

    if (insights === null) {
        return false;
    }

    return (
        insights.students.some((row) => row.active_days > 0 || row.needs_help) ||
        insights.concepts.some((concept) => concept.counts.not_started < insights.students.length) ||
        insights.misconceptions.length > 0 ||
        insights.stuck_spots.length > 0
    );
});

const windowText = (days: number) => t('insights.class.windows', { days: formatInteger(days) });

const SECTIONS = ['needs-help', 'where-stuck', 'mistakes', 'stuck-spots'] as const;
const sectionTitles = computed<Record<(typeof SECTIONS)[number], string>>(() => ({
    'needs-help': t('insights.class.needsHelp'),
    'where-stuck': t('insights.class.whereStuck'),
    mistakes: t('insights.class.mistakesBack'),
    'stuck-spots': t('insights.class.stuckSpots'),
}));

onMounted(run);
</script>

<template>
    <PanelLayout :nav="nav" :title="title" :lede="t('insights.class.lede')">
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'instructor-classes', params: { instituteId } }">{{
                t('insights.class.back')
            }}</RouterLink>
        </template>

        <template v-if="canManageChecks" #actions>
            <RouterLink
                class="btn btn--ghost btn--sm"
                :to="{ name: 'instructor-assessments', params: { instituteId, assignmentId } }"
                >{{ t('insights.class.openChecks') }}</RouterLink
            >
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <div v-if="data" class="insight-page">
                <InsightsNotice :data-since="data.data_since" />

                <dl class="p-facts">
                    <div>
                        <dt>{{ t('insights.class.facts.class') }}</dt>
                        <dd>
                            {{ localizedName(locale, data.assignment.level.name, data.assignment.level.name_en) }}
                        </dd>
                    </div>
                    <div>
                        <dt>{{ t('insights.class.facts.section') }}</dt>
                        <dd>{{ data.assignment.section.name }}</dd>
                    </div>
                    <div>
                        <dt>{{ t('insights.class.facts.subject') }}</dt>
                        <dd>{{ subjectName }}</dd>
                    </div>
                    <div>
                        <dt>{{ t('insights.class.facts.today') }}</dt>
                        <dd>{{ formatDate(localDateInstant(data.today)) }}</dd>
                    </div>
                    <div>
                        <dt>{{ t('insights.class.facts.windows') }}</dt>
                        <dd>
                            {{
                                t('insights.class.windowsLine', {
                                    activity: windowText(data.windows.activity_days),
                                    mistakes: windowText(data.windows.misconception_days),
                                })
                            }}
                        </dd>
                    </div>
                </dl>

                <PanelAlert
                    v-if="data.learning_paused"
                    tone="warning"
                    :message="t('insights.class.learningPaused')"
                    data-testid="learning-paused"
                />
                <p v-if="!hasData" class="panel-card p-note" data-testid="insights-empty">
                    {{ t('insights.class.empty') }}
                </p>

                <nav class="insight-toc" :aria-label="t('insights.class.contents')">
                    <ul>
                        <li v-for="section in SECTIONS" :key="section">
                            <a :href="`#${section}`">{{ sectionTitles[section] }}</a>
                        </li>
                    </ul>
                </nav>

                <section id="needs-help" class="insight-section" aria-labelledby="needs-help-title">
                    <h2 id="needs-help-title" class="insight-section__title">{{ t('insights.class.needsHelp') }}</h2>
                    <NeedsHelpList
                        :students="data.students"
                        :activity-days="data.windows.activity_days"
                        :institute-id="instituteId"
                        :assignment-id="assignmentId"
                    />
                </section>

                <section id="where-stuck" class="insight-section" aria-labelledby="where-stuck-title">
                    <h2 id="where-stuck-title" class="insight-section__title">{{ t('insights.class.whereStuck') }}</h2>
                    <p v-if="!data.curriculum_available" class="p-empty" data-testid="no-curriculum">
                        {{ t('insights.class.noCurriculum') }}
                    </p>
                    <p v-else-if="data.concepts.length === 0" class="p-empty">{{ t('insights.class.noConcepts') }}</p>
                    <ul v-else class="insight-list">
                        <li v-for="concept in data.concepts" :key="concept.concept.learning_concept_id">
                            <ConceptInsightRow
                                :insight="concept"
                                :students="students"
                                :institute-id="instituteId"
                                :assignment-id="assignmentId"
                            />
                        </li>
                    </ul>
                </section>

                <section id="mistakes" class="insight-section" aria-labelledby="mistakes-title">
                    <h2 id="mistakes-title" class="insight-section__title">{{ t('insights.class.mistakesBack') }}</h2>
                    <p v-if="!data.curriculum_available" class="p-empty">{{ t('insights.class.noCurriculum') }}</p>
                    <p v-else-if="data.misconceptions.length === 0" class="p-empty">
                        {{ t('insights.class.noMistakes', { days: formatInteger(data.windows.misconception_days) }) }}
                    </p>
                    <ul v-else class="insight-list">
                        <li
                            v-for="mistake in data.misconceptions"
                            :key="mistake.misconception.learning_misconception_id"
                        >
                            <MisconceptionGroup
                                :insight="mistake"
                                :students="students"
                                :institute-id="instituteId"
                                :assignment-id="assignmentId"
                            />
                        </li>
                    </ul>
                </section>

                <section id="stuck-spots" class="insight-section" aria-labelledby="stuck-spots-title">
                    <h2 id="stuck-spots-title" class="insight-section__title">{{ t('insights.class.stuckSpots') }}</h2>
                    <StuckSpots
                        :spots="data.stuck_spots"
                        :days="data.windows.stuck_spot_days"
                        :min="data.stuck_spot_min_students"
                        :institute-id="instituteId"
                        :assignment-id="assignmentId"
                    />
                </section>
            </div>
        </LoadState>
    </PanelLayout>
</template>
