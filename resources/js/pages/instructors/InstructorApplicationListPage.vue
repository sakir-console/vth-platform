<script setup lang="ts">
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import LoadState from '@/components/panel/LoadState.vue';
import PaginationNav from '@/components/panel/PaginationNav.vue';
import StatusBadge from '@/components/panel/StatusBadge.vue';
import { useDateFormat } from '@/composables/useDateFormat';
import { useInstructorApi } from '@/composables/useInstructorApi';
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
const api = useInstructorApi();

const page = ref(1);
const { data, loading, error, run } = useLoader(() => api.listApplications(page.value));

const applicant = computed(() => auth.user?.instructor_applicant);

function go(next: number): void {
    page.value = next;
    void run();
}

onMounted(run);
</script>

<template>
    <PanelLayout :title="t('instructors.list.title')" :lede="t('instructors.list.lede')">
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'account' }">{{ t('panel.common.backToAccount') }}</RouterLink>
        </template>

        <template #actions>
            <RouterLink
                v-if="applicant?.can_apply !== false"
                class="btn btn--brand"
                :to="{ name: 'instructor-application-new' }"
            >
                {{ t('instructors.list.new') }}
            </RouterLink>
            <p v-else class="p-note">
                {{ t('instructors.list.limitReached', { max: formatNumber(applicant.max_open_applications) }) }}
            </p>
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="data">
                <p v-if="data.data.length === 0" class="p-empty">{{ t('instructors.list.empty') }}</p>
                <div v-else v-scroll-region class="data-table-wrap">
                    <table class="data-table">
                        <caption class="sr-only">
                            {{
                                t('instructors.list.caption')
                            }}
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ t('instructors.list.columns.institute') }}</th>
                                <th scope="col">{{ t('instructors.list.columns.status') }}</th>
                                <th scope="col">{{ t('instructors.list.columns.updated') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="application in data.data" :key="application.id">
                                <td>
                                    <RouterLink
                                        :to="{
                                            name: 'instructor-application',
                                            params: { applicationId: application.id },
                                        }"
                                        >{{
                                            localizedName(
                                                locale,
                                                application.institute.name,
                                                application.institute.name_en,
                                            )
                                        }}</RouterLink
                                    >
                                    <span v-if="application.designation" class="data-table__meta">{{
                                        application.designation
                                    }}</span>
                                </td>
                                <td><StatusBadge kind="instructorApplication" :status="application.status" /></td>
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
