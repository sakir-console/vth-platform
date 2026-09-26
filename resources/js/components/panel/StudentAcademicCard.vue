<script setup lang="ts">
/**
 * A student's own class, section, roll number and subjects, also shown to a
 * guardian for a verified child at that link's institute. Reads the person's
 * own records, so it keeps working while the academics feature is paused for
 * staff.
 */
import { computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';

import { useAcademicApi } from '@/composables/useAcademicApi';
import { useDateFormat } from '@/composables/useDateFormat';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useRouteScope } from '@/composables/useRouteScope';
import { localizedName } from '@/utils/institutes';

import LoadState from './LoadState.vue';

const props = defineProps<{
    /** Either the institute whose panel this is, or the child of a verified guardian link. */
    instituteId?: string;
    studentId?: string;
    heading: string;
    emptyText: string;
    headingId: string;
}>();

const { t, locale } = useI18n();
const { formatDate } = useDateFormat();
const { formatNumber } = useLocaleFormat();
const api = useAcademicApi();

const { data, loading, error, run } = useLoader(
    () =>
        props.studentId === undefined ? api.myEnrollment(props.instituteId ?? '') : api.childAcademic(props.studentId),
    { scope: useRouteScope(props.studentId === undefined ? 'instituteId' : 'studentId') },
);

onMounted(run);

const level = computed(() => {
    const current = data.value?.current;

    return current === undefined || current === null
        ? ''
        : localizedName(locale.value, current.class.level.name, current.class.level.name_en);
});
</script>

<template>
    <section class="panel-card" :aria-labelledby="headingId">
        <h2 :id="headingId" class="panel-card__title">{{ heading }}</h2>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="data">
                <p v-if="data.current === null" class="p-empty">{{ emptyText }}</p>
                <template v-else>
                    <dl class="p-facts">
                        <div>
                            <dt>{{ t('academics.student.class') }}</dt>
                            <dd>{{ level }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('academics.student.section') }}</dt>
                            <dd>{{ data.current.section.name }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('academics.student.roll') }}</dt>
                            <dd dir="ltr">{{ data.current.roll_number ?? t('academics.roster.noRoll') }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('academics.student.session') }}</dt>
                            <dd>{{ data.current.session.name }}</dd>
                        </div>
                    </dl>

                    <p v-if="data.current.subjects.length" class="p-note">
                        {{ t('academics.student.subjects') }}:
                        {{
                            data.current.subjects
                                .map((subject) => localizedName(locale, subject.name, subject.name_en))
                                .join(', ')
                        }}
                    </p>
                </template>

                <template v-if="data.upcoming.length">
                    <h3 class="p-field__label">{{ t('academics.student.upcoming') }}</h3>
                    <ul class="p-timeline">
                        <li v-for="entry in data.upcoming" :key="entry.enrollment_id">
                            <p class="p-timeline__head">
                                {{ entry.session.name }} ·
                                {{ localizedName(locale, entry.class.level.name, entry.class.level.name_en) }} ·
                                {{ entry.section.name }}
                                <span class="status-badge status-badge--info">{{
                                    t(`academics.status.${entry.status}`)
                                }}</span>
                            </p>
                            <p class="p-timeline__time">
                                {{ t('academics.student.roll') }}:
                                <span dir="ltr">{{ entry.roll_number ?? t('academics.roster.noRoll') }}</span>
                                · {{ t('academics.student.startsOn', { date: formatDate(entry.session.starts_on) }) }}
                            </p>
                        </li>
                    </ul>
                </template>

                <template v-if="data.history.length">
                    <h3 class="p-field__label">{{ t('academics.student.history') }}</h3>
                    <ul class="p-timeline">
                        <li v-for="entry in data.history" :key="entry.enrollment_id">
                            <p class="p-timeline__head">
                                {{ entry.session.name }} ·
                                {{ localizedName(locale, entry.class.level.name, entry.class.level.name_en) }} ·
                                {{ entry.section.name }}
                                <span class="status-badge">{{ t(`academics.status.${entry.status}`) }}</span>
                            </p>
                            <p class="p-timeline__time">{{ formatDate(entry.ended_at ?? entry.enrolled_on) }}</p>
                        </li>
                    </ul>
                    <p v-if="data.history_total > data.history.length" class="p-note">
                        {{
                            t('academics.student.historyMore', {
                                shown: formatNumber(data.history.length),
                                total: formatNumber(data.history_total),
                            })
                        }}
                    </p>
                </template>
            </template>
        </LoadState>
    </section>
</template>
