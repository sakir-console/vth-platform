<script setup lang="ts">
/**
 * One of the guardian's enrolment applications: status, the institute's
 * visible messages, resubmission and withdrawal. After approval, and only
 * while the guardian's link is verified, it shows the child's username and
 * lets the guardian set the child's first password once. Passwords stay in
 * this page's fields and are cleared after every attempt.
 */
import { computed, onMounted, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';

import { ApiError } from '@/api';
import ConfirmDialog from '@/components/panel/ConfirmDialog.vue';
import FormField from '@/components/panel/FormField.vue';
import HistoryTimeline from '@/components/panel/HistoryTimeline.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import StatusBadge from '@/components/panel/StatusBadge.vue';
import { useDateFormat } from '@/composables/useDateFormat';
import { useGuardianApi } from '@/composables/useGuardianApi';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useGuardianNav } from '@/composables/usePanelNav';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { errorMessageOf, fieldErrorsOf } from '@/utils/apiErrors';
import { localizedName } from '@/utils/institutes';

const MIN_LENGTH = 10;

const { t, locale } = useI18n();
const { formatDateTime } = useDateFormat();
const { formatNumber } = useLocaleFormat();
const route = useRoute();
const auth = useAuthStore();
const api = useGuardianApi();
const nav = useGuardianNav();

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
        passwords.value = { current: '', password: '', confirmation: '' };
        passwordErrors.value = {};
        passwordAlert.value = '';
        passwordSetFor.value = '';
        responseNote.value = '';
        declaration.value = false;
        resubmitErrors.value = {};
        resubmitAlert.value = '';
        withdrawOpen.value = false;
        withdrawReason.value = '';
        withdrawError.value = '';
    },
});

const passwords = ref({ current: '', password: '', confirmation: '' });
const passwordErrors = ref<Record<string, string>>({});
const passwordAlert = ref('');
const passwordSetFor = ref('');
const settingPassword = ref(false);

const responseNote = ref('');
const childName = ref('');
const declaration = ref(false);
const resubmitting = ref(false);
const resubmitErrors = ref<Record<string, string>>({});
const resubmitAlert = ref('');
const declarationErrorId = useId();

const withdrawOpen = ref(false);
const withdrawReason = ref('');
const withdrawing = ref(false);
const withdrawError = ref('');

watch(application, (value) => {
    childName.value = value?.student_display_name ?? '';
});

async function setPassword(): Promise<void> {
    const stillCurrent = sameScope();
    const current = application.value;

    if (current === null) {
        return;
    }

    const local: Record<string, string> = {};

    if (passwords.value.current === '') {
        local.current_password = t('guardians.application.required');
    }

    if (passwords.value.password === '') {
        local.password = t('guardians.application.required');
    } else if (passwords.value.password !== passwords.value.confirmation) {
        local.password_confirmation = t('guardians.application.passwordMismatch');
    }

    passwordErrors.value = local;
    passwordAlert.value = '';

    if (Object.keys(local).length > 0) {
        return;
    }

    settingPassword.value = true;

    try {
        const updated = await api.setStudentPassword(
            current.id,
            passwords.value.current,
            passwords.value.password,
            passwords.value.confirmation,
        );
        if (!stillCurrent()) {
            return;
        }
        application.value = updated;
        passwordSetFor.value = application.value.student?.username ?? '';
    } catch (failure) {
        if (!stillCurrent()) {
            return;
        }
        const fieldErrors = fieldErrorsOf(failure);

        if (failure instanceof ApiError && failure.code === 'auth.current_password_incorrect') {
            fieldErrors.current_password = errorMessageOf(failure, t);
        }

        passwordErrors.value = fieldErrors;
        passwordAlert.value = errorMessageOf(failure, t);
    } finally {
        passwords.value = { current: '', password: '', confirmation: '' };
        settingPassword.value = false;
    }
}

