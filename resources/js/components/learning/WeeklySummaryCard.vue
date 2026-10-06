<script setup lang="ts">
/**
 * The guardian's weekly summary of one child (Phase 5, G1; D-219): a week
 * switcher (this week and the three before), seven day icons with their meaning
 * in text, and short sentences built here from reviewed templates out of the
 * structured facts the server sends. Mistakes are named only by their
 * child-facing `learner_title` with the reviewed home tip, never by a staff
 * title (D-228). When the institute has switched staff insights on, the last
 * line says so (D-235). No percentages, charts or comparisons; it loads itself
 * and keeps nothing outside this component (§9.7).
 *
 * A paused `learning` is explained once, by the learning card below it
 * (ChildLearningCard), not here. Where learning was never switched on at the
 * institute (O-11: not rolled out yet), the card shows one neutral note instead
 * of a week of "did not study" days.
 */
import '@css/panel/learning.css';

import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';

import type { GuardianWeeklySummary } from '@/api/insights';
import type { ConceptName } from '@/api/learning';
import LoadState from '@/components/panel/LoadState.vue';
import { useInsightsApi } from '@/composables/useInsightsApi';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useRouteScope } from '@/composables/useRouteScope';
import { DEFAULT_LOCALE, isSupportedLocale, LOCALE_TAGS } from '@/i18n';
import { localizedName } from '@/utils/institutes';
import { localDateInstant } from '@/utils/learning';

const props = withDefaults(defineProps<{ studentId: string; childName?: string | null }>(), { childName: null });

const { t, locale } = useI18n();
const { formatInteger } = useLocaleFormat();
const api = useInsightsApi();

/** The chosen week's start; null is the current week. */
const week = ref<string | null>(null);

const { data, loading, error, run } = useLoader((signal) => api.weeklySummary(props.studentId, week.value, signal), {
    scope: useRouteScope('studentId'),
    reset: () => {
        week.value = null;
    },
});

onMounted(run);

function choose(start: string, index: number): void {
    const next = index === 0 ? null : start;

    if (next !== week.value) {
        week.value = next;
        void run();
    }
}

const intl = computed(() => LOCALE_TAGS[isSupportedLocale(locale.value) ? locale.value : DEFAULT_LOCALE].intl);
const weekday = computed(() => new Intl.DateTimeFormat(intl.value, { weekday: 'short', timeZone: 'Asia/Dhaka' }));
const shortDate = computed(
    () => new Intl.DateTimeFormat(intl.value, { day: 'numeric', month: 'short', timeZone: 'Asia/Dhaka' }),
);

function dayName(date: string): string {
    return weekday.value.format(new Date(localDateInstant(date)));
}

function range(start: string, end: string): string {
    return t('guardians.weekly.weekRange', {
        start: shortDate.value.format(new Date(localDateInstant(start))),
        end: shortDate.value.format(new Date(localDateInstant(end))),
    });
}

type DayMark = 'studied' | 'notStudied' | 'rest' | 'future';

function markOf(day: GuardianWeeklySummary['days'][number]): DayMark {
    if (day.future) {
        return 'future';
    }

    if (day.studied) {
        return 'studied';
    }

    return day.rest ? 'rest' : 'notStudied';
}

const DAY_TEXT: Record<DayMark, string> = {
    studied: 'guardians.weekly.dayStudied',
    notStudied: 'guardians.weekly.dayNotStudied',
    rest: 'guardians.weekly.dayRest',
    future: 'guardians.weekly.dayFuture',
};

const name = computed(() => props.childName || t('guardians.weekly.childFallback'));

function names(list: ConceptName[]): ConceptName[] {
    return list.slice(0, 3);
}

const selected = computed(() => {
    const summary = data.value;

    return summary === null
        ? 0
        : Math.max(
              0,
              summary.weeks.findIndex((entry) => entry.start === summary.week.start),
          );
});
</script>

