<script setup lang="ts">
/**
 * One class check (T7, §9.3). While it is a draft: the builder — title,
 * delivery, dates (Bengali digits accepted), the question bank, the ordered
 * questions and the problems — with Save (T8), Publish (T9, confirmed) and
 * Cancel (T11, confirmed). After publishing: the read-only questions, the
 * phase and participation, and, as `allowed_actions` permits, Close (T10,
 * confirmed), Cancel, the results, "নম্বর তুলুন" and the two prints. Every
 * write pins the check's `version`; a check another teacher of the class
 * changed meanwhile is reloaded with an explanation.
 */
import '@css/panel/assessments.css';

import { computed, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { onBeforeRouteLeave, RouterLink, useRoute } from 'vue-router';

import type { AssessmentDelivery, AssessmentProblem, BankQuestion, TeacherAssessment } from '@/api/assessments';
import AssessmentItemList from '@/components/assessment/AssessmentItemList.vue';
import AssessmentProblems from '@/components/assessment/AssessmentProblems.vue';
import AssessmentStatusBadge from '@/components/assessment/AssessmentStatusBadge.vue';
import DeliveryChoice from '@/components/assessment/DeliveryChoice.vue';
import QuestionPicker from '@/components/assessment/QuestionPicker.vue';
import ConfirmDialog from '@/components/panel/ConfirmDialog.vue';
import FormField from '@/components/panel/FormField.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useAssessmentsApi } from '@/composables/useAssessmentsApi';
import { useDateFormat } from '@/composables/useDateFormat';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useInstructorNav } from '@/composables/usePanelNav';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { fieldErrorsOf } from '@/utils/apiErrors';
import {
    assessmentErrorMessage,
    type DraftItem,
    draftItemOf,
    isStaleAssessmentWrite,
    participationOf,
    problemsOf,
} from '@/utils/assessments';
import { toLatinDigits } from '@/utils/digits';
import { localDateInstant } from '@/utils/learning';

const MAX_ITEMS = 20;

type Action = 'publish' | 'close' | 'cancel';

const { t } = useI18n();
const { formatDate } = useDateFormat();
const { formatInteger, formatDigits } = useLocaleFormat();
const route = useRoute();
const api = useAssessmentsApi();

const instituteId = computed(() => String(route.params.instituteId));
const nav = useInstructorNav(instituteId);
const assignmentId = computed(() => String(route.params.assignmentId));
const assessmentId = computed(() => String(route.params.assessmentId));

const title = ref('');
const delivery = ref<AssessmentDelivery>('in_app');
const opensOn = ref('');
const closesOn = ref('');
const items = ref<DraftItem[]>([]);
const baseline = ref('');
const busy = ref(false);
const notice = ref('');
const failure = ref('');
const fieldErrors = ref<Record<string, string>>({});
const publishProblems = ref<AssessmentProblem[] | null>(null);
const confirming = ref<Action | null>(null);
/** The version the form was last filled from: a reload of the same version keeps the teacher's edits. */
const adoptedVersion = ref<number | null>(null);

const { data, loading, error, run } = useLoader(
    (signal) => api.show(instituteId.value, assignmentId.value, assessmentId.value, signal),
    {
        scope: useRouteScope('instituteId', 'assignmentId', 'assessmentId'),
        reset: () => {
            notice.value = '';
            failure.value = '';
            confirming.value = null;
            // Another check: fill the form from it even when it has the same version number.
            adoptedVersion.value = null;
        },
    },
);

const fingerprint = () =>
    JSON.stringify({
        title: title.value,
        delivery: delivery.value,
        opensOn: opensOn.value,
        closesOn: closesOn.value,
        items: items.value.map((item) => item.question.question_id),
    });

/** Show the check as the server sent it and forget local edits. */
function adopt(assessment: TeacherAssessment): void {
    data.value = assessment;
    title.value = assessment.title;
    delivery.value = assessment.delivery;
    opensOn.value = assessment.opens_on ? formatDigits(assessment.opens_on) : '';
    closesOn.value = assessment.closes_on ? formatDigits(assessment.closes_on) : '';
    items.value = assessment.items.map(draftItemOf);
    fieldErrors.value = {};
    publishProblems.value = null;
    baseline.value = fingerprint();
}

watch(data, (value) => {
    if (value !== null && value.version !== adoptedVersion.value) {
        adoptedVersion.value = value.version;
        adopt(value);
    }
});

const isDraft = computed(() => data.value?.status === 'draft');
const dirty = computed(() => isDraft.value && baseline.value !== '' && fingerprint() !== baseline.value);
const chosenLineages = computed(() => items.value.map((item) => item.question.lineage_id));
const problems = computed(() => publishProblems.value ?? data.value?.problems ?? []);
const actions = computed(() => data.value?.allowed_actions);
const participation = computed(() =>
    data.value ? participationOf(data.value.delivery, data.value.participation, true) : [],
);

