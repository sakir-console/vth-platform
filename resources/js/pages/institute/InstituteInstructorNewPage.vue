<script setup lang="ts">
/**
 * An Institute Admin creates an instructor account. The server generates the
 * temporary password; it is shown once and kept only in this page's memory
 * until the dialog closes or the admin leaves the page. The admin's own
 * password confirms each attempt and is cleared afterwards. A phone or email
 * that already belongs to an account is refused: that person applies instead.
 */
import { computed, nextTick, onBeforeUnmount, reactive, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { onBeforeRouteLeave, RouterLink, useRoute } from 'vue-router';

import { ApiError } from '@/api';
import type { TemporaryCredentials } from '@/api/instructors';
import FormField from '@/components/panel/FormField.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import TemporaryPasswordReveal from '@/components/panel/TemporaryPasswordReveal.vue';
import { useInstructorApi } from '@/composables/useInstructorApi';
import { useInstituteNav } from '@/composables/usePanelNav';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useLocaleStore } from '@/stores/locale';
import { errorMessageOf, fieldErrorsOf } from '@/utils/apiErrors';

type PersonField = 'display_name' | 'phone' | 'email' | 'designation';

const FIELDS: {
    name: PersonField;
    type: 'text' | 'tel' | 'email';
    label: string;
    ltr?: boolean;
    hint?: string;
    max: number;
}[] = [
    { name: 'display_name', type: 'text', label: 'instructors.accounts.displayName', max: 120 },
    { name: 'designation', type: 'text', label: 'instructors.accounts.designation', max: 120 },
    {
        name: 'phone',
        type: 'tel',
        label: 'instructors.accounts.phone',
        ltr: true,
        hint: 'instructors.accounts.identifierHint',
        max: 32,
    },
    { name: 'email', type: 'email', label: 'instructors.accounts.email', ltr: true, max: 254 },
];

const { t } = useI18n();
const route = useRoute();
const localeStore = useLocaleStore();
const api = useInstructorApi();

const instituteId = computed(() => String(route.params.instituteId));
const nav = useInstituteNav(instituteId);

const form = ref<HTMLFormElement | null>(null);
const person = reactive<Record<PersonField, string>>({ display_name: '', phone: '', email: '', designation: '' });
const currentPassword = ref('');
const errors = ref<Record<string, string>>({});
const alert = ref('');
const busy = ref(false);
const credentials = shallowRef<TemporaryCredentials | null>(null);
const createdName = ref('');
const created = ref(false);

const routeScope = useRouteScope('instituteId');

function resetForm(): void {
    Object.assign(person, { display_name: '', phone: '', email: '', designation: '' });
    currentPassword.value = '';
    errors.value = {};
    alert.value = '';
    credentials.value = null;
    createdName.value = '';
    created.value = false;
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
    created.value = false;
    const local: Record<string, string> = {};

    if (person.phone.trim() === '' && person.email.trim() === '') {
        local.phone = t('instructors.accounts.identifierRequired');
    }

    if (currentPassword.value === '') {
        local.current_password = t('instructors.accounts.passwordRequired');
    }

    errors.value = local;

    if (Object.keys(local).length > 0) {
        alert.value = t('panel.errors.validation');
        await focusFirstError();

        return;
    }

    busy.value = true;

    try {
        const result = await api.createAccount(instituteId.value, {
            current_password: currentPassword.value,
            display_name: person.display_name,
            phone: person.phone.trim() || null,
            email: person.email.trim() || null,
            designation: person.designation.trim() || null,
            locale: localeStore.locale,
        });
        if (!stillCurrent()) {
            return;
        }

        createdName.value = result.membership.user.display_name ?? person.display_name;
        Object.assign(person, { display_name: '', phone: '', email: '', designation: '' });
        credentials.value = result.credentials;
    } catch (failure) {
        if (!stillCurrent()) {
            return;
        }
        const fieldErrors = fieldErrorsOf(failure);

        if (fieldErrors.identifier) {
            fieldErrors.phone = fieldErrors.identifier;
        }

        if (failure instanceof ApiError && failure.code === 'auth.current_password_incorrect') {
            fieldErrors.current_password = errorMessageOf(failure, t);
        }

        errors.value = fieldErrors;
        alert.value = fieldErrors.identifier ?? errorMessageOf(failure, t);
        await focusFirstError();
    } finally {
        currentPassword.value = '';
        busy.value = false;
    }
}

function closeCredentials(): void {
    credentials.value = null;
    created.value = true;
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
        :title="t('instructors.accounts.title')"
        :lede="t('instructors.accounts.lede')"
        :nav="nav"
        :nav-label="t('institute.navLabel')"
    >
        <template #back>
            <RouterLink
                class="panel-back"
                :to="{ name: 'institute-instructor-applications', params: { instituteId } }"
                >{{ t('instructors.accounts.back') }}</RouterLink
            >
        </template>

        <PanelAlert v-if="created" tone="success" :message="t('instructors.accounts.created', { name: createdName })">
            <RouterLink :to="{ name: 'institute-members', params: { instituteId } }">{{
                t('instructors.accounts.viewMembers')
            }}</RouterLink>
        </PanelAlert>
        <PanelAlert v-if="alert" :message="alert" />
        <PanelAlert tone="info" :message="t('instructors.accounts.existingNote')" />

        <form ref="form" class="p-form" novalidate @submit.prevent="submit">
            <section class="panel-card" aria-labelledby="instructor-account-person">
                <h2 id="instructor-account-person" class="panel-card__title">
                    {{ t('instructors.accounts.personHeading') }}
                </h2>
                <div class="p-form__grid">
                    <FormField
                        v-for="field in FIELDS"
                        :key="field.name"
                        v-slot="{ id, describedBy, invalid }"
                        :label="t(field.label)"
                        :hint="field.hint ? t(field.hint) : ''"
                        :error="errors[field.name]"
                        :optional="field.name === 'designation'"
                    >
                        <input
                            :id="id"
                            v-model="person[field.name]"
                            class="p-field__control"
                            :type="field.type"
                            :name="field.name"
                            autocomplete="off"
                            :dir="field.ltr ? 'ltr' : undefined"
                            :maxlength="field.max"
                            :aria-describedby="describedBy"
                            :aria-invalid="invalid ? 'true' : undefined"
                        />
                    </FormField>
                </div>
            </section>

            <section class="panel-card" aria-labelledby="instructor-account-confirm">
                <h2 id="instructor-account-confirm" class="panel-card__title">
                    {{ t('instructors.accounts.confirmHeading') }}
                </h2>
                <FormField
                    v-slot="{ id, describedBy, invalid }"
                    :label="t('instructors.accounts.currentPassword')"
                    :hint="t('instructors.accounts.currentPasswordHint')"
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
                    {{ busy ? t('instructors.accounts.submitting') : t('instructors.accounts.submit') }}
                </button>
            </div>
        </form>

        <TemporaryPasswordReveal :credentials="credentials" :name="createdName" @close="closeCredentials" />
    </PanelLayout>
</template>
