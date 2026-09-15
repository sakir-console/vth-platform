<script setup lang="ts">
/**
 * Delegable permissions of one Instructor for an Institute Admin. Only the
 * permissions changed here are sent; a saved permission whose feature is off
 * is shown as paused and stays saved unless it is removed explicitly. The save
 * is pinned to the revision read; a conflict reloads the latest permissions.
 */
import { computed, onMounted, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';

import { ApiError } from '@/api';
import { type MemberPermission, permissionSlug } from '@/api/features';
import ConfirmDialog from '@/components/panel/ConfirmDialog.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useDateFormat } from '@/composables/useDateFormat';
import { useFeatureApi } from '@/composables/useFeatureApi';
import { useLoader } from '@/composables/useLoader';
import { useInstituteNav } from '@/composables/usePanelNav';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { errorMessageOf } from '@/utils/apiErrors';

const { t } = useI18n();
const { formatDate } = useDateFormat();
const route = useRoute();
const api = useFeatureApi();
const baseId = useId();

const instituteId = computed(() => String(route.params.instituteId));
const membershipId = computed(() => String(route.params.membershipId));
const nav = useInstituteNav(instituteId);
const { data, loading, error, run, sameScope } = useLoader(
    (signal) => api.memberPermissions(instituteId.value, membershipId.value, signal),
    {
        scope: useRouteScope('instituteId', 'membershipId'),
        reset: () => {
            draft.value = {};
            confirming.value = false;
            dialogError.value = '';
            alert.value = '';
            notice.value = '';
        },
    },
);

const draft = ref<Record<string, boolean>>({});
const confirming = ref(false);
const busy = ref(false);
const dialogError = ref('');
const alert = ref('');
const notice = ref('');
const noticeTone = ref<'success' | 'warning'>('success');

watch(data, (value) => {
    draft.value = Object.fromEntries(
        (value?.permissions ?? []).map((permission) => [permission.key, permission.granted]),
    );
});

const changes = computed<Record<string, boolean>>(() =>
    Object.fromEntries(
        (data.value?.permissions ?? [])
            .filter((permission) => draft.value[permission.key] !== permission.granted)
            .map((permission) => [permission.key, draft.value[permission.key] === true]),
    ),
);

function label(key: string): string {
    return t(`features.permissions.${permissionSlug(key)}`);
}

const grantList = computed(() =>
    Object.entries(changes.value)
        .filter(([, granted]) => granted)
        .map(([key]) => label(key))
        .join(', '),
);
const revokeList = computed(() =>
    Object.entries(changes.value)
        .filter(([, granted]) => !granted)
        .map(([key]) => label(key))
        .join(', '),
);

/** A permission of a disabled feature cannot be given, but a saved one can still be removed. */
function locked(permission: MemberPermission): boolean {
    return !data.value?.can_manage || (!permission.feature_enabled && !permission.granted);
}

function state(permission: MemberPermission): string {
    const feature = permission.feature ? t(`features.names.${permission.feature}`) : '';

    if (!permission.feature_enabled) {
        return t(
            permission.granted
                ? 'features.memberPermissions.featurePaused'
                : 'features.memberPermissions.featureOffNew',
            {
                feature,
            },
        );
    }

    if (!permission.granted) {
        return t('features.memberPermissions.notGranted');
    }

    return permission.effective
        ? t('features.memberPermissions.effective', {
              name: permission.granted_by?.display_name ?? t('institute.members.unnamed'),
              date: formatDate(permission.granted_at),
          })
        : t('features.memberPermissions.notEffective');
}

function openConfirm(): void {
    alert.value = '';
    notice.value = '';

    if (Object.keys(changes.value).length === 0) {
        alert.value = t('features.memberPermissions.noChanges');

        return;
    }

    dialogError.value = '';
    confirming.value = true;
}

async function save(): Promise<void> {
    const stillCurrent = sameScope();
    const current = data.value;

    if (current === null) {
        return;
    }

    busy.value = true;
    dialogError.value = '';

    try {
        const updated = await api.updateMemberPermissions(
            instituteId.value,
            membershipId.value,
            current.revision,
            changes.value,
        );
        if (!stillCurrent()) {
            return;
        }
        data.value = updated;
        confirming.value = false;
        noticeTone.value = 'success';
        notice.value = t('features.memberPermissions.saved');
    } catch (failure) {
        if (!stillCurrent()) {
            return;
        }
        if (failure instanceof ApiError && failure.code === 'resource.conflict') {
            confirming.value = false;
            noticeTone.value = 'warning';
            notice.value = t('features.memberPermissions.conflict');
            await run();
        } else {
            dialogError.value = errorMessageOf(failure, t);
        }
    } finally {
        busy.value = false;
    }
}

onMounted(run);
</script>

<template>
    <PanelLayout
        :title="t('features.memberPermissions.title')"
        :lede="t('features.memberPermissions.lede')"
        :nav="nav"
        :nav-label="t('institute.navLabel')"
    >
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'institute-members', params: { instituteId } }">{{
                t('features.memberPermissions.back')
            }}</RouterLink>
        </template>

        <PanelAlert v-if="notice" :tone="noticeTone" :message="notice" />
        <PanelAlert v-if="alert" tone="info" :message="alert" />

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="data">
                <section class="panel-card" aria-labelledby="member-permissions-heading">
                    <h2 id="member-permissions-heading" class="panel-card__title">
                        {{ data.membership.user.display_name ?? t('institute.members.unnamed') }}
                    </h2>
                    <p class="p-note">{{ data.membership.roles.map((role) => t(`panel.roles.${role}`)).join(', ') }}</p>

                    <PanelAlert v-if="data.self" tone="info" :message="t('features.memberPermissions.self')" />
                    <PanelAlert
                        v-else-if="!data.eligible"
                        tone="info"
                        :message="t('features.memberPermissions.notEligible')"
                    />
                    <PanelAlert
                        v-else-if="!data.can_manage"
                        tone="info"
                        :message="t('features.memberPermissions.readOnly')"
                    />

                    <form class="p-form" novalidate @submit.prevent="openConfirm">
                        <fieldset class="p-field">
                            <legend class="p-field__label">{{ t('features.memberPermissions.legend') }}</legend>
                            <div v-for="(permission, index) in data.permissions" :key="permission.key" class="p-field">
                                <label class="p-check">
                                    <input
                                        v-model="draft[permission.key]"
                                        type="checkbox"
                                        :name="permission.key"
                                        :disabled="locked(permission)"
                                        :aria-describedby="`${baseId}-${index}`"
                                    />
                                    <span>{{ label(permission.key) }}</span>
                                </label>
                                <p :id="`${baseId}-${index}`" class="p-note">
                                    {{
                                        permission.feature
                                            ? t(`features.names.${permission.feature}`)
                                            : t('features.memberPermissions.core')
                                    }}
                                    · {{ state(permission) }}
                                </p>
                            </div>
                        </fieldset>
                        <div v-if="data.can_manage" class="p-actions">
                            <button
                                type="submit"
                                class="btn btn--brand"
                                :disabled="busy"
                                :aria-busy="busy ? 'true' : undefined"
                            >
                                {{
                                    busy ? t('features.memberPermissions.saving') : t('features.memberPermissions.save')
                                }}
                            </button>
                        </div>
                    </form>
                </section>
            </template>
        </LoadState>

        <ConfirmDialog
            :open="confirming"
            :title="t('features.memberPermissions.confirmTitle')"
            :text="t('features.memberPermissions.confirmText')"
            :confirm-label="t('features.memberPermissions.confirm')"
            :busy="busy"
            :error="dialogError"
            @close="confirming = false"
            @confirm="save"
        >
            <p v-if="grantList">{{ t('features.memberPermissions.grants', { list: grantList }) }}</p>
            <p v-if="revokeList">{{ t('features.memberPermissions.revokes', { list: revokeList }) }}</p>
        </ConfirmDialog>
    </PanelLayout>
</template>
