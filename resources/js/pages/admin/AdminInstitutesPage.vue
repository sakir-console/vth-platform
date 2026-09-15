<script setup lang="ts">
import { reactive, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';

import FormField from '@/components/panel/FormField.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PaginationNav from '@/components/panel/PaginationNav.vue';
import StatusBadge from '@/components/panel/StatusBadge.vue';
import { useInstituteApi } from '@/composables/useInstituteApi';
import { useLoader } from '@/composables/useLoader';
import { useAdminNav } from '@/composables/usePanelNav';
import { vScrollRegion } from '@/directives/scrollRegion';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { localizedName } from '@/utils/institutes';

const STATUSES = ['active', 'suspended', 'inactive'] as const;

const { t, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const api = useInstituteApi();
const nav = useAdminNav();

const filters = reactive({ q: '', status: '' });

function text(value: unknown): string {
    return typeof value === 'string' ? value : '';
}

const { data, loading, error, run } = useLoader((signal) =>
    api.listInstitutes(
        {
            q: text(route.query.q) || undefined,
            status: text(route.query.status) || undefined,
            page: Number(text(route.query.page) || 1),
        },
        signal,
    ),
);

watch(
    () => route.query,
    (query) => {
        filters.q = text(query.q);
        filters.status = text(query.status);
        void run();
    },
    { immediate: true },
);

function apply(): void {
    void router.replace({ query: Object.fromEntries(Object.entries(filters).filter(([, value]) => value !== '')) });
}

function go(page: number): void {
    void router.replace({ query: { ...route.query, page: String(page) } });
}
</script>

<template>
    <PanelLayout
        :title="t('admin.institutes.title')"
        :lede="t('admin.institutes.lede')"
        :nav="nav"
        :nav-label="t('admin.navLabel')"
    >
        <form class="panel-card" role="search" novalidate @submit.prevent="apply">
            <div class="p-filters">
                <FormField v-slot="{ id }" :label="t('admin.institutes.search')">
                    <input
                        :id="id"
                        v-model="filters.q"
                        class="p-field__control"
                        type="search"
                        name="q"
                        maxlength="200"
                    />
                </FormField>
                <FormField v-slot="{ id }" :label="t('admin.institutes.columns.status')">
                    <select :id="id" v-model="filters.status" class="p-field__control" name="status">
                        <option value="">{{ t('panel.common.all') }}</option>
                        <option v-for="status in STATUSES" :key="status" :value="status">
                            {{ t(`panel.status.institute.${status}`) }}
                        </option>
                    </select>
                </FormField>
            </div>
            <div class="p-actions">
                <button type="submit" class="btn btn--brand btn--sm">{{ t('panel.common.applyFilters') }}</button>
            </div>
        </form>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="data">
                <p v-if="data.data.length === 0" class="p-empty">{{ t('admin.institutes.empty') }}</p>
                <div v-else v-scroll-region class="data-table-wrap">
                    <table class="data-table">
                        <caption class="sr-only">
                            {{
                                t('admin.institutes.caption')
                            }}
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ t('admin.institutes.columns.name') }}</th>
                                <th scope="col">{{ t('admin.institutes.columns.type') }}</th>
                                <th scope="col">{{ t('admin.institutes.columns.location') }}</th>
                                <th scope="col">{{ t('admin.institutes.columns.status') }}</th>
                                <th scope="col">{{ t('admin.institutes.columns.setup') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="institute in data.data" :key="institute.id">
                                <td>
                                    <RouterLink
                                        :to="{ name: 'admin-institute', params: { instituteId: institute.id } }"
                                        >{{ localizedName(locale, institute.name, institute.name_en) }}</RouterLink
                                    >
                                    <span v-if="institute.eiin" class="data-table__meta"
                                        >{{ t('admin.institutes.columns.eiin') }}:
                                        <span dir="ltr">{{ institute.eiin }}</span></span
                                    >
                                </td>
                                <td>{{ t(`panel.instituteTypes.${institute.type}`) }}</td>
                                <td>
                                    {{ t(`panel.locations.districts.${institute.district}`) }}
                                    <span class="data-table__meta">{{
                                        t(`panel.locations.divisions.${institute.division}`)
                                    }}</span>
                                </td>
                                <td><StatusBadge kind="institute" :status="institute.status" /></td>
                                <td>
                                    {{
                                        institute.setup_completed_at
                                            ? t('admin.institute.setupComplete')
                                            : t('admin.institute.setupPending')
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <PaginationNav v-if="data.meta.last_page > 1" :meta="data.meta" @page="go" />
            </template>
        </LoadState>
    </PanelLayout>
</template>
