<script setup lang="ts">
/**
 * Guardian links for the institute in the URL: link requests to verify or
 * reject, and verified guardians to revoke or make primary. Actions follow
 * the server's allowed_actions; the API re-checks the permission, status,
 * version, the child's membership and the guardian limit.
 */
import { computed, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute, useRouter } from 'vue-router';

import { GUARDIAN_LINK_STATUSES, type InstituteGuardianLink, type InstituteLinkDecision } from '@/api/guardians';
import ConfirmDialog from '@/components/panel/ConfirmDialog.vue';
import FormField from '@/components/panel/FormField.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PaginationNav from '@/components/panel/PaginationNav.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import StatusBadge from '@/components/panel/StatusBadge.vue';
import { useGuardianApi } from '@/composables/useGuardianApi';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useInstituteNav } from '@/composables/usePanelNav';
import { useRouteScope } from '@/composables/useRouteScope';
import { vScrollRegion } from '@/directives/scrollRegion';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { errorMessageOf, fieldErrorsOf } from '@/utils/apiErrors';

const MIN_LENGTH = 10;

const ACTIONS: {
    decision: InstituteLinkDecision;
    allowed: keyof InstituteGuardianLink['allowed_actions'];
    label: string;
}[] = [
    { decision: 'verify', allowed: 'verify', label: 'guardians.links.verify' },
    { decision: 'make-primary', allowed: 'make_primary', label: 'guardians.links.makePrimary' },
    { decision: 'reject', allowed: 'reject', label: 'guardians.links.reject' },
    { decision: 'revoke', allowed: 'revoke', label: 'guardians.links.revoke' },
];

const DIALOGS: Record<InstituteLinkDecision, { title: string; text: string }> = {
    verify: { title: 'guardians.links.dialogs.verifyTitle', text: 'guardians.links.dialogs.verifyText' },
    reject: { title: 'guardians.links.dialogs.rejectTitle', text: 'guardians.links.dialogs.rejectText' },
    revoke: { title: 'guardians.links.dialogs.revokeTitle', text: 'guardians.links.dialogs.revokeText' },
    'make-primary': {
        title: 'guardians.links.dialogs.makePrimaryTitle',
        text: 'guardians.links.dialogs.makePrimaryText',
    },
};

const { t } = useI18n();
const { formatNumber } = useLocaleFormat();
const route = useRoute();
const router = useRouter();
const api = useGuardianApi();

const id = computed(() => String(route.params.instituteId));
const nav = useInstituteNav(id);
const filters = reactive({ status: 'pending', q: '' });

function text(value: unknown): string {
    return typeof value === 'string' ? value : '';
}

const { data, loading, error, run, sameScope } = useLoader(
    (signal) =>
        api.linkQueue(
            id.value,
            {
                status: text(route.query.status) || 'pending',
                q: text(route.query.q) || undefined,
                page: Number(text(route.query.page) || 1),
            },
            signal,
        ),
    {
        scope: useRouteScope('instituteId'),
        reset: () => {
            target.value = null;
            dialogError.value = '';
            notice.value = '';
        },
    },
);

watch(
    () => route.query,
    (query) => {
        filters.status = text(query.status) || 'pending';
        filters.q = text(query.q);
        void run();
    },
    { immediate: true },
);

const target = ref<{ link: InstituteGuardianLink; decision: InstituteLinkDecision } | null>(null);
const reason = ref('');
const internalNote = ref('');
const busy = ref(false);
const dialogError = ref('');
const notice = ref('');

const needsReason = computed(() => target.value?.decision === 'reject' || target.value?.decision === 'revoke');

function apply(): void {
    const query = Object.fromEntries(
        Object.entries(filters).filter(([key, value]) => value !== '' && !(key === 'status' && value === 'pending')),
    );

    void router.replace({ query });
}

function go(page: number): void {
    void router.replace({ query: { ...route.query, page: String(page) } });
}

function guardianName(link: InstituteGuardianLink): string {
    return link.guardian.display_name ?? t('institute.members.unnamed');
}

function contacts(link: InstituteGuardianLink): string {
    return link.guardian.identities.map((identity) => identity.value).join(' · ');
}

function open(link: InstituteGuardianLink, decision: InstituteLinkDecision): void {
    target.value = { link, decision };
    reason.value = '';
    internalNote.value = '';
    dialogError.value = '';
    notice.value = '';
}

