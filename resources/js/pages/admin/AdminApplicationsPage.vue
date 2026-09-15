<script setup lang="ts">
/** Review queue. Filters live in the URL so a view can be reloaded or shared with another reviewer. */
import { reactive, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';

import { type ApplicationSummary, INSTITUTE_TYPES } from '@/api/institutes';
import FormField from '@/components/panel/FormField.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PaginationNav from '@/components/panel/PaginationNav.vue';
import StatusBadge from '@/components/panel/StatusBadge.vue';
import { useDateFormat } from '@/composables/useDateFormat';
import { useInstituteApi } from '@/composables/useInstituteApi';
import { useLoader } from '@/composables/useLoader';
import { useAdminNav } from '@/composables/usePanelNav';
import { vScrollRegion } from '@/directives/scrollRegion';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { DIVISIONS, localizedName } from '@/utils/institutes';

const STATUSES = ['pending_global_approval', 'more_information_required', 'approved', 'rejected', 'withdrawn'] as const;

const { t, locale } = useI18n();
const { formatDateTime } = useDateFormat();
const route = useRoute();
const router = useRouter();
const api = useInstituteApi();
const nav = useAdminNav();

const filters = reactive({ status: 'under_review', q: '', institute_type: '', division: '', sort: 'submitted' });

function text(value: unknown): string {
    return typeof value === 'string' ? value : '';
}

const { data, loading, error, run } = useLoader((signal) =>
    api.reviewQueue(
        {
            status: text(route.query.status) || 'under_review',
            q: text(route.query.q) || undefined,
            institute_type: text(route.query.institute_type) || undefined,
            division: text(route.query.division) || undefined,
            sort: text(route.query.sort) || undefined,
            page: Number(text(route.query.page) || 1),
        },
        signal,
    ),
);

watch(
    () => route.query,
    (query) => {
        filters.status = text(query.status) || 'under_review';
        filters.q = text(query.q);
        filters.institute_type = text(query.institute_type);
        filters.division = text(query.division);
        filters.sort = text(query.sort) || 'submitted';
        void run();
    },
    { immediate: true },
);

function apply(): void {
    const query = Object.fromEntries(
        Object.entries(filters).filter(
            ([key, value]) =>
                value !== '' &&
                !(key === 'status' && value === 'under_review') &&
                !(key === 'sort' && value === 'submitted'),
        ),
    );

    void router.replace({ query });
}

function reset(): void {
    void router.replace({ query: {} });
}

function go(page: number): void {
    void router.replace({ query: { ...route.query, page: String(page) } });
}

function name(application: ApplicationSummary): string {
    return (
        localizedName(locale.value, application.institute_name, application.institute_name_en) ||
        t('applications.list.unnamed')
    );
}
</script>

<template>
    <PanelLayout
        :title="t('admin.queue.title')"
        :lede="t('admin.queue.lede')"
        :nav="nav"
        :nav-label="t('admin.navLabel')"
    >
        <form class="panel-card" role="search" novalidate @submit.prevent="apply">
            <div class="p-filters">
                <FormField v-slot="{ id }" :label="t('admin.queue.filters.status')">
                    <select :id="id" v-model="filters.status" class="p-field__control" name="status">
                        <option value="under_review">{{ t('admin.queue.filters.underReview') }}</option>
                        <option v-for="status in STATUSES" :key="status" :value="status">
                            {{ t(`panel.status.application.${status}`) }}
                        </option>
                    </select>
                </FormField>
                <FormField v-slot="{ id }" :label="t('admin.queue.filters.search')">
                    <input
                        :id="id"
                        v-model="filters.q"
                        class="p-field__control"
                        type="search"
                        name="q"
                        maxlength="200"
                    />
                </FormField>
                <FormField v-slot="{ id }" :label="t('admin.queue.filters.type')">
                    <select :id="id" v-model="filters.institute_type" class="p-field__control" name="institute_type">
                        <option value="">{{ t('panel.common.all') }}</option>
                        <option v-for="type in INSTITUTE_TYPES" :key="type" :value="type">
                            {{ t(`panel.instituteTypes.${type}`) }}
                        </option>
                    </select>
                </FormField>
                <FormField v-slot="{ id }" :label="t('admin.queue.filters.division')">
                    <select :id="id" v-model="filters.division" class="p-field__control" name="division">
                        <option value="">{{ t('panel.common.all') }}</option>
                        <option v-for="division in Object.keys(DIVISIONS)" :key="division" :value="division">
                            {{ t(`panel.locations.divisions.${division}`) }}
                        </option>
                    </select>
                </FormField>
                <FormField v-slot="{ id }" :label="t('admin.queue.filters.sort')">
                    <select :id="id" v-model="filters.sort" class="p-field__control" name="sort">
                        <option value="submitted">{{ t('admin.queue.filters.oldest') }}</option>
                        <option value="-submitted">{{ t('admin.queue.filters.newest') }}</option>
                    </select>
                </FormField>
            </div>
            <div class="p-actions">
                <button type="submit" class="btn btn--brand btn--sm">{{ t('panel.common.applyFilters') }}</button>
                <button type="button" class="btn btn--ghost btn--sm" @click="reset">
                    {{ t('panel.common.resetFilters') }}
                </button>
            </div>
        </form>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="data">
                <p v-if="data.data.length === 0" class="p-empty">{{ t('admin.queue.empty') }}</p>
                <div v-else v-scroll-region class="data-table-wrap">
                    <table class="data-table">
                        <caption class="sr-only">
                            {{
                                t('admin.queue.caption')
                            }}
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ t('admin.queue.columns.institute') }}</th>
                                <th scope="col">{{ t('admin.queue.columns.applicant') }}</th>
                                <th scope="col">{{ t('admin.queue.columns.location') }}</th>
                                <th scope="col">{{ t('admin.queue.columns.status') }}</th>
                                <th scope="col">{{ t('admin.queue.columns.submitted') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="application in data.data" :key="application.id">
                                <td>
                                    <RouterLink
                                        :to="{ name: 'admin-application', params: { applicationId: application.id } }"
                                        >{{ name(application) }}</RouterLink
                                    >
                                    <span v-if="application.eiin" class="data-table__meta"
                                        >{{ t('admin.queue.columns.eiin') }}:
                                        <span dir="ltr">{{ application.eiin }}</span></span
                                    >
                                </td>
                                <td>{{ application.applicant?.display_name ?? t('panel.common.notProvided') }}</td>
                                <td>
                                    <template v-if="application.district">{{
                                        t(`panel.locations.districts.${application.district}`)
                                    }}</template>
                                    <span v-if="application.division" class="data-table__meta">{{
                                        t(`panel.locations.divisions.${application.division}`)
                                    }}</span>
                                </td>
                                <td><StatusBadge kind="application" :status="application.status" /></td>
                                <td>{{ formatDateTime(application.last_submitted_at) }}</td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <PaginationNav v-if="data.meta.last_page > 1" :meta="data.meta" @page="go" />
            </template>
        </LoadState>
    </PanelLayout>
</template>
