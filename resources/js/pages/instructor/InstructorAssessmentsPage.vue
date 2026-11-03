<script setup lang="ts">
/**
 * The class checks of one of the teacher's classes (T5, §9.3): title,
 * delivery, phase, dates and participation, newest first, and "নতুন যাচাই"
 * (T6): a dialog with the title (hint: never a student's name) and the
 * delivery as two large radio cards. The create key is kept while the dialog
 * is open, so a retried create never makes a second draft (§6.6).
 */
import '@css/panel/assessments.css';

import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';

import type { AssessmentDelivery, TeacherAssessmentRow } from '@/api/assessments';
import AssessmentStatusBadge from '@/components/assessment/AssessmentStatusBadge.vue';
import DeliveryChoice from '@/components/assessment/DeliveryChoice.vue';
import ConfirmDialog from '@/components/panel/ConfirmDialog.vue';
import FormField from '@/components/panel/FormField.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PaginationNav from '@/components/panel/PaginationNav.vue';
import { useAssessmentsApi } from '@/composables/useAssessmentsApi';
import { useDateFormat } from '@/composables/useDateFormat';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useRouteScope } from '@/composables/useRouteScope';
import { vScrollRegion } from '@/directives/scrollRegion';
import { useInstructorNav } from '@/composables/usePanelNav';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { fieldErrorsOf } from '@/utils/apiErrors';
import { assessmentErrorMessage, participationOf } from '@/utils/assessments';
import { newSubmissionKey } from '@/utils/guardians';
import { localDateInstant } from '@/utils/learning';

const { t } = useI18n();
const { formatDate } = useDateFormat();
const { formatInteger } = useLocaleFormat();
const route = useRoute();
const router = useRouter();
const api = useAssessmentsApi();

const instituteId = computed(() => String(route.params.instituteId));
const nav = useInstructorNav(instituteId);
const assignmentId = computed(() => String(route.params.assignmentId));
const page = computed(() => {
    const value = Number(route.query.page ?? 1);

    return Number.isInteger(value) && value > 0 ? value : 1;
});

const creating = ref(false);
const busy = ref(false);
const dialogError = ref('');
const errors = ref<Record<string, string>>({});
const draftTitle = ref('');
const draftDelivery = ref<AssessmentDelivery>('in_app');
let createKey = '';

const { data, loading, error, run } = useLoader(
    (signal) => api.list(instituteId.value, assignmentId.value, { page: page.value }, signal),
    {
        scope: useRouteScope('instituteId', 'assignmentId'),
        reset: () => {
            creating.value = false;
        },
    },
);

function day(date: string | null): string {
    return date ? formatDate(localDateInstant(date)) : '';
}

function dates(row: TeacherAssessmentRow): string {
    return row.opens_on && row.closes_on
        ? t('assessments.list.dates', { start: day(row.opens_on), end: day(row.closes_on) })
        : t('assessments.list.noDates');
}

/** Participation of the check's own delivery, statuses with children only. */
function participation(row: TeacherAssessmentRow): string[] {
    return participationOf(row.delivery, row.participation).map((entry) =>
        t('assessments.list.participationLine', {
            status: t(`assessments.childStatus.${entry.status}`),
            count: formatInteger(entry.count),
        }),
    );
}

function openCreate(): void {
    draftTitle.value = '';
    draftDelivery.value = 'in_app';
    errors.value = {};
    dialogError.value = '';
    createKey = newSubmissionKey();
    creating.value = true;
}

async function create(): Promise<void> {
    if (busy.value) {
        return;
    }

    busy.value = true;
    dialogError.value = '';
    errors.value = {};

    try {
        const assessment = await api.create(instituteId.value, assignmentId.value, {
            create_key: createKey,
            title: draftTitle.value.trim(),
            delivery: draftDelivery.value,
        });
        creating.value = false;
        await router.push({
            name: 'instructor-assessment',
            params: { instituteId: instituteId.value, assignmentId: assignmentId.value, assessmentId: assessment.id },
        });
    } catch (failure) {
        errors.value = fieldErrorsOf(failure);
        dialogError.value = Object.values(errors.value)[0] ?? assessmentErrorMessage(failure, t);
    } finally {
        busy.value = false;
    }
}

