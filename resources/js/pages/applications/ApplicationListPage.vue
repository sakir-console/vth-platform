<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import type { ApplicationSummary } from '@/api/institutes';
import LoadState from '@/components/panel/LoadState.vue';
import PaginationNav from '@/components/panel/PaginationNav.vue';
import StatusBadge from '@/components/panel/StatusBadge.vue';
import { useDateFormat } from '@/composables/useDateFormat';
import { useInstituteApi } from '@/composables/useInstituteApi';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { vScrollRegion } from '@/directives/scrollRegion';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { localizedName } from '@/utils/institutes';

const { t, locale } = useI18n();
const { formatDateTime } = useDateFormat();
const { formatNumber } = useLocaleFormat();
const auth = useAuthStore();
const api = useInstituteApi();

const page = ref(1);
const { data, loading, error, run } = useLoader(() => api.listApplications(page.value));

const applicant = computed(() => auth.user?.applicant);

function name(application: ApplicationSummary): string {
    return (
        localizedName(locale.value, application.institute_name, application.institute_name_en) ||
        t('applications.list.unnamed')
    );
}

function go(next: number): void {
    page.value = next;
    void run();
}

onMounted(run);
</script>

<template>
    <PanelLayout :title="t('applications.list.title')" :lede="t('applications.list.lede')">
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'account' }">{{ t('panel.common.backToAccount') }}</RouterLink>
        </template>

        <template #actions>
            <RouterLink
                v-if="applicant?.can_create_application !== false"
                class="btn btn--brand"
                :to="{ name: 'application-new' }"
            >
                {{ t('applications.list.new') }}
            </RouterLink>
            <p v-else class="p-note">
                {{ t('applications.list.limitReached', { max: formatNumber(applicant.max_open_applications) }) }}
            </p>
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="data">
                <p v-if="data.data.length === 0" class="p-empty">{{ t('applications.list.empty') }}</p>
                <div v-else v-scroll-region class="data-table-wrap">
                    <table class="data-table">
                        <caption class="sr-only">
                            {{
                                t('applications.list.caption')
                            }}
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ t('applications.list.columns.institute') }}</th>
                                <th scope="col">{{ t('applications.list.columns.status') }}</th>
                                <th scope="col">{{ t('applications.list.columns.updated') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="application in data.data" :key="application.id">
                                <td>
                                    <RouterLink
                                        :to="{ name: 'application', params: { applicationId: application.id } }"
                                        >{{ name(application) }}</RouterLink
                                    >
                                    <span v-if="application.eiin" class="data-table__meta"
                                        >{{ t('panel.fields.eiin') }}:
                                        <span dir="ltr">{{ application.eiin }}</span></span
                                    >
                                </td>
                                <td><StatusBadge kind="application" :status="application.status" /></td>
                                <td>{{ formatDateTime(application.updated_at) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <PaginationNav v-if="data.meta.last_page > 1" :meta="data.meta" @page="go" />
            </template>
        </LoadState>
    </PanelLayout>
</template>