async function confirm(): Promise<void> {
    const stillCurrent = sameScope();
    const current = target.value;

    if (current === null) {
        return;
    }

    if (needsReason.value && reason.value.trim().length < MIN_LENGTH) {
        dialogError.value = t('guardians.links.dialogs.minLength', { min: formatNumber(MIN_LENGTH) });

        return;
    }

    busy.value = true;
    dialogError.value = '';

    try {
        await api.decideLink(
            id.value,
            current.link.id,
            current.decision,
            current.link.version,
            needsReason.value ? reason.value.trim() : null,
            needsReason.value ? internalNote.value.trim() || null : null,
        );
        if (!stillCurrent()) {
            return;
        }
        target.value = null;
        notice.value = t('guardians.links.done');
        await run();
    } catch (failure) {
        if (!stillCurrent()) {
            return;
        }
        dialogError.value = Object.values(fieldErrorsOf(failure))[0] ?? errorMessageOf(failure, t);
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <PanelLayout
        :title="t('guardians.links.title')"
        :lede="t('guardians.links.lede')"
        :nav="nav"
        :nav-label="t('institute.navLabel')"
    >
        <form class="panel-card p-filters" role="search" @submit.prevent="apply">
            <FormField v-slot="{ id: statusId }" :label="t('guardians.links.statusFilter')">
                <select :id="statusId" v-model="filters.status" class="p-field__control" name="status">
                    <option value="pending">{{ t('guardians.links.pending') }}</option>
                    <option v-for="status in GUARDIAN_LINK_STATUSES" :key="status" :value="status">
                        {{ t(`panel.status.guardianLink.${status}`) }}
                    </option>
                </select>
            </FormField>
            <FormField v-slot="{ id: searchId }" :label="t('guardians.links.search')">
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

        <PanelAlert v-if="notice" tone="success" :message="notice" />

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="data">
                <p v-if="data.data.length === 0" class="p-empty">{{ t('guardians.links.empty') }}</p>
                <div v-else v-scroll-region class="data-table-wrap">
                    <table class="data-table">
                        <caption class="sr-only">
                            {{
                                t('guardians.links.caption')
                            }}
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ t('guardians.links.columns.guardian') }}</th>
                                <th scope="col">{{ t('guardians.links.columns.student') }}</th>
                                <th scope="col">{{ t('guardians.links.columns.status') }}</th>
                                <th scope="col">{{ t('guardians.links.columns.actions') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="link in data.data" :key="link.id">
                                <td>
                                    {{ guardianName(link) }}
                                    <span class="data-table__meta" dir="ltr">{{ contacts(link) }}</span>
                                    <span class="data-table__meta">{{
                                        t(`guardians.relationship.${link.relationship}`)
                                    }}</span>
                                </td>
                                <td>
                                    <template v-if="link.student">
                                        {{ link.student.display_name ?? t('institute.members.unnamed') }}
                                        <span class="data-table__meta" dir="ltr">{{ link.student.username }}</span>
                                    </template>
                                    <template v-else-if="link.requested_student_username">
                                        {{
                                            t('guardians.links.requested', {
                                                username: link.requested_student_username,
                                            })
                                        }}
                                        <span v-if="link.status === 'pending_verification'" class="data-table__meta">{{
                                            t('guardians.links.studentNotFound')
                                        }}</span>
                                    </template>
                                    <span class="data-table__meta">{{
                                        t(`guardians.links.origin.${link.origin}`)
                                    }}</span>
                                </td>
                                <td>
                                    <StatusBadge kind="guardianLink" :status="link.status" />
                                    <span v-if="link.is_primary" class="data-table__meta">{{
                                        t('guardians.primary')
                                    }}</span>
                                    <span v-if="link.visible_reason" class="data-table__meta">{{
                                        t('guardians.links.reason', { reason: link.visible_reason })
                                    }}</span>
                                </td>
                                <td>
                                    <p v-if="link.own_link" class="p-note">{{ t('guardians.links.ownLink') }}</p>
                                    <div v-else class="p-actions">
                                        <template v-for="action in ACTIONS" :key="action.decision">
                                            <button
                                                v-if="link.allowed_actions[action.allowed]"
                                                type="button"
                                                class="btn btn--ghost btn--sm"
                                                :aria-label="
                                                    t('guardians.links.actionFor', {
                                                        action: t(action.label),
                                                        name: guardianName(link),
                                                    })
                                                "
                                                @click="open(link, action.decision)"
                                            >
                                                {{ t(action.label) }}
                                            </button>
                                        </template>
                                    </div>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <PaginationNav v-if="data.meta.last_page > 1" :meta="data.meta" @page="go" />
            </template>
        </LoadState>

        <ConfirmDialog
            :open="target !== null"
            :title="target ? t(DIALOGS[target.decision].title) : ''"
            :text="target ? t(DIALOGS[target.decision].text) : ''"
            :confirm-label="t('guardians.links.dialogs.confirm')"
            :busy="busy"
            :danger="needsReason"
            :error="dialogError"
            @close="target = null"
            @confirm="confirm"
        >
            <template v-if="needsReason">
                <FormField
                    v-slot="{ id: fieldId, describedBy }"
                    :label="t('guardians.links.dialogs.reason')"
                    :hint="t('guardians.links.dialogs.reasonHint', { min: formatNumber(MIN_LENGTH) })"
                >
                    <textarea
                        :id="fieldId"
                        v-model="reason"
                        class="p-field__control"
                        name="reason"
                        maxlength="500"
                        required
                        :aria-describedby="describedBy"
                    ></textarea>
                </FormField>
                <FormField
                    v-slot="{ id: fieldId, describedBy }"
                    :label="t('guardians.links.dialogs.internalNote')"
                    :hint="t('guardians.links.dialogs.internalNoteHint')"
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
            </template>
        </ConfirmDialog>
    </PanelLayout>
</template>
