<script setup lang="ts">
/**
 * One student enrolment application for an Institute Admin. The actions
 * follow the server's allowed_actions; the API re-checks the permission,
 * institute, status, version and self-review on every decision. Same-name
 * children are warnings only. Guardian contact details appear in full only
 * here, for the review.
 */
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';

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
import { useInstituteNav } from '@/composables/usePanelNav';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { errorMessageOf, fieldErrorsOf } from '@/utils/apiErrors';

type Decision = 'request' | 'approve' | 'reject';

const MIN_LENGTH = 10;

const { t } = useI18n();
const { formatDateTime } = useDateFormat();
const { formatNumber } = useLocaleFormat();
const route = useRoute();
const api = useGuardianApi();

const instituteId = computed(() => String(route.params.instituteId));
const applicationId = computed(() => String(route.params.applicationId));
const nav = useInstituteNav(instituteId);
const {
    data: application,
    loading,
    error,
    run,
    sameScope,
} = useLoader((signal) => api.reviewApplication(instituteId.value, applicationId.value, signal), {
    scope: useRouteScope('instituteId', 'applicationId'),
    reset: () => {
        decision.value = null;
        dialogError.value = '';
        approved.value = false;
    },
});

const decision = ref<Decision | null>(null);
const message = ref('');
const reason = ref('');
const applicantNote = ref('');
const internalNote = ref('');
const busy = ref(false);
const dialogError = ref('');
const approved = ref(false);

const hasActions = computed(
    () =>
        application.value !== null &&
        (application.value.allowed_actions.request_information ||
            application.value.allowed_actions.approve ||
            application.value.allowed_actions.reject),
);

const duplicates = computed(() => {
    const found = application.value?.possible_duplicates;

    if (!found) {
        return null;
    }

    const sameGuardian = found.same_name_applications.filter((other) => other.same_guardian).length;

    return found.same_name_applications.length > 0 || found.same_name_students > 0
        ? { applications: found.same_name_applications.length, sameGuardian, students: found.same_name_students }
        : null;
});

const dialog = computed(() => {
    switch (decision.value) {
        case 'request':
            return {
                title: t('guardians.review.dialogs.requestTitle'),
                text: '',
                confirm: t('guardians.review.dialogs.confirmRequest'),
                danger: false,
            };
        case 'approve':
            return {
                title: t('guardians.review.dialogs.approveTitle'),
                text: t('guardians.review.dialogs.approveText'),
                confirm: t('guardians.review.dialogs.confirmApprove'),
                danger: false,
            };
        case 'reject':
            return {
                title: t('guardians.review.dialogs.rejectTitle'),
                text: t('guardians.review.dialogs.rejectText'),
                confirm: t('guardians.review.dialogs.confirmReject'),
                danger: true,
            };
        default:
            return { title: '', text: '', confirm: '', danger: false };
    }
});

function open(kind: Decision): void {
    decision.value = kind;
    message.value = '';
    reason.value = '';
    applicantNote.value = '';
    internalNote.value = '';
    dialogError.value = '';
}

async function confirm(): Promise<void> {
    const stillCurrent = sameScope();
    const current = application.value;

    if (current === null || decision.value === null) {
        return;
    }

    const visible = decision.value === 'request' ? message.value.trim() : reason.value.trim();

    if (decision.value !== 'approve' && visible.length < MIN_LENGTH) {
        dialogError.value = t('guardians.review.dialogs.minLength', { min: formatNumber(MIN_LENGTH) });

        return;
    }

    busy.value = true;
    dialogError.value = '';
    const note = internalNote.value.trim() || null;

    try {
        if (decision.value === 'request') {
            const updated = await api.requestInformation(instituteId.value, current.id, current.version, visible, note);
            if (!stillCurrent()) {
                return;
            }
            application.value = updated;
        } else if (decision.value === 'reject') {
            const updated = await api.reject(instituteId.value, current.id, current.version, visible, note);
            if (!stillCurrent()) {
                return;
            }
            application.value = updated;
        } else {
            const updated = await api.approve(
                instituteId.value,
                current.id,
                current.version,
                applicantNote.value.trim() || null,
                note,
            );
            if (!stillCurrent()) {
                return;
            }
            application.value = updated;
            approved.value = true;
        }

        decision.value = null;
    } catch (failure) {
        if (!stillCurrent()) {
            return;
        }
        dialogError.value = Object.values(fieldErrorsOf(failure))[0] ?? errorMessageOf(failure, t);
    } finally {
        busy.value = false;
    }
}

