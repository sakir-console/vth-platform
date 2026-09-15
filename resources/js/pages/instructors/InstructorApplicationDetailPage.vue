<script setup lang="ts">
/**
 * One of the signed-in person's instructor applications: status, the
 * institute's visible messages, resubmission and withdrawal. Internal review
 * notes never reach this page.
 */
import { computed, onMounted, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';

import ConfirmDialog from '@/components/panel/ConfirmDialog.vue';
import FormField from '@/components/panel/FormField.vue';
import HistoryTimeline from '@/components/panel/HistoryTimeline.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import StatusBadge from '@/components/panel/StatusBadge.vue';
import { useDateFormat } from '@/composables/useDateFormat';
import { useInstructorApi } from '@/composables/useInstructorApi';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { errorMessageOf, fieldErrorsOf } from '@/utils/apiErrors';
import { localizedName } from '@/utils/institutes';
import { instituteLocation } from '@/utils/instructors';

const MIN_LENGTH = 10;

const { t, locale } = useI18n();
const { formatDateTime } = useDateFormat();
const { formatNumber } = useLocaleFormat();
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const api = useInstructorApi();

const id = computed(() => String(route.params.applicationId));
const {
    data: application,
    loading,
    error,
    run,
    sameScope,
} = useLoader((signal) => api.getApplication(id.value, signal), {
    scope: useRouteScope('applicationId'),
    reset: () => {
        responseNote.value = '';
        declaration.value = false;
        resubmitErrors.value = {};
        resubmitAlert.value = '';
        withdrawOpen.value = false;
        withdrawReason.value = '';
        withdrawError.value = '';
    },
});

const responseNote = ref('');
const designation = ref('');
const declaration = ref(false);
const resubmitting = ref(false);
const resubmitErrors = ref<Record<string, string>>({});
const resubmitAlert = ref('');
const declarationErrorId = useId();

const withdrawOpen = ref(false);
const withdrawReason = ref('');
const withdrawing = ref(false);
const withdrawError = ref('');

const name = computed(() =>
    application.value === null
        ? ''
        : localizedName(locale.value, application.value.institute.name, application.value.institute.name_en),
);

watch(application, (value) => {
    designation.value = value?.designation ?? '';
});

async function resubmit(): Promise<void> {
    const stillCurrent = sameScope();
    const current = application.value;

    if (current === null) {
        return;
    }

    const local: Record<string, string> = {};

    if (responseNote.value.trim().length < MIN_LENGTH) {
        local.response_note = t('instructors.detail.tooShort', { min: formatNumber(MIN_LENGTH) });
    }

    if (!declaration.value) {
        local.declaration_accepted = t('instructors.form.declarationRequired');
    }

    resubmitErrors.value = local;
    resubmitAlert.value = '';

    if (Object.keys(local).length > 0) {
        return;
    }

    resubmitting.value = true;

    try {
        const updated = await api.resubmit(
            current.id,
            current.version,
            responseNote.value.trim(),
            designation.value.trim() || null,
        );
        if (!stillCurrent()) {
            return;
        }
        application.value = updated;
        responseNote.value = '';
        declaration.value = false;
    } catch (failure) {
        if (!stillCurrent()) {
            return;
        }
        resubmitErrors.value = fieldErrorsOf(failure);
        resubmitAlert.value = errorMessageOf(failure, t);
    } finally {
        resubmitting.value = false;
    }
}

function openWithdraw(): void {
    withdrawReason.value = '';
    withdrawError.value = '';
    withdrawOpen.value = true;
}

async function withdraw(): Promise<void> {
    const stillCurrent = sameScope();
    if (application.value === null) {
        return;
    }

    withdrawing.value = true;
    withdrawError.value = '';

    try {
        const updated = await api.withdraw(
            application.value.id,
            application.value.version,
            withdrawReason.value.trim() || null,
        );
        if (!stillCurrent()) {
            return;
        }
        application.value = updated;
        withdrawOpen.value = false;
        await auth.bootstrap(true);
    } catch (failure) {
        if (!stillCurrent()) {
            return;
        }
        withdrawError.value = errorMessageOf(failure, t);
    } finally {
        withdrawing.value = false;
    }
}

async function openWorkspace(instituteId: string): Promise<void> {
    // Access may have changed since /me was read; the workspace API authorises again.
    await auth.bootstrap(true);
    await router.push({ name: 'instructor-workspace', params: { instituteId } });
}

onMounted(run);
</script>

<template>
    <PanelLayout :title="t('instructors.detail.title')">
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'instructor-applications' }">{{
                t('instructors.detail.back')
            }}</RouterLink>
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="application">
                <section class="panel-card" aria-labelledby="instructor-application-status">
                    <h2 id="instructor-application-status" class="panel-card__title">{{ name }}</h2>
                    <p><StatusBadge kind="instructorApplication" :status="application.status" /></p>
                    <p>{{ t(`instructors.detail.explain.${application.status}`) }}</p>
                    <p v-if="application.last_submitted_at" class="p-note">
                        {{ t('instructors.detail.submitted') }}: {{ formatDateTime(application.last_submitted_at) }}
                    </p>

                    <PanelAlert
                        v-if="application.feedback"
                        :tone="application.status === 'more_information_required' ? 'warning' : 'info'"
                        :title="t('instructors.detail.feedbackHeading')"
                        :message="application.feedback.note"
                    />
                    <PanelAlert v-if="application.paused" tone="warning" :message="t('features.paused.applicant')" />

                    <div class="p-actions">
                        <button
                            v-if="application.status === 'approved'"
                            type="button"
                            class="btn btn--brand"
                            @click="openWorkspace(application.institute.id)"
                        >
                            {{ t('instructors.detail.openWorkspace') }}
                        </button>
                        <button
                            v-if="application.allowed_actions.withdraw"
                            type="button"
                            class="btn btn--ghost"
                            @click="openWithdraw"
                        >
                            {{ t('instructors.detail.withdraw') }}
                        </button>
                    </div>
                </section>

                <section class="panel-card" aria-labelledby="instructor-application-details">
                    <h2 id="instructor-application-details" class="panel-card__title">
                        {{ t('instructors.detail.detailsHeading') }}
                    </h2>
                    <dl class="p-facts">
                        <div>
                            <dt>{{ t('instructors.workspace.location') }}</dt>
                            <dd>{{ instituteLocation(application.institute, t) }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('instructors.workspace.type') }}</dt>
                            <dd>{{ t(`panel.instituteTypes.${application.institute.type}`) }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('instructors.form.designation') }}</dt>
                            <dd>{{ application.designation ?? t('panel.common.notProvided') }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('instructors.form.message') }}</dt>
                            <dd>{{ application.applicant_message ?? t('panel.common.notProvided') }}</dd>
                        </div>
                    </dl>
                </section>

                <section
                    v-if="application.allowed_actions.resubmit"
                    class="panel-card"
                    aria-labelledby="instructor-application-resubmit"
                >
                    <h2 id="instructor-application-resubmit" class="panel-card__title">
                        {{ t('instructors.detail.resubmitHeading') }}
                    </h2>
                    <PanelAlert v-if="resubmitAlert" :message="resubmitAlert" />
                    <form class="p-form" novalidate @submit.prevent="resubmit">
                        <FormField
                            v-slot="{ id: noteId, describedBy, invalid }"
                            :label="t('instructors.detail.responseNote')"
                            :hint="t('instructors.detail.responseNoteHint', { min: formatNumber(MIN_LENGTH) })"
                            :error="resubmitErrors.response_note"
                        >
                            <textarea
                                :id="noteId"
                                v-model="responseNote"
                                class="p-field__control"
                                name="response_note"
                                maxlength="2000"
                                required
                                :aria-describedby="describedBy"
                                :aria-invalid="invalid ? 'true' : undefined"
                            ></textarea>
                        </FormField>
                        <FormField
                            v-slot="{ id: designationId, describedBy, invalid }"
                            :label="t('instructors.form.designation')"
                            :error="resubmitErrors.designation"
                            optional
                        >
                            <input
                                :id="designationId"
                                v-model="designation"
                                class="p-field__control"
                                type="text"
                                name="designation"
                                maxlength="120"
                                :aria-describedby="describedBy"
                                :aria-invalid="invalid ? 'true' : undefined"
                            />
                        </FormField>
                        <div class="p-field" :class="{ 'is-invalid': resubmitErrors.declaration_accepted }">
                            <label class="p-check">
                                <input
                                    v-model="declaration"
                                    type="checkbox"
                                    name="declaration_accepted"
                                    :aria-invalid="resubmitErrors.declaration_accepted ? 'true' : undefined"
                                    :aria-describedby="declarationErrorId"
                                />
                                <span>{{ t('instructors.form.declaration') }}</span>
                            </label>
                            <span :id="declarationErrorId" class="p-field__error">{{
                                resubmitErrors.declaration_accepted
                            }}</span>
                        </div>
                        <div class="p-actions">
                            <button
                                type="submit"
                                class="btn btn--brand"
                                :disabled="resubmitting"
                                :aria-busy="resubmitting ? 'true' : undefined"
                            >
                                {{
                                    resubmitting
                                        ? t('instructors.detail.resubmitting')
                                        : t('instructors.detail.resubmit')
                                }}
                            </button>
                        </div>
                    </form>
                </section>

                <section class="panel-card" aria-labelledby="instructor-application-history">
                    <h2 id="instructor-application-history" class="panel-card__title">
                        {{ t('instructors.detail.historyHeading') }}
                    </h2>
                    <HistoryTimeline :entries="application.history" kind="instructorApplication" />
                </section>

                <ConfirmDialog
                    :open="withdrawOpen"
                    :title="t('instructors.detail.withdrawTitle')"
                    :text="t('instructors.detail.withdrawText')"
                    :confirm-label="t('instructors.detail.withdrawConfirm')"
                    :busy="withdrawing"
                    :error="withdrawError"
                    danger
                    @close="withdrawOpen = false"
                    @confirm="withdraw"
                >
                    <FormField
                        v-slot="{ id: reasonId, describedBy }"
                        :label="t('instructors.detail.withdrawReason')"
                        optional
                    >
                        <textarea
                            :id="reasonId"
                            v-model="withdrawReason"
                            class="p-field__control"
                            name="reason"
                            maxlength="1000"
                            :aria-describedby="describedBy"
                        ></textarea>
                    </FormField>
                </ConfirmDialog>
            </template>
        </LoadState>
    </PanelLayout>
</template>
