<script setup lang="ts">
/**
 * The printable copy of a paper check (T16, §9.3): the A4 question paper
 * (title, class, subject, date, blank name and roll lines, numbered questions
 * with lettered options and answer boxes) or the answer key. No child data.
 * Nothing prints automatically: the teacher presses "প্রিন্ট করুন".
 */
import '@css/panel/print.css';

import { computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';

import PrintSheet from '@/components/assessment/PrintSheet.vue';
import LoadState from '@/components/panel/LoadState.vue';
import { useAssessmentsApi } from '@/composables/useAssessmentsApi';
import { useDateFormat } from '@/composables/useDateFormat';
import { useLoader } from '@/composables/useLoader';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { localizedName } from '@/utils/institutes';
import { localDateInstant } from '@/utils/learning';

const { t, locale } = useI18n();
const { formatDate } = useDateFormat();
const route = useRoute();
const api = useAssessmentsApi();

const instituteId = computed(() => String(route.params.instituteId));
const assignmentId = computed(() => String(route.params.assignmentId));
const assessmentId = computed(() => String(route.params.assessmentId));
const copy = computed<'questions' | 'key'>(() => (route.params.copy === 'key' ? 'key' : 'questions'));

const { data, loading, error, run } = useLoader(
    (signal) => api.print(instituteId.value, assignmentId.value, assessmentId.value, copy.value, signal),
    { scope: useRouteScope('instituteId', 'assignmentId', 'assessmentId', 'copy') },
);

const classLine = computed(() => {
    const value = data.value;

    return value
        ? t('assessments.print.classLine', {
              class: localizedName(locale.value, value.class.level.name, value.class.level.name_en),
              section: value.class.section.name,
              subject: localizedName(locale.value, value.class.subject.name, value.class.subject.name_en),
          })
        : '';
});

const dateLine = computed(() =>
    data.value?.assessment.opens_on
        ? t('assessments.print.openOn', { date: formatDate(localDateInstant(data.value.assessment.opens_on)) })
        : '',
);

const pageTitle = computed(() =>
    copy.value === 'key' ? t('assessments.print.key') : t('assessments.print.questions'),
);

function print(): void {
    window.print();
}

onMounted(run);
</script>

<template>
    <PanelLayout :title="pageTitle">
        <template #back>
            <RouterLink
                class="panel-back"
                :to="{ name: 'instructor-assessment', params: { instituteId, assignmentId, assessmentId } }"
                >{{ t('assessments.print.back') }}</RouterLink
            >
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="data">
                <div class="print-toolbar">
                    <p class="p-note">{{ t('assessments.print.screenHint') }}</p>
                    <button type="button" class="btn btn--brand" data-testid="print-button" @click="print">
                        {{ t('assessments.print.printButton') }}
                    </button>
                </div>
                <div class="print-sheets">
                    <PrintSheet
                        :items="data.items"
                        :copy="data.copy"
                        :title="data.assessment.title"
                        :class-line="classLine"
                        :date-line="dateLine"
                    />
                </div>
            </template>
        </LoadState>
    </PanelLayout>
</template>