/** Messages the server gave for single questions (`question_ids.N`) or the list as a whole. */
const itemErrors = computed(() =>
    Object.entries(fieldErrors.value)
        .filter(([key]) => key.startsWith('question_ids'))
        .map(([, message]) => message),
);

const pageTitle = computed(() => data.value?.title ?? t('assessments.list.title'));

function date(value: string): string | null {
    const text = toLatinDigits(value.trim());

    return text === '' ? null : text;
}

function day(value: string | null): string {
    return value ? formatDate(localDateInstant(value)) : t('assessments.list.noDates');
}

function add(question: BankQuestion): void {
    if (items.value.length >= MAX_ITEMS || chosenLineages.value.includes(question.lineage_id)) {
        return;
    }

    items.value = [...items.value, { question, outdated: false, current_question_id: null, voided: false }];
}

async function write(action: () => Promise<TeacherAssessment>, done: string): Promise<boolean> {
    busy.value = true;
    notice.value = '';
    failure.value = '';
    fieldErrors.value = {};

    try {
        const next = await action();
        adoptedVersion.value = next.version;
        adopt(next);
        notice.value = done;

        return true;
    } catch (caught) {
        const problemsFromServer = problemsOf(caught);

        if (problemsFromServer.length > 0) {
            publishProblems.value = problemsFromServer;
        }

        fieldErrors.value = fieldErrorsOf(caught);
        failure.value =
            Object.keys(fieldErrors.value).length > 0
                ? t('panel.errors.validation')
                : assessmentErrorMessage(caught, t);

        if (isStaleAssessmentWrite(caught)) {
            adoptedVersion.value = null;
            await run();
        }

        return false;
    } finally {
        busy.value = false;
    }
}

function save(questionIds = items.value.map((item) => item.question.question_id)): Promise<boolean> {
    const current = data.value;

    if (current === null) {
        return Promise.resolve(false);
    }

    return write(
        () =>
            api.save(instituteId.value, assignmentId.value, assessmentId.value, {
                version: current.version,
                title: title.value.trim(),
                delivery: delivery.value,
                opens_on: date(opensOn.value),
                closes_on: date(closesOn.value),
                question_ids: questionIds,
            }),
        t('assessments.builder.saved'),
    );
}

/** "নতুন সংস্করণ নিন": the same lineage's current question replaces the item, and the draft is saved. */
function replace(index: number): void {
    const current = items.value[index]?.current_question_id;

    if (!current) {
        return;
    }

    void save(items.value.map((item, position) => (position === index ? current : item.question.question_id)));
}

function ask(action: Action): void {
    if (action === 'publish' && dirty.value) {
        failure.value = t('assessments.builder.publishSaveFirst');

        return;
    }

    confirming.value = action;
}

async function confirm(): Promise<void> {
    const action = confirming.value;
    const current = data.value;

    if (action === null || current === null) {
        return;
    }

    const input = { version: current.version };
    const calls: Record<Action, [() => Promise<TeacherAssessment>, string]> = {
        publish: [
            () => api.publish(instituteId.value, assignmentId.value, assessmentId.value, input),
            t('assessments.builder.published'),
        ],
        close: [
            () => api.close(instituteId.value, assignmentId.value, assessmentId.value, input),
            t('assessments.builder.closed'),
        ],
        cancel: [
            () => api.cancel(instituteId.value, assignmentId.value, assessmentId.value, input),
            t('assessments.builder.cancelled'),
        ],
    };
    const [call, done] = calls[action];

    await write(call, done);
    // Success and refusal alike close the dialog; the page shows the outcome.
    confirming.value = null;
}

const dialog = computed(() => {
    switch (confirming.value) {
        case 'publish':
            return {
                title: t('assessments.builder.publishTitle'),
                text: t('assessments.builder.publishConfirm'),
                label: t('assessments.builder.publish'),
                danger: false,
            };
        case 'close':
            return {
                title: t('assessments.builder.closeTitle'),
                text: t('assessments.builder.closeConfirm'),
                label: t('assessments.builder.close'),
                danger: true,
            };
        case 'cancel':
            return {
                title: t('assessments.builder.cancelTitle'),
                text: t('assessments.builder.cancelConfirm'),
                label: t('assessments.builder.cancel'),
                danger: true,
            };
        default:
            return null;
    }
});

function onBeforeUnload(event: BeforeUnloadEvent): void {
    if (dirty.value) {
        event.preventDefault();
        event.returnValue = '';
    }
}

onBeforeRouteLeave(() => (dirty.value ? window.confirm(t('assessments.builder.leaveUnsaved')) : true));
onMounted(() => {
    window.addEventListener('beforeunload', onBeforeUnload);
    void run();
});
onBeforeUnmount(() => window.removeEventListener('beforeunload', onBeforeUnload));
</script>

