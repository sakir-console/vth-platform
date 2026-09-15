<script setup lang="ts">
/**
 * One application for a Global Admin. The actions shown follow the server's
 * allowed_actions; the API re-checks permissions, status, version and
 * self-review on every decision.
 */
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';

import ApplicationFieldsSummary from '@/components/panel/ApplicationFieldsSummary.vue';
import ConfirmDialog from '@/components/panel/ConfirmDialog.vue';
import DocumentList from '@/components/panel/DocumentList.vue';
import FormField from '@/components/panel/FormField.vue';
import HistoryTimeline from '@/components/panel/HistoryTimeline.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import StatusBadge from '@/components/panel/StatusBadge.vue';
import { useInstituteApi } from '@/composables/useInstituteApi';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useAdminNav } from '@/composables/usePanelNav';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { errorMessageOf, fieldErrorsOf } from '@/utils/apiErrors';
import { localizedName } from '@/utils/institutes';

type Decision = 'request' | 'approve' | 'reject';

const MIN_LENGTH = 10;

const { t, locale } = useI18n();
const { formatNumber } = useLocaleFormat();
const route = useRoute();
const api = useInstituteApi();
const nav = useAdminNav();

const id = computed(() => String(route.params.applicationId));
const {
    data: application,
    loading,
    error,
    run,
    sameScope,
} = useLoader((signal) => api.reviewApplication(id.value, signal), {
    scope: useRouteScope('applicationId'),
    reset: () => {
        decision.value = null;
        dialogError.value = '';
        approvedInstituteId.value = null;
    },
});

const decision = ref<Decision | null>(null);
const message = ref('');
const reason = ref('');
const applicantNote = ref('');
const internalNote = ref('');
const busy = ref(false);
const dialogError = ref('');
const approvedInstituteId = ref<string | null>(null);

const name = computed(() =>
    application.value === null
        ? ''
        : localizedName(
              locale.value,
              application.value.fields.institute_name,
              application.value.fields.institute_name_en,
          ) || t('applications.list.unnamed'),
);

