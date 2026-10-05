<script setup lang="ts">
/**
 * The student's class checks (Phase 5, S1): the open ones, those coming up, and
 * those ended in the last days, each with its state in words. Only the child's
 * own checks of their current section; never a class figure. Nothing is kept
 * outside this page (§9.7).
 */
import '@css/panel/learning.css';

import { computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';

import type { StudentAssessmentPhase, StudentAssessmentRow } from '@/api/assessments';
import LoadState from '@/components/panel/LoadState.vue';
import { useAssessmentsApi } from '@/composables/useAssessmentsApi';
import { useDateFormat } from '@/composables/useDateFormat';
import { useLearnerNav } from '@/composables/useLearnerNav';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { localizedName } from '@/utils/institutes';
import { localDateInstant } from '@/utils/learning';

const { t, locale } = useI18n();
const { formatDate } = useDateFormat();
const { formatInteger } = useLocaleFormat();
const route = useRoute();
const api = useAssessmentsApi();

const instituteId = computed(() => String(route.params.instituteId));
const nav = useLearnerNav(instituteId);

const { data, loading, error, run } = useLoader((signal) => api.myAssessments(instituteId.value, signal), {
    scope: useRouteScope('instituteId'),
});

const PHASES: StudentAssessmentPhase[] = ['open', 'upcoming', 'ended'];

const groups = computed(() =>
    PHASES.map((phase) => ({
        phase,
        rows: (data.value?.assessments ?? []).filter((row) => row.phase === phase),
    })).filter((group) => group.rows.length > 0),
);

function day(date: string): string {
    return formatDate(localDateInstant(date));
}

/** The child's own state of a check, in words; never correctness. */
function stateOf(row: StudentAssessmentRow): string {
    if (row.attempt === null) {
        return t('learning.assessments.states.notStarted');
    }

    return row.attempt.status === 'submitted' || row.phase === 'ended'
        ? t('learning.assessments.states.handedIn')
        : t('learning.assessments.states.inProgress');
}

function dateLine(row: StudentAssessmentRow): string {
    switch (row.phase) {
        case 'upcoming':
            return t('learning.assessments.opensOn', { date: day(row.opens_on) });
        case 'open':
            return t('learning.assessments.closesOn', { date: day(row.closes_on) });
        default:
            return t('learning.assessments.endedOn', { date: day(row.closes_on) });
    }
}

onMounted(run);
</script>

<template>
    <PanelLayout
        :title="t('learning.assessments.title')"
        :lede="t('learning.assessments.lede')"
        :nav="nav"
        :nav-label="t('learning.nav.label')"
    >
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'student-workspace', params: { instituteId } }">{{
                t('learning.home.backToMyPage')
            }}</RouterLink>
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="data">
                <p v-if="groups.length === 0" class="p-empty" data-testid="assessments-empty">
                    {{ t('learning.assessments.empty') }}
                </p>
                <section
                    v-for="group in groups"
                    :key="group.phase"
                    class="learn-checks"
                    :aria-labelledby="`checks-${group.phase}`"
                    :data-testid="`checks-${group.phase}`"
                >
                    <h2 :id="`checks-${group.phase}`" class="learn-section-title">
                        {{ t(`learning.assessments.groups.${group.phase}`) }}
                    </h2>
                    <ul class="learn-list">
                        <li
                            v-for="row in group.rows"
                            :key="row.id"
                            class="learn-list__item learn-check"
                            data-testid="student-check"
                        >
                            <div class="learn-check__body">
                                <p class="learn-card__lead">{{ row.title }}</p>
                                <p class="learn-card__meta">
                                    {{ localizedName(locale, row.subject.name, row.subject.name_en) }} ·
                                    {{
                                        t('learning.assessments.questionCount', {
                                            count: formatInteger(row.item_count),
                                        })
                                    }}
                                    · {{ dateLine(row) }}
                                </p>
                                <p class="learn-check__chips">
                                    <span class="learn-chip" :class="`learn-chip--${row.phase}`">{{
                                        t(`learning.assessments.phases.${row.phase}`)
                                    }}</span>
                                    <span class="learn-chip" data-testid="check-state">{{ stateOf(row) }}</span>
                                </p>
                                <p v-if="row.result" class="learn-check__result" data-testid="check-result">
                                    {{
                                        t('learning.assessments.result', {
                                            total: formatInteger(row.result.total),
                                            correct: formatInteger(row.result.correct),
                                        })
                                    }}
                                </p>
                            </div>
                            <RouterLink
                                class="btn btn--brand learn-action"
                                :to="{ name: 'student-assessment', params: { instituteId, assessmentId: row.id } }"
                                >{{ t('learning.assessments.open') }}</RouterLink
                            >
                        </li>
                    </ul>
                </section>
            </template>
        </LoadState>
    </PanelLayout>
</template>
