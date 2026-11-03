<script setup lang="ts">
/**
 * A printable practice sheet for one returning mistake (T3, §9.3): a screen
 * view with a "প্রিন্ট করুন" button; print.css prints the questions on the
 * first page (blank name and date lines) and the key on the second. No child
 * data. Nothing prints by itself.
 */
import '@css/panel/insights.css';
import '@css/panel/print.css';

import { computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';

import PrintSheet from '@/components/assessment/PrintSheet.vue';
import LoadState from '@/components/panel/LoadState.vue';
import { useAssessmentsApi } from '@/composables/useAssessmentsApi';
import { useLoader } from '@/composables/useLoader';
import { useInstructorNav } from '@/composables/usePanelNav';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';

const { t } = useI18n();
const route = useRoute();
const api = useAssessmentsApi();

const instituteId = computed(() => String(route.params.instituteId));
const nav = useInstructorNav(instituteId);
const assignmentId = computed(() => String(route.params.assignmentId));
const misconceptionId = computed(() => String(route.params.misconceptionId));

const { data, loading, error, run } = useLoader(
    (signal) => api.practiceSheet(instituteId.value, assignmentId.value, misconceptionId.value, signal),
    { scope: useRouteScope('instituteId', 'assignmentId', 'misconceptionId') },
);

function print(): void {
    window.print();
}

onMounted(run);
</script>

<template>
    <PanelLayout :nav="nav" :title="t('insights.practiceSheet.title')" :lede="t('insights.practiceSheet.lede')">
        <template #back>
            <RouterLink
                class="panel-back"
                :to="{ name: 'instructor-class-insights', params: { instituteId, assignmentId } }"
                >{{ t('insights.practiceSheet.back') }}</RouterLink
            >
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="data">
                <div class="print-toolbar">
                    <p class="insight-meta" :lang="data.misconception.lang">{{ data.misconception.title }}</p>
                    <p class="p-note">{{ t('assessments.print.screenHint') }}</p>
                    <button type="button" class="btn btn--brand" data-testid="print-button" @click="print">
                        {{ t('insights.practiceSheet.printButton') }}
                    </button>
                </div>
                <div class="print-sheets">
                    <PrintSheet
                        :items="data.questions"
                        copy="questions"
                        :title="data.content.title"
                        :lang="data.content.lang"
                        :roll-line="false"
                    />
                    <PrintSheet
                        :items="data.questions"
                        copy="key"
                        :title="data.content.title"
                        :lang="data.content.lang"
                    />
                </div>
            </template>
        </LoadState>
    </PanelLayout>
</template>