const dialog = computed(() => {
    switch (decision.value) {
        case 'request':
            return {
                title: t('admin.application.dialogs.requestTitle'),
                text: '',
                confirm: t('admin.application.dialogs.confirmRequest'),
                danger: false,
            };
        case 'approve':
            return {
                title: t('admin.application.dialogs.approveTitle'),
                text: t('admin.application.dialogs.approveText'),
                confirm: t('admin.application.dialogs.confirmApprove'),
                danger: false,
            };
        case 'reject':
            return {
                title: t('admin.application.dialogs.rejectTitle'),
                text: '',
                confirm: t('admin.application.dialogs.confirmReject'),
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
        dialogError.value = t('admin.application.dialogs.minLength', { min: formatNumber(MIN_LENGTH) });

        return;
    }

    busy.value = true;
    dialogError.value = '';
    const note = internalNote.value.trim() || null;

    try {
        if (decision.value === 'request') {
            const updated = await api.requestInformation(current.id, current.version, visible, note);
            if (!stillCurrent()) {
                return;
            }
            application.value = updated;
        } else if (decision.value === 'reject') {
            const updated = await api.reject(current.id, current.version, visible, note);
            if (!stillCurrent()) {
                return;
            }
            application.value = updated;
        } else {
            const result = await api.approve(current.id, current.version, applicantNote.value.trim() || null, note);
            if (!stillCurrent()) {
                return;
            }
            application.value = result.application;
            approvedInstituteId.value = result.institute.id;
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
    <PanelLayout :title="t('admin.application.title')" :nav="nav" :nav-label="t('admin.navLabel')">
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'admin-applications' }">{{
                t('admin.application.back')
            }}</RouterLink>
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="application">
                <section class="panel-card" aria-labelledby="review-summary">
                    <h2 id="review-summary" class="panel-card__title">{{ name }}</h2>
                    <p><StatusBadge kind="application" :status="application.status" /></p>

                    <PanelAlert
                        v-if="application.own_application"
                        tone="info"
                        :message="t('admin.application.ownApplication')"
                    />
                    <PanelAlert
                        v-if="application.conflicts.eiin_registered"
                        tone="warning"
                        :message="t('admin.application.eiinRegistered')"
                    />
                    <PanelAlert
                        v-if="application.conflicts.other_open_applications > 0"
                        tone="warning"
                        :message="
                            t('admin.application.otherOpen', {
                                count: formatNumber(application.conflicts.other_open_applications),
                            })
                        "
                    />
                    <PanelAlert
                        v-if="application.uploads_in_progress > 0"
                        tone="info"
                        :message="t('admin.application.uploadsInProgress')"
                    />
                    <PanelAlert v-if="approvedInstituteId" tone="success" :message="t('admin.application.approved')">
                        <RouterLink :to="{ name: 'admin-institute', params: { instituteId: approvedInstituteId } }">{{
                            t('admin.application.viewInstitute')
                        }}</RouterLink>
                    </PanelAlert>
                </section>

                <section class="panel-card" aria-labelledby="review-decision">
                    <h2 id="review-decision" class="panel-card__title">{{ t('admin.application.decisionHeading') }}</h2>
                    <div
                        v-if="
                            application.allowed_actions.request_information ||
                            application.allowed_actions.approve ||
                            application.allowed_actions.reject
                        "
                        class="p-actions"
                    >
                        <button
                            v-if="application.allowed_actions.approve"
                            type="button"
                            class="btn btn--brand"
                            @click="open('approve')"
                        >
                            {{ t('admin.application.approve') }}
                        </button>
                        <button
                            v-if="application.allowed_actions.request_information"
                            type="button"
                            class="btn btn--ghost"
                            @click="open('request')"
                        >
                            {{ t('admin.application.requestInformation') }}
                        </button>
                        <button
                            v-if="application.allowed_actions.reject"
                            type="button"
                            class="btn btn--ghost"
                            @click="open('reject')"
                        >
                            {{ t('admin.application.reject') }}
                        </button>
                    </div>
                    <p v-else class="p-note">{{ t('admin.application.noActions') }}</p>
                    <p v-if="application.institute_id" class="p-note">
                        <RouterLink
                            :to="{ name: 'admin-institute', params: { instituteId: application.institute_id } }"
                            >{{ t('admin.application.viewInstitute') }}</RouterLink
                        >
                    </p>
                </section>

                <section class="panel-card" aria-labelledby="review-applicant">
                    <h2 id="review-applicant" class="panel-card__title">
                        {{ t('admin.application.applicantHeading') }}
                    </h2>
                    <dl class="p-facts">
                        <div>
                            <dt>{{ t('panel.fields.display_name') }}</dt>
                            <dd>{{ application.applicant.display_name ?? t('panel.common.notProvided') }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('admin.application.accountStatus') }}</dt>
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
                    <p class="p-note">{{ t('admin.application.contactNotVerified') }}</p>
                </section>

                <section class="panel-card" aria-labelledby="review-details">
                    <h2 id="review-details" class="panel-card__title">{{ t('applications.detail.detailsHeading') }}</h2>
                    <ApplicationFieldsSummary :fields="application.fields" />
                </section>

                <section class="panel-card" aria-labelledby="review-documents">
                    <h2 id="review-documents" class="panel-card__title">
                        {{ t('applications.detail.documentsHeading') }}
                    </h2>
                    <PanelAlert tone="warning" :message="t('admin.application.malwareWarning')" />
                    <DocumentList
                        :documents="application.documents"
                        :href-for="
                            application.allowed_actions.download_documents
                                ? (document) => api.reviewerDocumentUrl(application!.id, document.id)
                                : undefined
                        "
                    />
                </section>

                <section class="panel-card" aria-labelledby="review-history">
                    <h2 id="review-history" class="panel-card__title">{{ t('applications.detail.historyHeading') }}</h2>
                    <HistoryTimeline :entries="application.history" internal />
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
                        :label="t('admin.application.dialogs.message')"
                        :hint="t('admin.application.dialogs.messageHint')"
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
                        :label="t('admin.application.dialogs.reason')"
                        :hint="t('admin.application.dialogs.reasonHint')"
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
                        :label="t('admin.application.dialogs.applicantNote')"
                        :hint="t('admin.application.dialogs.messageHint')"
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
                        :label="t('admin.application.dialogs.internalNote')"
                        :hint="t('admin.application.dialogs.internalNoteHint')"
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