<template>
    <section
        class="panel-card learn-card weekly-summary"
        data-testid="weekly-summary-card"
        aria-labelledby="weekly-summary-title"
    >
        <h2 id="weekly-summary-title" class="panel-card__title">{{ t('guardians.weekly.title') }}</h2>

        <div v-if="data" class="weekly-summary__weeks" role="group" :aria-label="t('guardians.weekly.weekTabs')">
            <button
                v-for="(entry, index) in data.weeks"
                :key="entry.start"
                type="button"
                class="btn btn--sm weekly-summary__week"
                :class="index === selected ? 'btn--brand' : 'btn--ghost'"
                :aria-pressed="index === selected ? 'true' : 'false'"
                :disabled="loading"
                data-testid="weekly-week"
                @click="choose(entry.start, index)"
            >
                {{ index === 0 ? t('guardians.weekly.thisWeek') : range(entry.start, entry.end) }}
            </button>
        </div>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="data">
                <p v-if="data.paused.assessments" class="p-note" data-testid="weekly-paused-assessments">
                    {{ t('guardians.weekly.pausedAssessments') }}
                </p>

                <p v-if="!data.available" class="p-empty" data-testid="weekly-unavailable">
                    {{ t('guardians.weekly.unavailable') }}
                </p>
                <template v-else-if="!data.learning_started">
                    <p class="p-empty" data-testid="weekly-not-started">{{ t('guardians.weekly.notStarted') }}</p>
                    <p v-if="data.assessments_done > 0">
                        {{ t('guardians.weekly.assessments', { count: formatInteger(data.assessments_done) }) }}
                    </p>
                </template>
                <template v-else>
                    <ul class="weekly-days" data-testid="weekly-days">
                        <li
                            v-for="day in data.days"
                            :key="day.date"
                            class="weekly-day"
                            :class="`weekly-day--${markOf(day)}`"
                            :data-mark="markOf(day)"
                        >
                            <span class="weekly-day__name">{{ dayName(day.date) }}</span>
                            <svg class="weekly-day__icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                <path v-if="markOf(day) === 'studied'" d="M5 12.5l4.5 4.5L19 7.5" />
                                <path
                                    v-else-if="markOf(day) === 'rest'"
                                    d="M15.5 4.5a8 8 0 1 0 4 11 6.5 6.5 0 0 1-4-11z"
                                />
                                <circle
                                    v-else
                                    cx="12"
                                    cy="12"
                                    r="6"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2"
                                />
                            </svg>
                            <span class="weekly-day__text">{{ t(DAY_TEXT[markOf(day)]) }}</span>
                        </li>
                    </ul>

                    <div class="weekly-summary__lines" data-testid="weekly-lines">
                        <p v-if="data.quiet" data-testid="weekly-quiet">{{ t('guardians.weekly.quiet') }}</p>
                        <p v-else>
                            {{ t('guardians.weekly.active', { name, days: formatInteger(data.days_studied) }) }}
                        </p>
                        <p v-if="data.lessons_finished > 0">
                            {{ t('guardians.weekly.lessons', { count: formatInteger(data.lessons_finished) }) }}
                        </p>
                        <p v-if="data.practice_done > 0">
                            {{ t('guardians.weekly.practice', { count: formatInteger(data.practice_done) }) }}
                        </p>
                        <p v-if="data.assessments_done > 0">
                            {{ t('guardians.weekly.assessments', { count: formatInteger(data.assessments_done) }) }}
                        </p>
                    </div>

                    <div
                        v-for="subject in data.subjects"
                        :key="subject.subject.id"
                        class="weekly-summary__subject"
                        data-testid="weekly-subject"
                    >
                        <h3 class="learn-subheading">
                            {{ localizedName(locale, subject.subject.name, subject.subject.name_en) }}
                        </h3>
                        <i18n-t
                            v-if="subject.doing_well.length"
                            keypath="guardians.weekly.doingWell"
                            tag="p"
                            scope="global"
                        >
                            <template #list>
                                <template v-for="(concept, index) in names(subject.doing_well)" :key="index">
                                    <span v-if="index > 0">, </span><span :lang="concept.lang">{{ concept.name }}</span>
                                </template>
                            </template>
                        </i18n-t>
                        <i18n-t
                            v-if="subject.needs_help.length"
                            keypath="guardians.weekly.needsHelp"
                            tag="p"
                            scope="global"
                        >
                            <template #list>
                                <template v-for="(concept, index) in names(subject.needs_help)" :key="index">
                                    <span v-if="index > 0">, </span><span :lang="concept.lang">{{ concept.name }}</span>
                                </template>
                            </template>
                        </i18n-t>
                        <div
                            v-for="(mistake, index) in subject.returning_mistakes.slice(0, 2)"
                            :key="`returning-${index}`"
                            class="weekly-summary__mistake"
                            data-testid="weekly-returning"
                        >
                            <i18n-t keypath="guardians.weekly.returning" tag="p" scope="global">
                                <template #title>
                                    <span :lang="mistake.lang">{{ mistake.learner_title }}</span>
                                </template>
                            </i18n-t>
                            <i18n-t
                                v-if="mistake.guardian_tip"
                                keypath="guardians.weekly.tip"
                                tag="p"
                                class="weekly-summary__tip"
                                scope="global"
                            >
                                <template #tip>
                                    <span :lang="mistake.lang">{{ mistake.guardian_tip }}</span>
                                </template>
                            </i18n-t>
                        </div>
                        <i18n-t
                            v-if="subject.improving.length"
                            keypath="guardians.weekly.improving"
                            tag="p"
                            scope="global"
                        >
                            <template #list>
                                <template v-for="(entry, index) in subject.improving.slice(0, 2)" :key="index">
                                    <span v-if="index > 0">, </span
                                    ><span :lang="entry.lang">{{ entry.learner_title }}</span>
                                </template>
                            </template>
                        </i18n-t>
                    </div>
                </template>

                <p v-if="data.staff_insights" class="p-note weekly-summary__notice" data-testid="weekly-staff-notice">
                    {{ t('guardians.weekly.staffNotice') }}
                </p>
            </template>
        </LoadState>
    </section>
</template>
