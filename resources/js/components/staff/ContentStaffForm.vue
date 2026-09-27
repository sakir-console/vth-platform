<script setup lang="ts">
/**
 * Creates a content staff account (Global Admin). The server always creates a
 * new account and generates its temporary password; the result is handed to
 * the page, which shows the password once. This form never keeps it, and the
 * admin's own password is cleared after every attempt.
 */
import { nextTick, reactive, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';

import { ApiError } from '@/api';
import { CONTENT_ROLE_KEYS, type ContentRoleKey, type CreatedContentStaff } from '@/api/contentStaff';
import type { Locale } from '@/api/contentTypes';
import FormField from '@/components/panel/FormField.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useContentStaffApi } from '@/composables/useContentStaffApi';
import { errorMessageOf, fieldErrorsOf } from '@/utils/apiErrors';

const emit = defineEmits<{ created: [result: CreatedContentStaff, name: string]; cancel: [] }>();

const { t } = useI18n();
const api = useContentStaffApi();

const form = ref<HTMLFormElement | null>(null);
const person = reactive({ display_name: '', email: '' });
const roles = ref<ContentRoleKey[]>([]);
const accountLocale = ref<Locale>('bn');
const currentPassword = ref('');
const errors = ref<Record<string, string>>({});
const alert = ref('');
const busy = ref(false);
const rolesLegendId = useId();
const rolesErrorId = useId();

async function focusFirstError(): Promise<void> {
    await nextTick();
    form.value?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus();
}

async function submit(): Promise<void> {
    alert.value = '';
    const local: Record<string, string> = {};

    if (roles.value.length === 0) {
        local.roles = t('staff.form.rolesRequired');
    }

    if (currentPassword.value === '') {
        local.current_password = t('staff.form.passwordRequired');
    }

    errors.value = local;

    if (Object.keys(local).length > 0) {
        alert.value = t('panel.errors.validation');
        await focusFirstError();

        return;
    }

    busy.value = true;

    try {
        const result = await api.createStaff({
            current_password: currentPassword.value,
            display_name: person.display_name.trim(),
            email: person.email.trim(),
            roles: CONTENT_ROLE_KEYS.filter((key) => roles.value.includes(key)),
            locale: accountLocale.value,
        });
        const name = result.member.display_name ?? person.display_name.trim();

        Object.assign(person, { display_name: '', email: '' });
        roles.value = [];
        errors.value = {};
        emit('created', result, name);
    } catch (failure) {
        const fieldErrors = fieldErrorsOf(failure);

        if (failure instanceof ApiError && failure.code === 'auth.current_password_incorrect') {
            fieldErrors.current_password = errorMessageOf(failure, t);
        }

        errors.value = fieldErrors;
        alert.value = fieldErrors.email ?? errorMessageOf(failure, t);
        await focusFirstError();
    } finally {
        currentPassword.value = '';
        busy.value = false;
    }
}
</script>

<template>
    <section class="panel-card" aria-labelledby="content-staff-form-title">
        <h2 id="content-staff-form-title" class="panel-card__title">{{ t('staff.form.title') }}</h2>
        <PanelAlert tone="info" :message="t('staff.form.note')" />
        <PanelAlert v-if="alert" :message="alert" />

        <form ref="form" class="p-form" novalidate data-testid="content-staff-form" @submit.prevent="submit">
            <div class="p-form__grid">
                <FormField
                    v-slot="{ id, describedBy, invalid }"
                    :label="t('staff.form.displayName')"
                    :error="errors.display_name"
                >
                    <input
                        :id="id"
                        v-model="person.display_name"
                        class="p-field__control"
                        name="display_name"
                        autocomplete="off"
                        maxlength="100"
                        required
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid ? 'true' : undefined"
                    />
                </FormField>
                <FormField
                    v-slot="{ id, describedBy, invalid }"
                    :label="t('staff.form.email')"
                    :hint="t('staff.form.emailHint')"
                    :error="errors.email"
                >
                    <input
                        :id="id"
                        v-model="person.email"
                        class="p-field__control"
                        type="email"
                        name="email"
                        autocomplete="off"
                        dir="ltr"
                        maxlength="254"
                        required
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid ? 'true' : undefined"
                    />
                </FormField>
            </div>

            <div class="p-field" :class="{ 'is-invalid': errors.roles }">
                <fieldset
                    class="p-choice p-choice--stacked"
                    :aria-labelledby="rolesLegendId"
                    :aria-describedby="rolesErrorId"
                >
                    <legend :id="rolesLegendId">{{ t('staff.form.roles') }}</legend>
                    <label v-for="role in CONTENT_ROLE_KEYS" :key="role">
                        <input
                            v-model="roles"
                            type="checkbox"
                            name="roles"
                            :value="role"
                            :aria-invalid="errors.roles ? 'true' : undefined"
                        />
                        <span
                            >{{ t(`staff.roles.${role}`) }}<br /><span class="p-note">{{
                                t(`staff.roleHints.${role}`)
                            }}</span></span
                        >
                    </label>
                </fieldset>
                <span :id="rolesErrorId" class="p-field__error">{{ errors.roles }}</span>
            </div>

            <FormField v-slot="{ id, describedBy, invalid }" :label="t('staff.form.locale')" :error="errors.locale">
                <select
                    :id="id"
                    v-model="accountLocale"
                    class="p-field__control"
                    name="locale"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid ? 'true' : undefined"
                >
                    <option value="bn" lang="bn">{{ t('staff.form.locales.bn') }}</option>
                    <option value="en" lang="en">{{ t('staff.form.locales.en') }}</option>
                </select>
            </FormField>

            <FormField
                v-slot="{ id, describedBy, invalid }"
                :label="t('staff.form.currentPassword')"
                :hint="t('staff.form.currentPasswordHint')"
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

            <div class="p-actions">
                <button type="submit" class="btn btn--brand" :disabled="busy" :aria-busy="busy ? 'true' : undefined">
                    {{ busy ? t('staff.form.submitting') : t('staff.form.submit') }}
                </button>
                <button type="button" class="btn btn--ghost" :disabled="busy" @click="emit('cancel')">
                    {{ t('staff.form.cancel') }}
                </button>
            </div>
        </form>
    </section>
</template>
