<script setup lang="ts">
/**
 * "যাদের একটু সাহায্য দরকার" (§9.3, section 1): the children with
 * `needs_help`, in the order the server sent them (roll order, D-213), each
 * with their struggling concepts, returning mistakes and study days. The rest
 * are counted, not listed. No sort control, no ranking.
 */
import '@css/panel/insights.css';

import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import type { InsightStudentRow } from '@/api/insights';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { vScrollRegion } from '@/directives/scrollRegion';

const props = defineProps<{
    students: InsightStudentRow[];
    activityDays: number;
    instituteId: string;
    assignmentId: string;
}>();

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();

const helped = computed(() => props.students.filter((row) => row.needs_help));
const others = computed(() => props.students.length - helped.value.length);

/** A short list with how many more there are ("যুক্তবর্ণ চেনা +১"). */
function listed(names: string[], total: number): string {
    if (names.length === 0) {
        return t('insights.class.none');
    }

    const list = names.join(', ');

    return total > names.length ? t('insights.class.more', { list, count: formatInteger(total - names.length) }) : list;
}
</script>

<template>
    <div class="insight-section" data-testid="needs-help">
        <p v-if="helped.length === 0" class="p-empty">{{ t('insights.class.needsHelpNone') }}</p>
        <div v-else v-scroll-region class="data-table-wrap">
            <table class="data-table">
                <caption class="sr-only">
                    {{
                        t('insights.class.needsHelp')
                    }}
                </caption>
                <thead>
                    <tr>
                        <th scope="col">{{ t('insights.class.columns.roll') }}</th>
                        <th scope="col">{{ t('insights.class.columns.name') }}</th>
                        <th scope="col">{{ t('insights.class.columns.struggling') }}</th>
                        <th scope="col">{{ t('insights.class.columns.mistakes') }}</th>
                        <th scope="col">
                            {{
                                t('insights.class.columns.studyDays', {
                                    window: t('insights.class.windows', { days: formatInteger(activityDays) }),
                                })
                            }}
                        </th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in helped" :key="row.student.enrollment_id" data-testid="needs-help-row">
                        <td class="data-table__nowrap" dir="ltr">
                            {{ row.student.roll_number ?? t('insights.class.noRoll') }}
                        </td>
                        <th scope="row">
                            <RouterLink
                                :to="{
                                    name: 'instructor-student-insight',
                                    params: { instituteId, assignmentId, enrollmentId: row.student.enrollment_id },
                                }"
                                >{{ row.student.display_name }}</RouterLink
                            >
                        </th>
                        <td>
                            {{
                                listed(
                                    row.struggling.map((concept) => concept.name),
                                    row.struggling_count,
                                )
                            }}
                        </td>
                        <td>
                            {{
                                listed(
                                    row.recurring.map((mistake) => mistake.title),
                                    row.recurring_count,
                                )
                            }}
                        </td>
                        <td class="data-table__nowrap">
                            {{ t('insights.class.studyDaysValue', { days: formatInteger(row.active_days) }) }}
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>
        <p v-if="helped.length > 0 && others > 0" class="insight-others" data-testid="others-on-track">
            {{ t('insights.class.othersOnTrack', { count: formatInteger(others) }) }}
        </p>
    </div>
</template>
