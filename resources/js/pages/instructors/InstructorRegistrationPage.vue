<script setup lang="ts">
/**
 * New visitors create their own account and apply to teach at an approved
 * institute. An existing phone or email is never attached to a new
 * application; the person signs in and applies from their account instead.
 * The account has no institute access until an Institute Admin approves.
 */
import { nextTick, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRouter } from 'vue-router';

import type { InstructorApplicationDraft } from '@/api/instructors';
import FormField from '@/components/panel/FormField.vue';
import InstructorApplicationForm from '@/components/panel/InstructorApplicationForm.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useInstructorApi } from '@/composables/useInstructorApi';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { useLocaleStore } from '@/stores/locale';
import { errorMessageOf, fieldErrorsOf } from '@/utils/apiErrors';
import { emptyInstructorDraft, instructorDraftErrors, instructorDraftPayload } from '@/utils/instructors';

type AccountField = 'display_name' | 'phone' | 'email' | 'password' | 'password_confirmation';

const ACCOUNT_FIELDS: {
    name: AccountField;
    type: 'text' | 'tel' | 'email' | 'password';
    autocomplete: string;
    ltr?: boolean;
    hint?: string;
}[] = [
    { name: 'display_name', type: 'text', autocomplete: 'name' },
    { name: 'phone', type: 'tel', autocomplete: 'tel', ltr: true, hint: 'panel.hints.signInIdentifier' },
    { name: 'email', type: 'email', autocomplete: 'email', ltr: true },
    { name: 'password', type: 'password', autocomplete: 'new-password', hint: 'panel.hints.password' },
    { name: 'password_confirmation', type: 'password', autocomplete: 'new-password' },
];

const { t } = useI18n();
const router = useRouter();
const auth = useAuthStore();
const localeStore = useLocaleStore();
const api = useInstructorApi();

const form = ref<HTMLFormElement | null>(null);
const account = reactive<Record<AccountField, string>>({
    display_name: '',
    phone: '',
    email: '',
    password: '',
    password_confirmation: '',
});
const draft = reactive<InstructorApplicationDraft>(emptyInstructorDraft());
const errors = ref<Record<string, string>>({});
const alert = ref('');
const busy = ref(false);

async function focusFirstError(): Promise<void> {
    await nextTick();
    form.value?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus();
}

async function submit(): Promise<void> {
    alert.value = '';
    const local = instructorDraftErrors(draft, t);

    if (account.phone.trim() === '' && account.email.trim() === '') {
        local.phone = t('applications.registration.identifierRequired');
    }

    if (account.password !== account.password_confirmation) {
        local.password_confirmation = t('applications.registration.passwordMismatch');
    }

    errors.value = local;

    if (Object.keys(local).length > 0) {
        alert.value = t('panel.errors.validation');
        await focusFirstError();

        return;
    }

    busy.value = true;

    try {
        const result = await api.register({
            ...instructorDraftPayload(draft),
            display_name: account.display_name,
            phone: account.phone.trim() || null,
            email: account.email.trim() || null,
            password: account.password,
            password_confirmation: account.password_confirmation,
            locale: localeStore.locale,
        });

        await auth.bootstrap(true);
        await router.replace({ name: 'instructor-application', params: { applicationId: result.application.id } });
    } catch (error) {
        const fieldErrors = fieldErrorsOf(error);

        if (fieldErrors.identifier) {
            fieldErrors.phone = fieldErrors.identifier;
        }

        errors.value = fieldErrors;
        alert.value = fieldErrors.identifier ?? errorMessageOf(error, t);
        await focusFirstError();
    } finally {
        account.password = '';
        account.password_confirmation = '';
        busy.value = false;
    }
}
</script>

<template>
    <PanelLayout :title="t('instructors.registration.title')" :lede="t('instructors.registration.lede')">
        <PanelAlert v-if="alert" :message="alert" />

        <form ref="form" class="p-form" novalidate @submit.prevent="submit">
            <section class="panel-card" aria-labelledby="instructor-registration-account">
                <h2 id="instructor-registration-account" class="panel-card__title">
                    {{ t('instructors.registration.accountHeading') }}
                </h2>
                <p class="panel-card__lede">{{ t('instructors.registration.accountNote') }}</p>

                <div class="p-form__grid">
                    <FormField
                        v-for="field in ACCOUNT_FIELDS"
                        :key="field.name"
                        v-slot="{ id, describedBy, invalid }"
                        :label="t(`panel.fields.${field.name}`)"
                        :hint="field.hint ? t(field.hint) : ''"
                        :error="errors[field.name]"
                        :full="field.name === 'display_name'"
                    >
                        <input
                            :id="id"
                            v-model="account[field.name]"
                            class="p-field__control"
                            :type="field.type"
                            :name="field.name"
                            :autocomplete="field.autocomplete"
                            :dir="field.ltr ? 'ltr' : undefined"
                            :aria-describedby="describedBy"
                            :aria-invalid="invalid ? 'true' : undefined"
                            :maxlength="field.name === 'display_name' ? 120 : 254"
                        />
                    </FormField>
                </div>

                <p class="p-note">
                    {{ t('instructors.registration.haveAccount') }}
                    <RouterLink :to="{ name: 'staff-login', query: { redirect: '/instructor/applications/new' } }">{{
                        t('instructors.registration.signIn')
                    }}</RouterLink>
                </p>
            </section>

            <section class="panel-card" aria-labelledby="instructor-registration-application">
                <h2 id="instructor-registration-application" class="panel-card__title">
                    {{ t('instructors.registration.applicationHeading') }}
                </h2>
                <InstructorApplicationForm :draft="draft" :errors="errors" />
            </section>

            <div class="p-actions">
                <button
                    type="submit"
                    class="btn btn--brand btn--lg"
                    :disabled="busy"
                    :aria-busy="busy ? 'true' : undefined"
                >
                    {{ busy ? t('instructors.registration.submitting') : t('instructors.registration.submit') }}
                </button>
            </div>
        </form>
    </PanelLayout>
</template>