function go(next: number): void {
    void router.replace({ query: { ...route.query, page: String(next) } });
}

/**
 * A refused title is the teacher's to fix: once the title is edited, its error (the field's and the banner's,
 * which repeats it) is cleared, so the dialog never shows a refusal next to a title that was not checked yet.
 */
watch(draftTitle, () => {
    if (errors.value.title === undefined) {
        return;
    }

    const { title, ...rest } = errors.value;
    errors.value = rest;

    if (dialogError.value === title) {
        dialogError.value = Object.values(rest)[0] ?? '';
    }
});

watch(page, run);
onMounted(run);
</script>

<template>
    <PanelLayout :nav="nav" :title="t('assessments.list.title')" :lede="t('assessments.list.lede')">
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'instructor-classes', params: { instituteId } }">{{
                t('assessments.list.back')
            }}</RouterLink>
        </template>

        <template #actions>
            <button type="button" class="btn btn--brand" data-testid="assessment-create" @click="openCreate">
                {{ t('assessments.list.create') }}
            </button>
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="data">
                <p v-if="data.data.length === 0" class="p-empty" data-testid="assessments-empty">
                    {{ t('assessments.list.empty') }}
                </p>
                <template v-else>
                    <div v-scroll-region class="data-table-wrap">
                        <table class="data-table data-table--cards">
                            <caption class="sr-only">
                                {{
                                    t('assessments.list.title')
                                }}
                            </caption>
                            <thead>
                                <tr>
                                    <th scope="col">{{ t('assessments.list.columns.title') }}</th>
                                    <th scope="col">{{ t('assessments.list.columns.delivery') }}</th>
                                    <th scope="col">{{ t('assessments.list.columns.phase') }}</th>
                                    <th scope="col">{{ t('assessments.list.columns.dates') }}</th>
                                    <th scope="col">{{ t('assessments.list.columns.participation') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="row in data.data" :key="row.id" data-testid="assessment-row">
                                    <th scope="row">
                                        <RouterLink
                                            :to="{
                                                name: 'instructor-assessment',
                                                params: { instituteId, assignmentId, assessmentId: row.id },
                                            }"
                                            >{{ row.title }}</RouterLink
                                        >
                                        <span class="data-table__meta">{{
                                            t('assessments.list.items', { count: formatInteger(row.item_count) })
                                        }}</span>
                                    </th>
                                    <td :data-label="t('assessments.list.columns.delivery')">
                                        {{ t(`assessments.delivery.${row.delivery}`) }}
                                    </td>
                                    <td :data-label="t('assessments.list.columns.phase')">
                                        <AssessmentStatusBadge :phase="row.phase" />
                                    </td>
                                    <td :data-label="t('assessments.list.columns.dates')">{{ dates(row) }}</td>
                                    <td :data-label="t('assessments.list.columns.participation')">
                                        <ul class="participation-list" data-testid="assessment-participation">
                                            <li v-for="line in participation(row)" :key="line">{{ line }}</li>
                                        </ul>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <PaginationNav v-if="data.meta.last_page > 1" :meta="data.meta" @page="go" />
                </template>
            </template>
        </LoadState>

        <ConfirmDialog
            :open="creating"
            :title="t('assessments.create.title')"
            :confirm-label="t('assessments.create.submit')"
            :busy="busy"
            :error="dialogError"
            @close="creating = false"
            @confirm="create"
        >
            <FormField
                v-slot="{ id, describedBy, invalid }"
                :label="t('assessments.create.titleLabel')"
                :hint="t('assessments.builder.titleHint')"
                :error="errors.title"
            >
                <input
                    :id="id"
                    v-model="draftTitle"
                    class="p-field__control"
                    name="title"
                    maxlength="80"
                    required
                    autocomplete="off"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid ? 'true' : undefined"
                    data-testid="assessment-title"
                />
            </FormField>
            <DeliveryChoice v-model="draftDelivery" :legend="t('assessments.create.deliveryLegend')" />
        </ConfirmDialog>
    </PanelLayout>
</template>
