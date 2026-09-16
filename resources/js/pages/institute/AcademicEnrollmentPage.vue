<script setup lang="ts">
/**
 * One enrolment with its history: creation, roll changes, activation, moves
 * and endings. The history the detail returns is bounded; older entries are
 * on the events list.
 */
import { computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';

import LoadState from '@/components/panel/LoadState.vue';
import { useAcademicApi } from '@/composables/useAcademicApi';
import { useDateFormat } from '@/composables/useDateFormat';
import { useLoader } from '@/composables/useLoader';
import { useInstituteNav } from '@/composables/usePanelNav';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { localizedName } from '@/utils/institutes';

const { t, locale } = useI18n();
const { formatDate, formatDateTime } = useDateFormat();
const { formatNumber } = useLocaleFormat();
const route = useRoute();
const api = useAcademicApi();

const instituteId = computed(() => String(route.params.instituteId));
const enrollmentId = computed(() => String(route.params.enrollmentId));
const nav = useInstituteNav(instituteId);

const {
    data: enrollment,
    loading,
    error,
    run,
} = useLoader(() => api.enrollment(instituteId.value, enrollmentId.value), {
    scope: useRouteScope('instituteId', 'enrollmentId'),
});

onMounted(run);
</script>

<template>
    <PanelLayout
        :title="enrollment?.student.display_name ?? t('academics.roster.columns.student')"
        :nav="nav"
        :nav-label="t('institute.navLabel')"
    >
        <template #back>
            <RouterLink
                v-if="enrollment"
                class="panel-back"
                :to="{ name: 'institute-academic-section', params: { instituteId, sectionId: enrollment.section.id } }"
                >{{ t('academics.roster.back') }}</RouterLink
            >
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="enrollment">
                <section class="panel-card" aria-labelledby="enrollment-summary">
                    <h2 id="enrollment-summary" class="panel-card__title">
                        {{ enrollment.student.display_name ?? t('institute.members.unnamed') }}
                    </h2>
                    <p>
                        <span class="status-badge">{{ t(`academics.status.${enrollment.status}`) }}</span>
                    </p>
                    <dl class="p-facts">
                        <div>
                            <dt>{{ t('academics.student.session') }}</dt>
                            <dd>{{ enrollment.session.name }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('academics.student.class') }}</dt>
                            <dd>
                                {{ localizedName(locale, enrollment.class.level.name, enrollment.class.level.name_en) }}
                            </dd>
                        </div>
                        <div>
                            <dt>{{ t('academics.student.section') }}</dt>
                            <dd>{{ enrollment.section.name }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('academics.student.roll') }}</dt>
                            <dd dir="ltr">{{ enrollment.roll_number ?? t('academics.roster.noRoll') }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('academics.unenrolled.columns.username') }}</dt>
                            <dd dir="ltr">{{ enrollment.student.username }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('academics.roster.columns.status') }}</dt>
                            <dd>{{ formatDate(enrollment.enrolled_on) }}</dd>
                        </div>
                    </dl>
                    <p v-if="enrollment.end_reason" class="p-note">{{ enrollment.end_reason }}</p>
                </section>

                <section class="panel-card" aria-labelledby="enrollment-history">
                    <h2 id="enrollment-history" class="panel-card__title">{{ t('academics.roster.history') }}</h2>
                    <ul class="p-timeline">
                        <li v-for="event in enrollment.events" :key="event.id">
                            <p class="p-timeline__head">
                                {{ t(`academics.status.${event.to_status ?? event.event}`) }}
                                <span v-if="event.to_roll_number !== event.from_roll_number" dir="ltr">
                                    {{ event.from_roll_number ?? '—' }} → {{ event.to_roll_number ?? '—' }}
                                </span>
                            </p>
                            <p class="p-timeline__time">
                                {{ formatDateTime(event.occurred_at) }} ·
                                {{ event.actor.display_name ?? t('institute.members.unnamed') }}
                            </p>
                        </li>
                    </ul>
                    <p v-if="enrollment.events_total > enrollment.events.length" class="p-note">
                        {{
                            t('academics.roster.historyMore', {
                                shown: formatNumber(enrollment.events.length),
                                total: formatNumber(enrollment.events_total),
                            })
                        }}
                    </p>
                </section>
            </template>
        </LoadState>
    </PanelLayout>
</template>
