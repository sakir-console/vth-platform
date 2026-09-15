<script setup lang="ts">
/**
 * One instructor application for an Institute Admin. The actions shown
 * follow the server's allowed_actions; the API re-checks the permission,
 * institute, status, version and self-review on every decision. Contact
 * details appear in full only here, for the review.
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
import { useInstructorApi } from '@/composables/useInstructorApi';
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
const api = useInstructorApi();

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

const dialog = computed(() => {
    switch (decision.value) {
        case 'request':
            return {
                title: t('instructors.review.dialogs.requestTitle'),
                text: '',
                confirm: t('instructors.review.dialogs.confirmRequest'),
                danger: false,
            };
        case 'approve':
            return {
                title: t('instructors.review.dialogs.approveTitle'),
                text: t('instructors.review.dialogs.approveText'),
                confirm: t('instructors.review.dialogs.confirmApprove'),
                danger: false,
            };
        case 'reject':
            return {
                title: t('instructors.review.dialogs.rejectTitle'),
                text: t('instructors.review.dialogs.rejectText'),
                confirm: t('instructors.review.dialogs.confirmReject'),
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
        dialogError.value = t('instructors.review.dialogs.minLength', { min: formatNumber(MIN_LENGTH) });

        return;
    }

    busy.value = true;
    dialogError.value = '';
    // Delegated reviewers can neither read nor write internal notes.
    const note = current.restricted ? null : internalNote.value.trim() || null;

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
    <PanelLayout :title="t('instructors.review.title')" :nav="nav" :nav-label="t('institute.navLabel')">
        <template #back>
            <RouterLink
                class="panel-back"
                :to="{ name: 'institute-instructor-applications', params: { instituteId } }"
                >{{ t('instructors.review.back') }}</RouterLink
            >
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="application">
                <section class="panel-card" aria-labelledby="instructor-review-summary">
                    <h2 id="instructor-review-summary" class="panel-card__title">
                        {{ application.applicant.display_name ?? t('institute.members.unnamed') }}
                    </h2>
                    <p><StatusBadge kind="instructorApplication" :status="application.status" /></p>
                    <p class="p-note">{{ t(`instructors.review.origin.${application.origin}`) }}</p>

                    <PanelAlert v-if="application.restricted" tone="info" :message="t('features.review.restricted')" />
                    <PanelAlert
                        v-if="application.own_application"
                        tone="info"
                        :message="t('instructors.review.ownApplication')"
                    />
                    <PanelAlert
                        v-if="application.origin === 'institute_admin'"
                        tone="info"
                        :message="t('instructors.review.adminCreated')"
                    />
                    <PanelAlert v-if="approved" tone="success" :message="t('instructors.review.approved')" />
                </section>

                <section class="panel-card" aria-labelledby="instructor-review-decision">
                    <h2 id="instructor-review-decision" class="panel-card__title">
                        {{ t('instructors.review.decisionHeading') }}
                    </h2>
                    <div v-if="hasActions" class="p-actions">
                        <button
                            v-if="application.allowed_actions.approve"
                            type="button"
                            class="btn btn--brand"
                            @click="open('approve')"
                        >
                            {{ t('instructors.review.approve') }}
                        </button>
                        <button
                            v-if="application.allowed_actions.request_information"
                            type="button"
                            class="btn btn--ghost"
                            @click="open('request')"
                        >
                            {{ t('instructors.review.requestInformation') }}
                        </button>
                        <button
                            v-if="application.allowed_actions.reject"
                            type="button"
                            class="btn btn--ghost"
                            @click="open('reject')"
                        >
                            {{ t('instructors.review.reject') }}
                        </button>
                    </div>
                    <p v-else class="p-note">{{ t('instructors.review.noActions') }}</p>
                </section>

                <section class="panel-card" aria-labelledby="instructor-review-applicant">
                    <h2 id="instructor-review-applicant" class="panel-card__title">
                        {{ t('instructors.review.applicantHeading') }}
                    </h2>
                    <dl class="p-facts">
                        <div v-if="application.applicant.account_status">
                            <dt>{{ t('instructors.review.accountStatus') }}</dt>
                            <dd><StatusBadge kind="account" :status="application.applicant.account_status" /></dd>
                        </div>
                        <div v-if="!application.restricted">
                            <dt>{{ t('instructors.review.existingMembership') }}</dt>
                            <dd>
                                <template v-if="application.existing_membership">
                                    <StatusBadge kind="membership" :status="application.existing_membership.status" />
                                    <span class="p-facts__meta">{{
                                        application.existing_membership.roles
                                            .map((role) => t(`panel.roles.${role}`))
                                            .join(', ')
                                    }}</span>
                                </template>
                                <template v-else>{{ t('instructors.review.noMembership') }}</template>
                            </dd>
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
                    <p class="p-note">{{ t('instructors.review.contactNotVerified') }}</p>
                    <p class="p-note">{{ t('instructors.review.contactPrivacy') }}</p>
                </section>

                <section class="panel-card" aria-labelledby="instructor-review-professional">
                    <h2 id="instructor-review-professional" class="panel-card__title">
                        {{ t('instructors.review.professionalHeading') }}
                    </h2>
                    <dl class="p-facts">
                        <div>
                            <dt>{{ t('instructors.form.designation') }}</dt>
                            <dd>{{ application.designation ?? t('panel.common.notProvided') }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('instructors.form.message') }}</dt>
                            <dd>{{ application.applicant_message ?? t('panel.common.notProvided') }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('instructors.review.declarationAccepted') }}</dt>
                            <dd>
                                {{
                                    application.declaration_accepted_at
                                        ? formatDateTime(application.declaration_accepted_at)
                                        : t('instructors.review.noDeclaration')
                                }}
                            </dd>
                        </div>
                    </dl>
                </section>

                <section class="panel-card" aria-labelledby="instructor-review-history">
                    <h2 id="instructor-review-history" class="panel-card__title">
                        {{ t('instructors.detail.historyHeading') }}
                    </h2>
                    <HistoryTimeline
                        :entries="application.history"
                        kind="instructorApplication"
                        :internal="!application.restricted"
                    />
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
                        :label="t('instructors.review.dialogs.message')"
                        :hint="t('instructors.review.dialogs.messageHint')"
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
                        :label="t('instructors.review.dialogs.reason')"
                        :hint="t('instructors.review.dialogs.reasonHint')"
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
                        :label="t('instructors.review.dialogs.applicantNote')"
                        :hint="t('instructors.review.dialogs.messageHint')"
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
                        v-if="!application.restricted"
                        v-slot="{ id: fieldId, describedBy }"
                        :label="t('instructors.review.dialogs.internalNote')"
                        :hint="t('instructors.review.dialogs.internalNoteHint')"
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