<template>
    <PanelLayout :nav="nav" :title="pageTitle">
        <template #back>
            <RouterLink
                class="panel-back"
                :to="{ name: 'instructor-assessments', params: { instituteId, assignmentId } }"
                >{{ t('assessments.builder.back') }}</RouterLink
            >
        </template>

        <PanelAlert v-if="notice" tone="success" :message="notice" />
        <PanelAlert v-if="failure" :message="failure" data-testid="assessment-error" />

        <LoadState :loading="loading && data === null" :error="data === null ? error : null" @retry="run">
            <div v-if="data" class="check-page">
                <!-- Draft: the builder. -->
                <template v-if="isDraft">
                    <section class="panel-card check-section" aria-labelledby="builder-details">
                        <h2 id="builder-details" class="check-section__title">
                            {{ t('assessments.builder.details') }}
                        </h2>
                        <FormField
                            v-slot="{ id, describedBy, invalid }"
                            :label="t('assessments.builder.titleLabel')"
                            :hint="t('assessments.builder.titleHint')"
                            :error="fieldErrors.title"
                        >
                            <input
                                :id="id"
                                v-model="title"
                                class="p-field__control"
                                name="title"
                                maxlength="80"
                                autocomplete="off"
                                :aria-describedby="describedBy"
                                :aria-invalid="invalid ? 'true' : undefined"
                                data-testid="builder-title"
                            />
                        </FormField>
                        <DeliveryChoice v-model="delivery" :legend="t('assessments.builder.deliveryLegend')" />
                        <div class="check-dates">
                            <FormField
                                v-slot="{ id, describedBy, invalid }"
                                :label="t('assessments.builder.opensOn')"
                                :hint="t('assessments.builder.datesHint')"
                                :error="fieldErrors.opens_on"
                            >
                                <input
                                    :id="id"
                                    v-model="opensOn"
                                    class="p-field__control"
                                    name="opens_on"
                                    inputmode="numeric"
                                    autocomplete="off"
                                    maxlength="10"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid ? 'true' : undefined"
                                    data-testid="builder-opens-on"
                                />
                            </FormField>
                            <FormField
                                v-slot="{ id, describedBy, invalid }"
                                :label="t('assessments.builder.closesOn')"
                                :error="fieldErrors.closes_on"
                            >
                                <input
                                    :id="id"
                                    v-model="closesOn"
                                    class="p-field__control"
                                    name="closes_on"
                                    inputmode="numeric"
                                    autocomplete="off"
                                    maxlength="10"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid ? 'true' : undefined"
                                    data-testid="builder-closes-on"
                                />
                            </FormField>
                        </div>
                    </section>

                    <section class="check-section" aria-labelledby="builder-items">
                        <h2 id="builder-items" class="check-section__title">
                            {{
                                t('assessments.builder.items', {
                                    count: formatInteger(items.length),
                                    max: formatInteger(MAX_ITEMS),
                                })
                            }}
                        </h2>
                        <AssessmentProblems :problems="problems" />
                        <ul v-if="itemErrors.length > 0" class="p-note" data-testid="item-errors">
                            <li v-for="message in itemErrors" :key="message">{{ message }}</li>
                        </ul>
                        <AssessmentItemList v-model:items="items" @replace="replace" />
                        <p v-if="dirty" class="p-note" role="status">{{ t('assessments.builder.unsaved') }}</p>
                        <div class="check-actions">
                            <button
                                type="button"
                                class="btn btn--brand"
                                :disabled="busy || !actions?.save"
                                data-testid="builder-save"
                                @click="save()"
                            >
                                {{ t('assessments.builder.save') }}
                            </button>
                            <button
                                type="button"
                                class="btn btn--ghost"
                                :disabled="busy || !actions?.publish"
                                data-testid="builder-publish"
                                @click="ask('publish')"
                            >
                                {{ t('assessments.builder.publish') }}
                            </button>
                            <button
                                v-if="actions?.cancel"
                                type="button"
                                class="btn btn--ghost"
                                :disabled="busy"
                                data-testid="builder-cancel"
                                @click="ask('cancel')"
                            >
                                {{ t('assessments.builder.cancel') }}
                            </button>
                            <template v-if="actions?.print && delivery === 'paper'">
                                <RouterLink
                                    class="btn btn--ghost"
                                    :to="{
                                        name: 'instructor-assessment-print',
                                        params: { instituteId, assignmentId, assessmentId, copy: 'questions' },
                                    }"
                                    >{{ t('assessments.builder.printQuestions') }}</RouterLink
                                >
                            </template>
                        </div>
                    </section>

                    <QuestionPicker
                        :institute-id="instituteId"
                        :assignment-id="assignmentId"
                        :delivery="delivery"
                        :chosen="chosenLineages"
                        :full="items.length >= MAX_ITEMS"
                        :max="MAX_ITEMS"
                        @add="add"
                    />
                </template>

                <!-- Published, closed or cancelled: the overview. -->
                <template v-else>
                    <section class="panel-card check-section" aria-labelledby="check-overview">
                        <h2 id="check-overview" class="check-section__title">
                            {{ t('assessments.builder.overview') }}
                        </h2>
                        <dl class="p-facts">
                            <div>
                                <dt>{{ t('assessments.list.columns.phase') }}</dt>
                                <dd><AssessmentStatusBadge :phase="data.phase" /></dd>
                            </div>
                            <div>
                                <dt>{{ t('assessments.list.columns.delivery') }}</dt>
                                <dd>{{ t(`assessments.delivery.${data.delivery}`) }}</dd>
                            </div>
                            <div>
                                <dt>{{ t('assessments.builder.dates') }}</dt>
                                <dd>
                                    {{
                                        data.opens_on && data.closes_on
                                            ? t('assessments.list.dates', {
                                                  start: day(data.opens_on),
                                                  end: day(data.closes_on),
                                              })
                                            : t('assessments.list.noDates')
                                    }}
                                </dd>
                            </div>
                            <div v-if="data.created_by.display_name">
                                <dt>{{ t('assessments.builder.createdBy') }}</dt>
                                <dd>{{ data.created_by.display_name }}</dd>
                            </div>
                        </dl>
                        <h3 class="check-section__title">{{ t('assessments.builder.participation') }}</h3>
                        <ul class="participation-list" data-testid="check-participation">
                            <li v-for="entry in participation" :key="entry.status">
                                {{
                                    t('assessments.list.participationLine', {
                                        status: t(`assessments.childStatus.${entry.status}`),
                                        count: formatInteger(entry.count),
                                    })
                                }}
                            </li>
                        </ul>
                        <div class="check-actions">
                            <RouterLink
                                v-if="actions?.results"
                                class="btn btn--brand"
                                :to="{
                                    name: 'instructor-assessment-results',
                                    params: { instituteId, assignmentId, assessmentId },
                                }"
                                data-testid="check-results"
                                >{{ t('assessments.builder.results') }}</RouterLink
                            >
                            <RouterLink
                                v-if="actions?.enter_marks && data.delivery === 'paper'"
                                class="btn btn--brand"
                                :to="{
                                    name: 'instructor-assessment-marks',
                                    params: { instituteId, assignmentId, assessmentId },
                                }"
                                data-testid="check-marks"
                                >{{ t('assessments.builder.enterMarks') }}</RouterLink
                            >
                            <template v-if="actions?.print && data.delivery === 'paper'">
                                <RouterLink
                                    class="btn btn--ghost"
                                    :to="{
                                        name: 'instructor-assessment-print',
                                        params: { instituteId, assignmentId, assessmentId, copy: 'questions' },
                                    }"
                                    data-testid="check-print-questions"
                                    >{{ t('assessments.builder.printQuestions') }}</RouterLink
                                >
                                <RouterLink
                                    class="btn btn--ghost"
                                    :to="{
                                        name: 'instructor-assessment-print',
                                        params: { instituteId, assignmentId, assessmentId, copy: 'key' },
                                    }"
                                    data-testid="check-print-key"
                                    >{{ t('assessments.builder.printKey') }}</RouterLink
                                >
                            </template>
                            <button
                                v-if="actions?.close"
                                type="button"
                                class="btn btn--ghost"
                                :disabled="busy"
                                data-testid="check-close"
                                @click="ask('close')"
                            >
                                {{ t('assessments.builder.close') }}
                            </button>
                            <button
                                v-if="actions?.cancel"
                                type="button"
                                class="btn btn--ghost"
                                :disabled="busy"
                                data-testid="check-cancel"
                                @click="ask('cancel')"
                            >
                                {{ t('assessments.builder.cancel') }}
                            </button>
                        </div>
                    </section>

                    <section class="check-section" aria-labelledby="check-items">
                        <h2 id="check-items" class="check-section__title">
                            {{
                                t('assessments.builder.items', {
                                    count: formatInteger(items.length),
                                    max: formatInteger(MAX_ITEMS),
                                })
                            }}
                        </h2>
                        <p class="p-note">{{ t('assessments.builder.readOnly') }}</p>
                        <AssessmentItemList :items="items" :editable="false" />
                    </section>
                </template>
            </div>
        </LoadState>

        <ConfirmDialog
            :open="dialog !== null"
            :title="dialog?.title ?? ''"
            :text="dialog?.text ?? ''"
            :confirm-label="dialog?.label ?? ''"
            :danger="dialog?.danger ?? false"
            :busy="busy"
            @close="confirming = null"
            @confirm="confirm"
        />
    </PanelLayout>
</template>
