<script setup lang="ts">
/**
 * Content staff (Global Admin). Staff accounts are always created here, never
 * made from an existing account. A new account's temporary password is shown
 * once and held only in this page's memory until its dialog closes or the
 * admin leaves; it is never stored. Role changes are pinned to the listed
 * `revision`, and a conflict reloads the list.
 */
import { computed, nextTick, onBeforeUnmount, onMounted, reactive, ref, shallowRef } from 'vue';
import { useI18n } from 'vue-i18n';
import { onBeforeRouteLeave } from 'vue-router';

import type { ContentStaffMember, ContentStaffQuery, CreatedContentStaff } from '@/api/contentStaff';
import FormField from '@/components/panel/FormField.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PaginationNav from '@/components/panel/PaginationNav.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import TemporaryPasswordReveal from '@/components/panel/TemporaryPasswordReveal.vue';
import ContentStaffForm from '@/components/staff/ContentStaffForm.vue';
import ContentStaffRolesDialog from '@/components/staff/ContentStaffRolesDialog.vue';
import { useContentStaffApi } from '@/composables/useContentStaffApi';
import { useDateFormat } from '@/composables/useDateFormat';
import { useLoader } from '@/composables/useLoader';
import { useAdminNav } from '@/composables/usePanelNav';
import { vScrollRegion } from '@/directives/scrollRegion';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';

const STATUSES = ['active', 'revoked', 'all'] as const;

const { t } = useI18n();
const { formatDate } = useDateFormat();
const auth = useAuthStore();
const api = useContentStaffApi();
const nav = useAdminNav();

const canManage = computed(() => auth.hasPlatformPermission('platform.content_staff.manage'));

const filters = reactive<{ status: (typeof STATUSES)[number]; q: string }>({ status: 'active', q: '' });
const query = ref<ContentStaffQuery>({ status: 'active', page: 1 });

const { data: page, loading, error, run } = useLoader((signal) => api.staff(query.value, signal));

const adding = ref(false);
const addButton = ref<HTMLButtonElement | null>(null);
const notice = ref('');
const conflict = ref(false);
const editing = shallowRef<ContentStaffMember | null>(null);
/** The only copy of a new account's temporary password; cleared when its dialog closes or the page is left. */
const credentials = shallowRef<CreatedContentStaff['credentials'] | null>(null);
const createdName = ref('');

function nameOf(member: ContentStaffMember): string {
    return member.display_name ?? t('staff.unnamed');
}

function apply(): void {
    query.value = { status: filters.status, q: filters.q.trim() || undefined, page: 1 };
    void run();
}

function go(target: number): void {
    query.value = { ...query.value, page: target };
    void run();
}

async function openForm(): Promise<void> {
    notice.value = '';
    adding.value = true;
    await nextTick();
    document.querySelector<HTMLInputElement>('[data-testid="content-staff-form"] input')?.focus();
}

async function closeForm(): Promise<void> {
    adding.value = false;
    await nextTick();
    addButton.value?.focus();
}

function onCreated(result: CreatedContentStaff, name: string): void {
    adding.value = false;
    conflict.value = false;
    createdName.value = name;
    credentials.value = result.credentials;
    void run();
}

function closeCredentials(): void {
    credentials.value = null;
    notice.value = t('staff.created', { name: createdName.value });
}

function openRoles(member: ContentStaffMember): void {
    notice.value = '';
    conflict.value = false;
    editing.value = member;
}

function onSaved(member: ContentStaffMember): void {
    editing.value = null;
    notice.value = t('staff.change.saved', { name: nameOf(member) });
    void run();
}

function onConflict(): void {
    editing.value = null;
    conflict.value = true;
    void run();
}

onBeforeRouteLeave(() => {
    credentials.value = null;
});

onBeforeUnmount(() => {
    credentials.value = null;
});

onMounted(run);
</script>

