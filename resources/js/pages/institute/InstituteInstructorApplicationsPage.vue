<script setup lang="ts">
/**
 * Instructor applications for the institute in the URL. Filters live in the
 * URL; contact details are masked here and shown in full only on the detail
 * page.
 */
import { computed, reactive, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';

import { INSTRUCTOR_APPLICATION_STATUSES, type InstructorApplicationSummary } from '@/api/instructors';
import FormField from '@/components/panel/FormField.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PaginationNav from '@/components/panel/PaginationNav.vue';
import StatusBadge from '@/components/panel/StatusBadge.vue';
import { useDateFormat } from '@/composables/useDateFormat';
import { useInstructorApi } from '@/composables/useInstructorApi';
import { useLoader } from '@/composables/useLoader';
import { useInstituteNav } from '@/composables/usePanelNav';
import { useRouteScope } from '@/composables/useRouteScope';
import { vScrollRegion } from '@/directives/scrollRegion';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';

const { t } = useI18n();
const { formatDateTime } = useDateFormat();
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const api = useInstructorApi();

const id = computed(() => String(route.params.instituteId));
const nav = useInstituteNav(id);
const canAdd = computed(() => auth.hasInstitutePermission(id.value, 'institute.instructor_accounts.create'));

const filters = reactive({ status: 'open', q: '' });

function text(value: unknown): string {
    return typeof value === 'string' ? value : '';
}

const { data, loading, error, run } = useLoader(
    (signal) =>
        api.reviewQueue(
            id.value,
            {
                status: text(route.query.status) || 'open',
                q: text(route.query.q) || undefined,
                page: Number(text(route.query.page) || 1),
            },
            signal,
        ),
    {
        scope: useRouteScope('instituteId'),
    },
);

watch(
    () => route.query,
    (query) => {
        filters.status = text(query.status) || 'open';
        filters.q = text(query.q);
        void run();
    },
    { immediate: true },
);

function apply(): void {
    const query = Object.fromEntries(
        Object.entries(filters).filter(([key, value]) => value !== '' && !(key === 'status' && value === 'open')),
    );

    void router.replace({ query });
}

function go(page: number): void {
    void router.replace({ query: { ...route.query, page: String(page) } });
}

function contacts(application: InstructorApplicationSummary): string {
    return (application.applicant?.identities ?? []).map((identity) => identity.value).join(' · ');
}
</script>

<template>
    <PanelLayout
        :title="t('instructors.review.queueTitle')"
        :lede="t('instructors.review.queueLede')"
        :nav="nav"
        :nav-label="t('institute.navLabel')"
    >
        <template v-if="canAdd" #actions>
            <RouterLink
                class="btn btn--brand"
                :to="{ name: 'institute-instructor-new', params: { instituteId: id } }"
                >{{ t('instructors.review.navAdd') }}</RouterLink
            >
        </template>

        <form class="panel-card p-filters" role="search" @submit.prevent="apply">
            <FormField v-slot="{ id: statusId }" :label="t('instructors.review.statusFilter')">
                <select :id="statusId" v-model="filters.status" class="p-field__control" name="status">
                    <option value="open">{{ t('instructors.review.open') }}</option>
                    <option v-for="status in INSTRUCTOR_APPLICATION_STATUSES" :key="status" :value="status">
                        {{ t(`panel.status.instructorApplication.${status}`) }}
                    </option>
                </select>
            </FormField>
            <FormField v-slot="{ id: searchId }" :label="t('instructors.review.search')">
                <input
                    :id="searchId"
                    v-model="filters.q"
                    class="p-field__control"
                    type="search"
                    name="q"
                    maxlength="120"
                />
            </FormField>
            <div class="p-actions">
                <button type="submit" class="btn btn--brand">{{ t('panel.common.applyFilters') }}</button>
            </div>
        </form>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="data">
                <p v-if="data.data.length === 0" class="p-empty">{{ t('instructors.review.empty') }}</p>
                <div v-else v-scroll-region class="data-table-wrap">
                    <table class="data-table">
                        <caption class="sr-only">
                            {{
                                t('instructors.review.caption')
                            }}
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ t('instructors.review.columns.applicant') }}</th>
                                <th scope="col">{{ t('instructors.review.columns.status') }}</th>
                                <th scope="col">{{ t('instructors.review.columns.submitted') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="application in data.data" :key="application.id">
                                <td>
                                    <RouterLink
                                        :to="{
                                            name: 'institute-instructor-application',
                                            params: { instituteId: id, applicationId: application.id },
                                        }"
                                        >{{
                                            application.applicant?.display_name ?? t('institute.members.unnamed')
                                        }}</RouterLink
                                    >
                                    <span class="data-table__meta" dir="ltr">{{ contacts(application) }}</span>
                                    <span v-if="application.designation" class="data-table__meta">{{
                                        application.designation
                                    }}</span>
                                </td>
                                <td><StatusBadge kind="instructorApplication" :status="application.status" /></td>
                                <td>{{ formatDateTime(application.last_submitted_at ?? application.updated_at) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <PaginationNav v-if="data.meta.last_page > 1" :meta="data.meta" @page="go" />
            </template>
        </LoadState>
    </PanelLayout>
</template>
