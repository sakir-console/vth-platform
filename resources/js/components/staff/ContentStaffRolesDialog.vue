<script setup lang="ts">
/**
 * Changes the content roles of one staff account. Only the roles that differ
 * from what the list showed are sent, pinned to the member's `revision`, so a
 * change made elsewhere in the meantime is refused (409) instead of being
 * overwritten; the page then reloads the list. The admin's own password is
 * cleared after every attempt.
 */
import { computed, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';

import { ApiError } from '@/api';
import { CONTENT_ROLE_KEYS, type ContentRoleKey, type ContentStaffMember } from '@/api/contentStaff';
import ConfirmDialog from '@/components/panel/ConfirmDialog.vue';
import FormField from '@/components/panel/FormField.vue';
import { useContentStaffApi } from '@/composables/useContentStaffApi';
import { errorMessageOf } from '@/utils/apiErrors';

const props = defineProps<{ member: ContentStaffMember | null }>();
const emit = defineEmits<{ close: []; saved: [member: ContentStaffMember]; conflict: [] }>();

const { t } = useI18n();
const api = useContentStaffApi();

const selected = ref<ContentRoleKey[]>([]);
const currentPassword = ref('');
const passwordError = ref('');
const dialogError = ref('');
const busy = ref(false);
const legendId = useId();

const name = computed(() => props.member?.display_name ?? t('staff.unnamed'));

watch(
    () => props.member,
    (member) => {
        selected.value = member ? member.roles.map((role) => role.key) : [];
        currentPassword.value = '';
        passwordError.value = '';
        dialogError.value = '';
    },
    { immediate: true },
);

/** Only the roles whose state differs from the listed member; unlisted roles stay untouched. */
function changesOf(member: ContentStaffMember): Partial<Record<ContentRoleKey, boolean>> {
    const held = new Set(member.roles.map((role) => role.key));

    return Object.fromEntries(
        CONTENT_ROLE_KEYS.filter((key) => held.has(key) !== selected.value.includes(key)).map((key) => [
            key,
            selected.value.includes(key),
        ]),
    );
}

/** Only the refusal this dialog can explain is worded here; everything else uses the shared wording. */
function messageOf(failure: unknown): string {
    if (failure instanceof ApiError && failure.code === 'platform_role.target_ineligible') {
        return t('staff.errors.targetIneligible');
    }

    return errorMessageOf(failure, t);
}

async function save(): Promise<void> {
    const member = props.member;

    if (member === null || busy.value) {
        return;
    }

    passwordError.value = '';
    dialogError.value = '';
    const changes = changesOf(member);

    if (Object.keys(changes).length === 0) {
        dialogError.value = t('staff.change.noChanges');

        return;
    }

    if (currentPassword.value === '') {
        passwordError.value = t('staff.form.passwordRequired');

        return;
    }

    busy.value = true;

    try {
        const updated = await api.updateRoles(member.user_id, {
            current_password: currentPassword.value,
            revision: member.revision,
            changes,
        });
        emit('saved', updated);
    } catch (failure) {
        if (failure instanceof ApiError && failure.code === 'resource.conflict') {
            emit('conflict');

            return;
        }

        if (failure instanceof ApiError && failure.code === 'auth.current_password_incorrect') {
            passwordError.value = errorMessageOf(failure, t);
        }

        dialogError.value = messageOf(failure);
    } finally {
        currentPassword.value = '';
        busy.value = false;
    }
}
</script>

<template>
    <ConfirmDialog
        :open="member !== null"
        :title="t('staff.change.title', { name })"
        :text="t('staff.change.text')"
        :confirm-label="t('staff.change.save')"
        :busy="busy"
        :error="dialogError"
        @close="emit('close')"
        @confirm="save"
    >
        <fieldset class="p-choice p-choice--stacked" :aria-labelledby="legendId">
            <legend :id="legendId">{{ t('staff.form.roles') }}</legend>
            <label v-for="role in CONTENT_ROLE_KEYS" :key="role">
                <input v-model="selected" type="checkbox" :name="`role_${role}`" :value="role" />
                <span>{{ t(`staff.roles.${role}`) }}</span>
            </label>
        </fieldset>

        <FormField
            v-slot="{ id, describedBy, invalid }"
            :label="t('staff.form.currentPassword')"
            :hint="t('staff.form.currentPasswordHint')"
            :error="passwordError"
        >
            <input
                :id="id"
                v-model="currentPassword"
                class="p-field__control"
                type="password"
                name="current_password"
                autocomplete="current-password"
                maxlength="1024"
                :aria-describedby="describedBy"
                :aria-invalid="invalid ? 'true' : undefined"
            />
        </FormField>
    </ConfirmDialog>
</template>