onMounted(run);
</script>

<template>
    <PanelLayout :title="t('guardians.review.title')" :nav="nav" :nav-label="t('institute.navLabel')">
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'institute-student-applications', params: { instituteId } }">{{
                t('guardians.review.back')
            }}</RouterLink>
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="application">
                <section class="panel-card" aria-labelledby="student-review-summary">
                    <h2 id="student-review-summary" class="panel-card__title">
                        {{ application.student_display_name }}
                    </h2>
                    <p><StatusBadge kind="studentApplication" :status="application.status" /></p>

                    <PanelAlert
                        v-if="application.own_application"
                        tone="info"
                        :message="t('guardians.review.ownApplication')"
                    />
                    <PanelAlert v-if="approved" tone="success" :message="t('guardians.review.approved')" />
                    <PanelAlert
                        v-if="duplicates"
                        tone="warning"
                        :title="t('guardians.review.duplicatesTitle')"
                        :message="t('guardians.review.duplicatesNote')"
                    >
                        <ul class="p-note">
                            <li v-if="duplicates.applications > 0">
                                {{
                                    t('guardians.review.duplicatesApplications', {
                                        count: formatNumber(duplicates.applications),
                                    })
                                }}
                                <template v-if="duplicates.sameGuardian > 0">
                                    {{
                                        t('guardians.review.duplicatesSameGuardian', {
                                            count: formatNumber(duplicates.sameGuardian),
                                        })
                                    }}
                                </template>
                            </li>
                            <li v-if="duplicates.students > 0">
                                {{
                                    t('guardians.review.duplicatesStudents', {
                                        count: formatNumber(duplicates.students),
                                    })
                                }}
                            </li>
                        </ul>
                    </PanelAlert>
                </section>

                <section class="panel-card" aria-labelledby="student-review-decision">
                    <h2 id="student-review-decision" class="panel-card__title">
                        {{ t('guardians.review.decisionHeading') }}
                    </h2>
                    <div v-if="hasActions" class="p-actions">
                        <button
                            v-if="application.allowed_actions.approve"
                            type="button"
                            class="btn btn--brand"
                            @click="open('approve')"
                        >
                            {{ t('guardians.review.approve') }}
                        </button>
                        <button
                            v-if="application.allowed_actions.request_information"
                            type="button"
                            class="btn btn--ghost"
                            @click="open('request')"
                        >
                            {{ t('guardians.review.requestInformation') }}
                        </button>
                        <button
                            v-if="application.allowed_actions.reject"
                            type="button"
                            class="btn btn--ghost"
                            @click="open('reject')"
                        >
                            {{ t('guardians.review.reject') }}
                        </button>
                    </div>
                    <p v-else class="p-note">{{ t('guardians.review.noActions') }}</p>
                </section>

                <section v-if="application.student" class="panel-card" aria-labelledby="student-review-account">
                    <h2 id="student-review-account" class="panel-card__title">
                        {{ t('guardians.review.studentHeading') }}
                    </h2>
                    <dl class="p-facts">
                        <div>
                            <dt>{{ t('guardians.review.username') }}</dt>
                            <dd>
                                <code dir="ltr" translate="no">{{ application.student.username }}</code>
                            </dd>
                        </div>
                        <div>
                            <dt>{{ t('guardians.review.credentials') }}</dt>
                            <dd>{{ t(`guardians.credentialsState.${application.student.credentials_state}`) }}</dd>
                        </div>
                    </dl>
                </section>

                <section class="panel-card" aria-labelledby="student-review-child">
                    <h2 id="student-review-child" class="panel-card__title">
                        {{ t('guardians.review.childHeading') }}
                    </h2>
                    <dl class="p-facts">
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
                        <div>
                            <dt>{{ t('guardians.review.declarationAccepted') }}</dt>
                            <dd>
                                {{
                                    application.declaration_accepted_at
                                        ? formatDateTime(application.declaration_accepted_at)
                                        : t('panel.common.notProvided')
                                }}
                            </dd>
                        </div>
                    </dl>
                </section>

                <section class="panel-card" aria-labelledby="student-review-guardian">
                    <h2 id="student-review-guardian" class="panel-card__title">
                        {{ t('guardians.review.guardianHeading') }}
                    </h2>
                    <dl class="p-facts">
                        <div>
                            <dt>{{ t('guardians.student.name') }}</dt>
                            <dd>{{ application.applicant.display_name ?? t('institute.members.unnamed') }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('guardians.review.accountStatus') }}</dt>
                            <dd><StatusBadge kind="account" :status="application.applicant.account_status" /></dd>
                        </div>
                        <div v-for="identity in application.applicant.identities" :key="identity.type">
                            <dt>{{ t(`auth.account.identityTypes.${identity.type}`) }}</dt>
                            <dd>
                                <span dir="ltr">{{ identity.value }}</span>
                                <span v-if="!identity.verified" class="p-facts__meta">{{
                                    t('panel.hints.notVerified')
                                }}</span>
                            </dd>
                        </div>
                    </dl>
                    <p class="p-note">{{ t('guardians.review.contactNotVerified') }}</p>
                    <p class="p-note">{{ t('guardians.review.contactPrivacy') }}</p>
                </section>

                <section class="panel-card" aria-labelledby="student-review-history">
                    <h2 id="student-review-history" class="panel-card__title">
                        {{ t('guardians.application.historyHeading') }}
                    </h2>
                    <HistoryTimeline :entries="application.history" kind="studentApplication" internal />
                </section>

                <ConfirmDialog
                    :open="decision !== null"
                    :title="dialog.title"
                    :text="dialog.text"
                    :confirm-label="dialog.confirm"
                    :busy="busy"
                    :danger="dialog.danger"
                    :error="dialogError"
                    @close="decision = null"
                    @confirm="confirm"
                >
                    <FormField
                        v-if="decision === 'request'"
                        v-slot="{ id: fieldId, describedBy }"
                        :label="t('guardians.review.dialogs.message')"
                        :hint="t('guardians.review.dialogs.messageHint')"
                    >
                        <textarea
                            :id="fieldId"
                            v-model="message"
                            class="p-field__control"
                            name="message"
                            maxlength="2000"
                            required
                            :aria-describedby="describedBy"
                        ></textarea>
                    </FormField>
                    <FormField
                        v-if="decision === 'reject'"
                        v-slot="{ id: fieldId, describedBy }"
                        :label="t('guardians.review.dialogs.reason')"
                        :hint="t('guardians.review.dialogs.reasonHint')"
                    >
                        <textarea
                            :id="fieldId"
                            v-model="reason"
                            class="p-field__control"
                            name="reason"
                            maxlength="2000"
                            required
                            :aria-describedby="describedBy"
                        ></textarea>
                    </FormField>
                    <FormField
                        v-if="decision === 'approve'"
                        v-slot="{ id: fieldId, describedBy }"
                        :label="t('guardians.review.dialogs.applicantNote')"
                        :hint="t('guardians.review.dialogs.messageHint')"
                        optional
                    >
                        <textarea
                            :id="fieldId"
                            v-model="applicantNote"
                            class="p-field__control"
                            name="applicant_note"
                            maxlength="2000"
                            :aria-describedby="describedBy"
                        ></textarea>
                    </FormField>
                    <FormField
                        v-slot="{ id: fieldId, describedBy }"
                        :label="t('guardians.review.dialogs.internalNote')"
                        :hint="t('guardians.review.dialogs.internalNoteHint')"
                        optional
                    >
                        <textarea
                            :id="fieldId"
                            v-model="internalNote"
                            class="p-field__control"
                            name="internal_note"
                            maxlength="2000"
                            :aria-describedby="describedBy"
                        ></textarea>
                    </FormField>
                </ConfirmDialog>
            </template>
        </LoadState>
    </PanelLayout>
</template>
