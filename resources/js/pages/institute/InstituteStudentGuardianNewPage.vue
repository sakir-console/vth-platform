<script setup lang="ts">
/**
 * An Institute Admin adds a guardian to an active student member of the
 * institute. New details create a guardian account with a temporary password
 * shown once; details of an existing account send an invitation the person
 * must accept, without changing that account.
 */
import { computed, nextTick, onBeforeUnmount, reactive, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { onBeforeRouteLeave, RouterLink, useRoute } from 'vue-router';

import { ApiError } from '@/api';
import type { TemporaryCredentials } from '@/api/instructors';
import FormField from '@/components/panel/FormField.vue';
import GuardianAccountFields from '@/components/panel/GuardianAccountFields.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import TemporaryPasswordReveal from '@/components/panel/TemporaryPasswordReveal.vue';
import { useGuardianApi } from '@/composables/useGuardianApi';
import { useInstituteNav } from '@/composables/usePanelNav';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useLocaleStore } from '@/stores/locale';
import { errorMessageOf, fieldErrorsOf } from '@/utils/apiErrors';
import { emptyGuardianDraft, guardianDraftErrors, guardianPayload } from '@/utils/guardians';

const { t } = useI18n();
const route = useRoute();
const localeStore = useLocaleStore();
const api = useGuardianApi();

const instituteId = computed(() => String(route.params.instituteId));
const membershipId = computed(() => String(route.params.membershipId));
const nav = useInstituteNav(instituteId);

const form = ref<HTMLFormElement | null>(null);
const guardian = reactive(emptyGuardianDraft());
const currentPassword = ref('');
const errors = ref<Record<string, string>>({});
const alert = ref('');
const busy = ref(false);
const credentials = shallowRef<TemporaryCredentials | null>(null);
const result = ref<{ name: string; state: 'created' | 'invited' } | null>(null);

const routeScope = useRouteScope('instituteId', 'membershipId');

function resetForm(): void {
    Object.assign(guardian, emptyGuardianDraft());
    currentPassword.value = '';
    errors.value = {};
    alert.value = '';
    credentials.value = null;
    result.value = null;
}

// Another institute or student in the same page: nothing typed or revealed for the previous one stays.
watch(
    routeScope,
    (next) => {
        if (next !== null) {
            resetForm();
        }
    },
    { flush: 'sync' },
);

async function focusFirstError(): Promise<void> {
    await nextTick();
    form.value?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus();
}

async function submit(): Promise<void> {
    const startedFor = routeScope();
    const stillCurrent = () => routeScope() === startedFor;
    alert.value = '';
    result.value = null;
    const local = guardianDraftErrors(guardian, t);

    if (currentPassword.value === '') {
        local.current_password = t('guardians.accounts.passwordRequired');
    }

    errors.value = local;

    if (Object.keys(local).length > 0) {
        alert.value = t('panel.errors.validation');
        await focusFirstError();

        return;
    }

    busy.value = true;

    try {
        const added = await api.addGuardian(
            instituteId.value,
            membershipId.value,
            currentPassword.value,
            localeStore.locale,
            guardianPayload(guardian),
        );
        if (!stillCurrent()) {
            return;
        }

        result.value = { name: guardian.display_name.trim(), state: added.state };
        credentials.value = added.credentials;
        Object.assign(guardian, emptyGuardianDraft());
    } catch (failure) {
        if (!stillCurrent()) {
            return;
        }
        const fieldErrors = fieldErrorsOf(failure);

        if (failure instanceof ApiError && failure.code === 'auth.current_password_incorrect') {
            fieldErrors.current_password = errorMessageOf(failure, t);
        }

        errors.value = fieldErrors;
        alert.value = fieldErrors['guardian.phone'] ?? errorMessageOf(failure, t);
        await focusFirstError();
    } finally {
        currentPassword.value = '';
        busy.value = false;
    }
}

onBeforeRouteLeave(() => {
    credentials.value = null;
});

onBeforeUnmount(() => {
    credentials.value = null;
});
</script>

<template>
    <PanelLayout
        :title="t('guardians.addGuardian.title')"
        :lede="t('guardians.addGuardian.lede')"
        :nav="nav"
        :nav-label="t('institute.navLabel')"
    >
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'institute-members', params: { instituteId } }">{{
                t('guardians.addGuardian.back')
            }}</RouterLink>
        </template>

        <PanelAlert
            v-if="result"
            :tone="result.state === 'created' ? 'success' : 'info'"
            :message="
                t(
                    result.state === 'created'
                        ? 'guardians.accounts.guardianCreated'
                        : 'guardians.accounts.guardianInvited',
                    {
                        name: result.name,
                    },
                )
            "
        />
        <PanelAlert v-if="alert" :message="alert" />
        <PanelAlert tone="info" :message="t('guardians.accounts.existingNote')" />

        <form ref="form" class="p-form" novalidate @submit.prevent="submit">
            <section class="panel-card" aria-labelledby="add-guardian-person">
                <h2 id="add-guardian-person" class="panel-card__title">
                    {{ t('guardians.accounts.guardianHeading') }}
                </h2>
                <GuardianAccountFields :draft="guardian" :errors="errors" />
            </section>

            <section class="panel-card" aria-labelledby="add-guardian-confirm">
                <h2 id="add-guardian-confirm" class="panel-card__title">
                    {{ t('guardians.accounts.confirmHeading') }}
                </h2>
                <FormField
                    v-slot="{ id, describedBy, invalid }"
                    :label="t('guardians.accounts.currentPassword')"
                    :hint="t('guardians.accounts.currentPasswordHint')"
                    :error="errors.current_password"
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
            </section>

            <div class="p-actions">
                <button
                    type="submit"
                    class="btn btn--brand btn--lg"
                    :disabled="busy"
                    :aria-busy="busy ? 'true' : undefined"
                >
                    {{ busy ? t('guardians.addGuardian.submitting') : t('guardians.addGuardian.submit') }}
                </button>
            </div>
        </form>

        <TemporaryPasswordReveal :credentials="credentials" :name="result?.name ?? ''" @close="credentials = null" />
    </PanelLayout>
</template>
