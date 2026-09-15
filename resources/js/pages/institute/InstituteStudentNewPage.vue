<script setup lang="ts">
/**
 * An Institute Admin creates a student account, optionally with a guardian,
 * in one server transaction. The server generates the username and the
 * temporary passwords; each password is shown once, one after the other, and
 * kept only in this page's memory until its dialog closes. An existing
 * guardian account is invited instead and must accept; it never changes.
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
const nav = useInstituteNav(instituteId);

const form = ref<HTMLFormElement | null>(null);
const studentName = ref('');
const withGuardian = ref(false);
const guardian = reactive(emptyGuardianDraft());
const currentPassword = ref('');
const errors = ref<Record<string, string>>({});
const alert = ref('');
const busy = ref(false);
const reveals = shallowRef<{ name: string; credentials: TemporaryCredentials }[]>([]);
const result = ref<{
    name: string;
    username: string;
    guardian: { name: string; state: 'created' | 'invited' } | null;
} | null>(null);

const reveal = computed(() => reveals.value[0] ?? null);

const routeScope = useRouteScope('instituteId');

function resetForm(): void {
    studentName.value = '';
    withGuardian.value = false;
    Object.assign(guardian, emptyGuardianDraft());
    currentPassword.value = '';
    errors.value = {};
    alert.value = '';
    reveals.value = [];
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
    const local: Record<string, string> = withGuardian.value ? guardianDraftErrors(guardian, t) : {};

    if (studentName.value.trim() === '') {
        local.display_name = t('guardians.accounts.required');
    }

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
        const created = await api.createStudentAccount(instituteId.value, {
            current_password: currentPassword.value,
            display_name: studentName.value.trim(),
            locale: localeStore.locale,
            guardian: withGuardian.value ? guardianPayload(guardian) : null,
        });
        if (!stillCurrent()) {
            return;
        }
        const name = created.membership.user.display_name ?? studentName.value.trim();
        const guardianName = guardian.display_name.trim();

        result.value = {
            name,
            username: created.username,
            guardian: created.guardian ? { name: guardianName, state: created.guardian.state } : null,
        };
        reveals.value = [
            { name, credentials: created.credentials },
            ...(created.guardian?.credentials
                ? [{ name: guardianName, credentials: created.guardian.credentials }]
                : []),
        ];
        studentName.value = '';
        withGuardian.value = false;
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

function closeReveal(): void {
    reveals.value = reveals.value.slice(1);
}

onBeforeRouteLeave(() => {
    reveals.value = [];
});

onBeforeUnmount(() => {
    reveals.value = [];
});
</script>

<template>
    <PanelLayout
        :title="t('guardians.accounts.title')"
        :lede="t('guardians.accounts.lede')"
        :nav="nav"
        :nav-label="t('institute.navLabel')"
    >
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'institute-student-applications', params: { instituteId } }">{{
                t('guardians.accounts.back')
            }}</RouterLink>
        </template>

        <template v-if="result">
            <PanelAlert
                tone="success"
                :message="t('guardians.accounts.created', { name: result.name, username: result.username })"
            >
                <RouterLink :to="{ name: 'institute-members', params: { instituteId } }">{{
                    t('guardians.accounts.viewMembers')
                }}</RouterLink>
            </PanelAlert>
            <PanelAlert
                v-if="result.guardian"
                :tone="result.guardian.state === 'created' ? 'success' : 'info'"
                :message="
                    t(
                        result.guardian.state === 'created'
                            ? 'guardians.accounts.guardianCreated'
                            : 'guardians.accounts.guardianInvited',
                        { name: result.guardian.name },
                    )
                "
            />
        </template>
        <PanelAlert v-if="alert" :message="alert" />

        <form ref="form" class="p-form" novalidate @submit.prevent="submit">
            <section class="panel-card" aria-labelledby="student-account-student">
                <h2 id="student-account-student" class="panel-card__title">
                    {{ t('guardians.accounts.studentHeading') }}
                </h2>
                <FormField
                    v-slot="{ id, describedBy, invalid }"
                    :label="t('guardians.accounts.studentName')"
                    :error="errors.display_name"
                >
                    <input
                        :id="id"
                        v-model="studentName"
                        class="p-field__control"
                        type="text"
                        name="display_name"
                        autocomplete="off"
                        maxlength="120"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid ? 'true' : undefined"
                    />
                </FormField>
                <label class="p-check">
                    <input v-model="withGuardian" type="checkbox" name="with_guardian" />
                    <span>{{ t('guardians.accounts.withGuardian') }}</span>
                </label>
            </section>

            <section v-if="withGuardian" class="panel-card" aria-labelledby="student-account-guardian">
                <h2 id="student-account-guardian" class="panel-card__title">
                    {{ t('guardians.accounts.guardianHeading') }}
                </h2>
                <PanelAlert tone="info" :message="t('guardians.accounts.existingNote')" />
                <GuardianAccountFields :draft="guardian" :errors="errors" />
            </section>

            <section class="panel-card" aria-labelledby="student-account-confirm">
                <h2 id="student-account-confirm" class="panel-card__title">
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
                    {{ busy ? t('guardians.accounts.submitting') : t('guardians.accounts.submit') }}
                </button>
            </div>
        </form>

        <TemporaryPasswordReveal
            :key="reveals.length"
            :credentials="reveal?.credentials ?? null"
            :name="reveal?.name ?? ''"
            @close="closeReveal"
        />
    </PanelLayout>
</template>