<template>
    <PanelLayout :title="t('staff.title')" :lede="t('staff.lede')" :nav="nav" :nav-label="t('admin.navLabel')">
        <template v-if="canManage && !adding" #actions>
            <button ref="addButton" type="button" class="btn btn--brand" @click="openForm">
                {{ t('staff.add') }}
            </button>
        </template>

        <PanelAlert v-if="notice" tone="success" :message="notice" />
        <PanelAlert v-if="conflict" tone="warning" :message="t('staff.change.conflict')" />

        <ContentStaffForm v-if="canManage && adding" @created="onCreated" @cancel="closeForm" />

        <form class="panel-card" role="search" novalidate @submit.prevent="apply">
            <div class="p-filters">
                <FormField v-slot="{ id }" :label="t('staff.filters.search')">
                    <input
                        :id="id"
                        v-model="filters.q"
                        class="p-field__control"
                        type="search"
                        name="q"
                        maxlength="100"
                    />
                </FormField>
                <FormField v-slot="{ id }" :label="t('staff.filters.status')">
                    <select :id="id" v-model="filters.status" class="p-field__control" name="status">
                        <option v-for="status in STATUSES" :key="status" :value="status">
                            {{ status === 'all' ? t('panel.common.all') : t(`staff.filters.${status}`) }}
                        </option>
                    </select>
                </FormField>
            </div>
            <div class="p-actions">
                <button type="submit" class="btn btn--brand btn--sm">{{ t('panel.common.applyFilters') }}</button>
            </div>
        </form>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="page">
                <p v-if="page.data.length === 0" class="p-empty">{{ t('staff.empty') }}</p>
                <div v-else v-scroll-region class="data-table-wrap">
                    <table class="data-table">
                        <caption class="sr-only">
                            {{
                                t('staff.title')
                            }}
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ t('staff.columns.name') }}</th>
                                <th scope="col">{{ t('staff.columns.roles') }}</th>
                                <th scope="col">{{ t('staff.columns.status') }}</th>
                                <th scope="col">{{ t('staff.columns.created') }}</th>
                                <th v-if="canManage" scope="col">{{ t('staff.columns.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="member in page.data" :key="member.user_id">
                                <td>
                                    {{ nameOf(member) }}
                                    <span v-if="member.email" class="data-table__meta"
                                        >{{ t('staff.columns.email') }}: <span dir="ltr">{{ member.email }}</span></span
                                    >
                                </td>
                                <td>
                                    <ul v-if="member.roles.length" class="p-tags">
                                        <li v-for="role in member.roles" :key="role.key">
                                            <span class="status-badge status-badge--info">{{
                                                t(`staff.roles.${role.key}`)
                                            }}</span>
                                            <span class="data-table__meta">{{
                                                t('staff.grantedOn', { date: formatDate(role.granted_at) })
                                            }}</span>
                                        </li>
                                    </ul>
                                    <span v-else class="p-note">{{ t('staff.noRoles') }}</span>
                                </td>
                                <td>
                                    <span
                                        class="status-badge"
                                        :class="{
                                            'status-badge--success': member.account_status === 'active',
                                            'status-badge--warning': member.account_status === 'suspended',
                                        }"
                                        >{{ t(`staff.accountStatus.${member.account_status}`) }}</span
                                    >
                                    <span v-if="member.awaiting_first_sign_in" class="data-table__meta">{{
                                        t('staff.awaitingFirstSignIn')
                                    }}</span>
                                </td>
                                <td class="data-table__nowrap">{{ formatDate(member.created_at) }}</td>
                                <td v-if="canManage">
                                    <button
                                        type="button"
                                        class="btn btn--ghost btn--sm"
                                        :aria-label="t('staff.change.buttonFor', { name: nameOf(member) })"
                                        @click="openRoles(member)"
                                    >
                                        {{ t('staff.change.button') }}
                                    </button>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <PaginationNav v-if="page.meta.last_page > 1" :meta="page.meta" @page="go" />
            </template>
        </LoadState>

        <ContentStaffRolesDialog :member="editing" @close="editing = null" @saved="onSaved" @conflict="onConflict" />
        <TemporaryPasswordReveal :credentials="credentials" :name="createdName" @close="closeCredentials" />
    </PanelLayout>
</template>
