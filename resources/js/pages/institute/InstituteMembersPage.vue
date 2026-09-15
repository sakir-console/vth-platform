<script setup lang="ts">
/**
 * Members of the institute in the URL. With the reissue permission, an
 * Institute Admin may replace the unused temporary password of an instructor
 * account this institute created; the server decides eligibility under lock
 * and the new password is shown once.
 */
import { computed, onBeforeUnmount, onMounted, ref, shallowRef } from 'vue';
import { useI18n } from 'vue-i18n';
import { onBeforeRouteLeave, useRoute } from 'vue-router';

import type { InstituteMember } from '@/api/institutes';
import type { TemporaryCredentials } from '@/api/instructors';
import ConfirmDialog from '@/components/panel/ConfirmDialog.vue';
import FormField from '@/components/panel/FormField.vue';
import LoadState from '@/components/panel/LoadState.vue';
import MemberTable from '@/components/panel/MemberTable.vue';
import StudentGuardiansDialog from '@/components/panel/StudentGuardiansDialog.vue';
import TemporaryPasswordReveal from '@/components/panel/TemporaryPasswordReveal.vue';
import { useInstituteApi } from '@/composables/useInstituteApi';
import { useInstructorApi } from '@/composables/useInstructorApi';
import { useLoader } from '@/composables/useLoader';
import { useInstituteNav } from '@/composables/usePanelNav';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { errorMessageOf } from '@/utils/apiErrors';

const { t } = useI18n();
const route = useRoute();
const auth = useAuthStore();
const api = useInstituteApi();
const instructorApi = useInstructorApi();

const id = computed(() => String(route.params.instituteId));
const nav = useInstituteNav(id);
const guardianInstituteId = computed(() =>
    auth.hasInstitutePermission(id.value, 'institute.guardian_accounts.create') ? id.value : null,
);
const permissionsInstituteId = computed(() =>
    auth.hasInstitutePermission(id.value, 'institute.instructor_permissions.view') ? id.value : null,
);
const {
    data: members,
    loading,
    error,
    run,
    sameScope,
} = useLoader((signal) => api.getMembers(id.value, signal), {
    scope: useRouteScope('instituteId'),
    reset: () => {
        target.value = null;
        currentPassword.value = '';
        reissueError.value = '';
        credentials.value = null;
        credentialsName.value = '';
        guardiansOf.value = null;
    },
});

const target = ref<InstituteMember | null>(null);
const currentPassword = ref('');
const reissuing = ref(false);
const reissueError = ref('');
const credentials = shallowRef<TemporaryCredentials | null>(null);
const credentialsName = ref('');
const guardiansOf = ref<InstituteMember | null>(null);

function openReissue(member: InstituteMember): void {
    target.value = member;
    currentPassword.value = '';
    reissueError.value = '';
}

function closeReissue(): void {
    target.value = null;
    currentPassword.value = '';
}

async function reissue(): Promise<void> {
    const stillCurrent = sameScope();
    const member = target.value;

    if (member === null) {
        return;
    }

    if (currentPassword.value === '') {
        reissueError.value = t('instructors.accounts.passwordRequired');

        return;
    }

    reissuing.value = true;
    reissueError.value = '';

    try {
        const result = await instructorApi.reissueTemporaryPassword(id.value, member.id, currentPassword.value);
        if (!stillCurrent()) {
            return;
        }
        credentialsName.value = member.user.display_name ?? t('institute.members.unnamed');
        target.value = null;
        credentials.value = result.credentials;
    } catch (failure) {
        if (!stillCurrent()) {
            return;
        }
        reissueError.value = errorMessageOf(failure, t);
    } finally {
        currentPassword.value = '';
        reissuing.value = false;
    }
}

function closeCredentials(): void {
    credentials.value = null;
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
    <PanelLayout
        :title="t('institute.members.title')"
        :lede="t('institute.members.lede')"
        :nav="nav"
        :nav-label="t('institute.navLabel')"
    >
        <LoadState :loading="loading" :error="error" @retry="run">
            <MemberTable
                v-if="members"
                :members="members"
                :guardian-institute-id="guardianInstituteId"
                :permissions-institute-id="permissionsInstituteId"
                :current-user-id="auth.user?.id ?? null"
                @reissue="openReissue"
                @view-guardians="guardiansOf = $event"
            />
        </LoadState>

        <StudentGuardiansDialog :institute-id="id" :member="guardiansOf" @close="guardiansOf = null" />

        <ConfirmDialog
            :open="target !== null"
            :title="t('instructors.credentials.reissueTitle')"
            :text="t('instructors.credentials.reissueText')"
            :confirm-label="t('instructors.credentials.reissueConfirm')"
            :busy="reissuing"
            :error="reissueError"
            @close="closeReissue"
            @confirm="reissue"
        >
            <FormField
                v-slot="{ id: fieldId, describedBy }"
                :label="t('instructors.accounts.currentPassword')"
                :hint="t('instructors.accounts.currentPasswordHint')"
            >
                <input
                    :id="fieldId"
                    v-model="currentPassword"
                    class="p-field__control"
                    type="password"
                    name="current_password"
                    autocomplete="current-password"
                    maxlength="1024"
                    required
                    :aria-describedby="describedBy"
                />
            </FormField>
        </ConfirmDialog>

        <TemporaryPasswordReveal :credentials="credentials" :name="credentialsName" @close="closeCredentials" />
    </PanelLayout>
</template>
