<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';

import ApplicationFieldsSummary from '@/components/panel/ApplicationFieldsSummary.vue';
import ConfirmDialog from '@/components/panel/ConfirmDialog.vue';
import DocumentList from '@/components/panel/DocumentList.vue';
import FormField from '@/components/panel/FormField.vue';
import HistoryTimeline from '@/components/panel/HistoryTimeline.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import StatusBadge from '@/components/panel/StatusBadge.vue';
import { useDateFormat } from '@/composables/useDateFormat';
import { useInstituteApi } from '@/composables/useInstituteApi';
import { useLoader } from '@/composables/useLoader';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { errorMessageOf } from '@/utils/apiErrors';
import { localizedName } from '@/utils/institutes';

const { t, locale } = useI18n();
const { formatDateTime } = useDateFormat();
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const api = useInstituteApi();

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
        withdrawOpen.value = false;
        withdrawError.value = '';
    },
});

const withdrawOpen = ref(false);
const withdrawReason = ref('');
const withdrawing = ref(false);
const withdrawError = ref('');

const name = computed(() =>
    application.value === null
        ? ''
        : localizedName(
              locale.value,
              application.value.fields.institute_name,
              application.value.fields.institute_name_en,
          ) || t('applications.list.unnamed'),
);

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
        const updated = await api.withdrawApplication(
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

async function openInstitute(instituteId: string): Promise<void> {
    await auth.bootstrap(true);
    await router.push({ name: 'institute-overview', params: { instituteId } });
}

onMounted(run);
</script>

<template>
    <PanelLayout :title="t('applications.detail.title')">
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'applications' }">{{
                t('applications.detail.back')
            }}</RouterLink>
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="application">
                <section class="panel-card" aria-labelledby="application-status">
                    <h2 id="application-status" class="panel-card__title">{{ name }}</h2>
                    <p><StatusBadge kind="application" :status="application.status" /></p>
                    <p>{{ t(`applications.detail.explain.${application.status}`) }}</p>
                    <p v-if="application.last_submitted_at" class="p-note">
                        {{ t('applications.detail.lastSubmitted') }}:
                        {{ formatDateTime(application.last_submitted_at) }}
                    </p>

                    <PanelAlert
                        v-if="application.feedback"
                        :tone="application.status === 'more_information_required' ? 'warning' : 'info'"
                        :title="t('applications.detail.feedbackHeading')"
                        :message="application.feedback.note"
                    />

                    <div class="p-actions">
                        <RouterLink
                            v-if="application.allowed_actions.update"
                            class="btn btn--brand"
                            :to="{ name: 'application-edit', params: { applicationId: application.id } }"
                            >{{ t('applications.detail.edit') }}</RouterLink
                        >
                        <button
                            v-if="application.institute_id"
                            type="button"
                            class="btn btn--brand"
                            @click="openInstitute(application.institute_id)"
                        >
                            {{ t('applications.detail.openInstitute') }}
                        </button>
                        <button
                            v-if="application.allowed_actions.withdraw"
                            type="button"
                            class="btn btn--ghost"
                            @click="openWithdraw"
                        >
                            {{ t('applications.detail.withdraw') }}
                        </button>
                    </div>
                </section>

                <section class="panel-card" aria-labelledby="application-details">
                    <h2 id="application-details" class="panel-card__title">
                        {{ t('applications.detail.detailsHeading') }}
                    </h2>
                    <ApplicationFieldsSummary :fields="application.fields" />
                </section>

                <section class="panel-card" aria-labelledby="application-documents">
                    <h2 id="application-documents" class="panel-card__title">
                        {{ t('applications.detail.documentsHeading') }}
                    </h2>
                    <DocumentList
                        :documents="application.documents"
                        :href-for="(document) => api.documentUrl(application!.id, document.id)"
                    />
                </section>

                <section class="panel-card" aria-labelledby="application-history">
                    <h2 id="application-history" class="panel-card__title">
                        {{ t('applications.detail.historyHeading') }}
                    </h2>
                    <HistoryTimeline :entries="application.history" />
                </section>

                <ConfirmDialog
                    :open="withdrawOpen"
                    :title="t('applications.detail.withdrawTitle')"
                    :text="t('applications.detail.withdrawText')"
                    :confirm-label="t('applications.detail.withdrawConfirm')"
                    :busy="withdrawing"
                    :error="withdrawError"
                    danger
                    @close="withdrawOpen = false"
                    @confirm="withdraw"
                >
                    <FormField
                        v-slot="{ id: reasonId, describedBy }"
                        :label="t('applications.detail.withdrawReason')"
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
