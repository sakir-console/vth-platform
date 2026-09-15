<script setup lang="ts">
/**
 * New visitors create their own account and a draft application. Documents
 * and submission follow on the edit page. An existing phone or email is never
 * attached to a new application; the person signs in instead.
 */
import { nextTick, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRouter } from 'vue-router';

import { type ApplicationFields, emptyApplicationFields } from '@/api/institutes';
import FormField from '@/components/panel/FormField.vue';
import InstituteFieldsForm from '@/components/panel/InstituteFieldsForm.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useInstituteApi } from '@/composables/useInstituteApi';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { useLocaleStore } from '@/stores/locale';
import { errorMessageOf, fieldErrorsOf } from '@/utils/apiErrors';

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
const api = useInstituteApi();

const form = ref<HTMLFormElement | null>(null);
const account = reactive<Record<AccountField, string>>({
    display_name: '',
    phone: '',
    email: '',
    password: '',
    password_confirmation: '',
});
const fields = ref<ApplicationFields>(emptyApplicationFields());
const errors = ref<Record<string, string>>({});
const alert = ref('');
const busy = ref(false);

async function focusFirstError(): Promise<void> {
    await nextTick();
    form.value?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus();
}

async function submit(): Promise<void> {
    alert.value = '';
    const local: Record<string, string> = {};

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
            ...fields.value,
            display_name: account.display_name,
            phone: account.phone.trim() || null,
            email: account.email.trim() || null,
            password: account.password,
            password_confirmation: account.password_confirmation,
            locale: localeStore.locale,
        });

        await auth.bootstrap(true);
        await router.replace({ name: 'application-edit', params: { applicationId: result.application.id } });
    } catch (error) {
        const fieldErrors = fieldErrorsOf(error);

        if (fieldErrors.identifier) {
            fieldErrors.phone = fieldErrors.identifier;
        }

        errors.value = fieldErrors;
        alert.value = fieldErrors.identifier ?? errorMessageOf(error, t);
        account.password = '';
        account.password_confirmation = '';
        await focusFirstError();
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <PanelLayout :title="t('applications.registration.title')" :lede="t('applications.registration.lede')">
        <PanelAlert tone="info" :message="t('applications.registration.steps')" />
        <PanelAlert v-if="alert" :message="alert" />

        <form ref="form" class="p-form" novalidate @submit.prevent="submit">
            <section class="panel-card" aria-labelledby="registration-account">
                <h2 id="registration-account" class="panel-card__title">
                    {{ t('applications.registration.accountHeading') }}
                </h2>
                <p class="panel-card__lede">{{ t('applications.registration.accountNote') }}</p>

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
                    {{ t('applications.registration.haveAccount') }}
                    <RouterLink :to="{ name: 'staff-login', query: { redirect: '/applications/new' } }">{{
                        t('applications.registration.signIn')
                    }}</RouterLink>
                </p>
            </section>

            <section class="panel-card" aria-labelledby="registration-institute">
                <h2 id="registration-institute" class="panel-card__title">
                    {{ t('applications.registration.instituteHeading') }}
                </h2>
                <p class="panel-card__lede">{{ t('applications.registration.instituteNote') }}</p>
                <InstituteFieldsForm v-model="fields" :errors="errors" />
            </section>

            <div class="p-actions">
                <button
                    type="submit"
                    class="btn btn--brand btn--lg"
                    :disabled="busy"
                    :aria-busy="busy ? 'true' : undefined"
                >
                    {{ busy ? t('applications.registration.submitting') : t('applications.registration.submit') }}
                </button>
            </div>
        </form>
    </PanelLayout>
</template>
