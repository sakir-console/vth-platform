<script setup lang="ts">
/**
 * A new guardian creates their own account with a mobile number. An existing
 * phone or email is never attached to it; that person signs in instead. The
 * account sees no child until an institute verifies the guardian link.
 */
import { nextTick, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRouter } from 'vue-router';

import FormField from '@/components/panel/FormField.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useGuardianApi } from '@/composables/useGuardianApi';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { useLocaleStore } from '@/stores/locale';
import { errorMessageOf, fieldErrorsOf } from '@/utils/apiErrors';

type AccountField = 'display_name' | 'phone' | 'email' | 'password' | 'password_confirmation';

const FIELDS: {
    name: AccountField;
    type: 'text' | 'tel' | 'email' | 'password';
    autocomplete: string;
    ltr?: boolean;
    hint?: string;
    optional?: boolean;
}[] = [
    { name: 'display_name', type: 'text', autocomplete: 'name' },
    { name: 'phone', type: 'tel', autocomplete: 'tel', ltr: true, hint: 'guardians.registration.phoneHint' },
    { name: 'email', type: 'email', autocomplete: 'email', ltr: true, optional: true },
    { name: 'password', type: 'password', autocomplete: 'new-password', hint: 'panel.hints.password' },
    { name: 'password_confirmation', type: 'password', autocomplete: 'new-password' },
];

const { t } = useI18n();
const router = useRouter();
const auth = useAuthStore();
const localeStore = useLocaleStore();
const api = useGuardianApi();

const form = ref<HTMLFormElement | null>(null);
const account = reactive<Record<AccountField, string>>({
    display_name: '',
    phone: '',
    email: '',
    password: '',
    password_confirmation: '',
});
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

    for (const field of ['display_name', 'phone', 'password'] as const) {
        if (account[field].trim() === '') {
            local[field] = t('guardians.application.required');
        }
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
        await api.register({
            display_name: account.display_name,
            phone: account.phone.trim(),
            email: account.email.trim() || null,
            password: account.password,
            password_confirmation: account.password_confirmation,
            locale: localeStore.locale,
        });

        await auth.bootstrap(true);
        await router.replace({ name: 'guardian-enrolment-new' });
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
    <PanelLayout :title="t('guardians.registration.title')" :lede="t('guardians.registration.lede')">
        <PanelAlert v-if="alert" :message="alert" />

        <form ref="form" class="p-form" novalidate @submit.prevent="submit">
            <section class="panel-card" aria-labelledby="guardian-registration-account">
                <h2 id="guardian-registration-account" class="panel-card__title">
                    {{ t('guardians.registration.accountHeading') }}
                </h2>
                <p class="panel-card__lede">{{ t('guardians.registration.accountNote') }}</p>

                <div class="p-form__grid">
                    <FormField
                        v-for="field in FIELDS"
                        :key="field.name"
                        v-slot="{ id, describedBy, invalid }"
                        :label="t(`panel.fields.${field.name}`)"
                        :hint="field.hint ? t(field.hint) : ''"
                        :error="errors[field.name]"
                        :optional="field.optional"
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
                    {{ t('guardians.registration.haveAccount') }}
                    <RouterLink :to="{ name: 'login', query: { redirect: '/guardian' } }">{{
                        t('guardians.registration.signIn')
                    }}</RouterLink>
                </p>
            </section>

            <div class="p-actions">
                <button
                    type="submit"
                    class="btn btn--brand btn--lg"
                    :disabled="busy"
                    :aria-busy="busy ? 'true' : undefined"
                >
                    {{ busy ? t('guardians.registration.submitting') : t('guardians.registration.submit') }}
                </button>
            </div>
        </form>
    </PanelLayout>
</template>