async function resubmit(): Promise<void> {
    const stillCurrent = sameScope();
    const current = application.value;

    if (current === null) {
        return;
    }

    const local: Record<string, string> = {};

    if (responseNote.value.trim().length < MIN_LENGTH) {
        local.response_note = t('guardians.application.tooShort', { min: formatNumber(MIN_LENGTH) });
    }

    if (childName.value.trim() === '') {
        local.student_display_name = t('guardians.enrol.nameRequired');
    }

    if (!declaration.value) {
        local.declaration_accepted = t('guardians.enrol.declarationRequired');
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
            childName.value.trim(),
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

onMounted(run);
</script>

<template>
    <PanelLayout :title="t('guardians.application.title')" :nav="nav" :nav-label="t('guardians.nav.overview')">
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'guardian' }">{{ t('guardians.application.back') }}</RouterLink>
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="application">
                <section class="panel-card" aria-labelledby="enrolment-status">
                    <h2 id="enrolment-status" class="panel-card__title">{{ application.student_display_name }}</h2>
                    <p><StatusBadge kind="studentApplication" :status="application.status" /></p>
                    <p>{{ t(`guardians.application.explain.${application.status}`) }}</p>
                    <p v-if="application.last_submitted_at" class="p-note">
                        {{ t('guardians.application.submitted') }}: {{ formatDateTime(application.last_submitted_at) }}
                    </p>

                    <PanelAlert
                        v-if="application.feedback"
                        :tone="application.status === 'more_information_required' ? 'warning' : 'info'"
                        :title="t('guardians.application.feedbackHeading')"
                        :message="application.feedback.note"
                    />
                    <PanelAlert v-if="application.paused" tone="warning" :message="t('features.paused.applicant')" />

                    <div v-if="application.allowed_actions.withdraw" class="p-actions">
                        <button type="button" class="btn btn--ghost" @click="openWithdraw">
                            {{ t('guardians.application.withdraw') }}
                        </button>
                    </div>
                </section>

                <section v-if="application.student" class="panel-card" aria-labelledby="enrolment-child-account">
                    <h2 id="enrolment-child-account" class="panel-card__title">
                        {{ t('guardians.application.childHeading') }}
                    </h2>
                    <PanelAlert
                        v-if="passwordSetFor"
                        tone="success"
                        :message="t('guardians.application.passwordSet', { username: passwordSetFor })"
                    />
                    <dl class="p-facts">
                        <div>
                            <dt>{{ t('guardians.application.username') }}</dt>
                            <dd>
                                <code dir="ltr" translate="no" data-testid="student-username">{{
                                    application.student.username
                                }}</code>
                                <span class="p-facts__meta">{{ t('guardians.application.usernameHint') }}</span>
                            </dd>
                        </div>
                        <div>
                            <dt>{{ t('guardians.application.credentials') }}</dt>
                            <dd>{{ t(`guardians.credentialsState.${application.student.credentials_state}`) }}</dd>
                        </div>
                    </dl>
                    <div class="p-actions">
                        <RouterLink
                            class="btn btn--ghost btn--sm"
                            :to="{ name: 'guardian-child', params: { studentId: application.student.id } }"
                            >{{ t('guardians.application.openChild') }}</RouterLink
                        >
                    </div>
                </section>

                <section
                    v-if="application.allowed_actions.set_student_password"
                    class="panel-card"
                    aria-labelledby="enrolment-child-password"
                >
                    <h2 id="enrolment-child-password" class="panel-card__title">
                        {{ t('guardians.application.passwordHeading') }}
                    </h2>
                    <p class="panel-card__lede">{{ t('guardians.application.passwordLede') }}</p>
                    <PanelAlert v-if="passwordAlert" :message="passwordAlert" />
                    <form class="p-form" novalidate @submit.prevent="setPassword">
                        <FormField
                            v-slot="{ id: fieldId, describedBy, invalid }"
                            :label="t('guardians.application.currentPassword')"
                            :hint="t('guardians.application.currentPasswordHint')"
                            :error="passwordErrors.current_password"
                        >
                            <input
                                :id="fieldId"
                                v-model="passwords.current"
                                class="p-field__control"
                                type="password"
                                name="current_password"
                                autocomplete="current-password"
                                maxlength="1024"
                                :aria-describedby="describedBy"
                                :aria-invalid="invalid ? 'true' : undefined"
                            />
                        </FormField>
                        <div class="p-form__grid">
                            <FormField
                                v-slot="{ id: fieldId, describedBy, invalid }"
                                :label="t('guardians.application.password')"
                                :hint="t('guardians.application.passwordHint')"
                                :error="passwordErrors.password"
                            >
                                <input
                                    :id="fieldId"
                                    v-model="passwords.password"
                                    class="p-field__control"
                                    type="password"
                                    name="password"
                                    autocomplete="new-password"
                                    maxlength="1024"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid ? 'true' : undefined"
                                />
                            </FormField>
                            <FormField
                                v-slot="{ id: fieldId, describedBy, invalid }"
                                :label="t('guardians.application.passwordConfirmation')"
                                :error="passwordErrors.password_confirmation"
                            >
                                <input
                                    :id="fieldId"
                                    v-model="passwords.confirmation"
                                    class="p-field__control"
                                    type="password"
                                    name="password_confirmation"
                                    autocomplete="new-password"
                                    maxlength="1024"
                                    :aria-describedby="describedBy"
                                    :aria-invalid="invalid ? 'true' : undefined"
                                />
                            </FormField>
                        </div>
                        <p class="p-note">{{ t('guardians.application.recoveryNote') }}</p>
                        <div class="p-actions">
                            <button
                                type="submit"
                                class="btn btn--brand"
                                :disabled="settingPassword"
                                :aria-busy="settingPassword ? 'true' : undefined"
                            >
                                {{
                                    settingPassword
                                        ? t('guardians.application.settingPassword')
                                        : t('guardians.application.setPassword')
                                }}
                            </button>
                        </div>
                    </form>
                </section>

                <section class="panel-card" aria-labelledby="enrolment-details">
                    <h2 id="enrolment-details" class="panel-card__title">
                        {{ t('guardians.application.detailsHeading') }}
                    </h2>
                    <dl class="p-facts">
                        <div>
                            <dt>{{ t('guardians.dashboard.columns.institute') }}</dt>
                            <dd>
                                {{ localizedName(locale, application.institute.name, application.institute.name_en) }}
                            </dd>
                        </div>
                        <div>
                            <dt>{{ t('guardians.application.childName') }}</dt>
                            <dd>{{ application.student_display_name }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('guardians.application.relationship') }}</dt>
                            <dd>{{ t(`guardians.relationship.${application.relationship}`) }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('guardians.application.message') }}</dt>
                            <dd>{{ application.applicant_message ?? t('panel.common.notProvided') }}</dd>
                        </div>
                    </dl>
                </section>

                <section
                    v-if="application.allowed_actions.resubmit"
                    class="panel-card"
                    aria-labelledby="enrolment-resubmit"
                >
                    <h2 id="enrolment-resubmit" class="panel-card__title">
                        {{ t('guardians.application.resubmitHeading') }}
                    </h2>
                    <PanelAlert v-if="resubmitAlert" :message="resubmitAlert" />
                    <form class="p-form" novalidate @submit.prevent="resubmit">
                        <FormField
                            v-slot="{ id: noteId, describedBy, invalid }"
                            :label="t('guardians.application.responseNote')"
                            :hint="t('guardians.application.responseNoteHint', { min: formatNumber(MIN_LENGTH) })"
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
                            v-slot="{ id: nameId, describedBy, invalid }"
                            :label="t('guardians.enrol.childName')"
                            :error="resubmitErrors.student_display_name"
                        >
                            <input
                                :id="nameId"
                                v-model="childName"
                                class="p-field__control"
                                type="text"
                                name="student_display_name"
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
                                <span>{{ t('guardians.enrol.declaration') }}</span>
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
                                        ? t('guardians.application.resubmitting')
                                        : t('guardians.application.resubmit')
                                }}
                            </button>
                        </div>
                    </form>
                </section>

                <section class="panel-card" aria-labelledby="enrolment-history">
                    <h2 id="enrolment-history" class="panel-card__title">
                        {{ t('guardians.application.historyHeading') }}
                    </h2>
                    <HistoryTimeline :entries="application.history" kind="studentApplication" />
                </section>

                <ConfirmDialog
                    :open="withdrawOpen"
                    :title="t('guardians.application.withdrawTitle')"
                    :text="t('guardians.application.withdrawText')"
                    :confirm-label="t('guardians.application.withdrawConfirm')"
                    :busy="withdrawing"
                    :error="withdrawError"
                    danger
                    @close="withdrawOpen = false"
                    @confirm="withdraw"
                >
                    <FormField
                        v-slot="{ id: reasonId, describedBy }"
                        :label="t('guardians.application.withdrawReason')"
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
