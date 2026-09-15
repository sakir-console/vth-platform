<script setup lang="ts">
/**
 * A guardian asks an institute to link them to a student who already has an
 * account. The answer is the same whether or not the username exists; the
 * institute resolves and verifies it, and no child data appears before then.
 */
import { nextTick, reactive, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import { GUARDIAN_RELATIONSHIPS, type GuardianRelationship } from '@/api/guardians';
import type { DirectoryInstitute } from '@/api/instructors';
import FormField from '@/components/panel/FormField.vue';
import InstituteDirectoryPicker from '@/components/panel/InstituteDirectoryPicker.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useGuardianApi } from '@/composables/useGuardianApi';
import { useGuardianNav } from '@/composables/usePanelNav';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { errorMessageOf, fieldErrorsOf } from '@/utils/apiErrors';

const { t } = useI18n();
const auth = useAuthStore();
const api = useGuardianApi();
const nav = useGuardianNav();

const form = ref<HTMLFormElement | null>(null);
const draft = reactive<{
    institute: DirectoryInstitute | null;
    username: string;
    relationship: GuardianRelationship | '';
    declaration: boolean;
}>({ institute: null, username: '', relationship: '', declaration: false });
const errors = ref<Record<string, string>>({});
const alert = ref('');
const sent = ref(false);
const busy = ref(false);
const declarationErrorId = useId();

async function focusFirstError(): Promise<void> {
    await nextTick();
    form.value?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus();
}

async function submit(): Promise<void> {
    alert.value = '';
    sent.value = false;
    const local: Record<string, string> = {};

    if (draft.institute === null) {
        local.requested_institute_id = t('instructors.directory.required');
    }

    if (draft.username.trim() === '') {
        local.student_username = t('guardians.linkRequest.usernameRequired');
    }

    if (draft.relationship === '') {
        local.relationship = t('guardians.enrol.relationshipRequired');
    }

    if (!draft.declaration) {
        local.declaration_accepted = t('guardians.enrol.declarationRequired');
    }

    errors.value = local;

    if (Object.keys(local).length > 0 || draft.institute === null || draft.relationship === '') {
        alert.value = t('panel.errors.validation');
        await focusFirstError();

        return;
    }

    busy.value = true;

    try {
        await api.requestLink({
            requested_institute_id: draft.institute.id,
            student_username: draft.username.trim(),
            relationship: draft.relationship,
            declaration_accepted: true,
        });

        Object.assign(draft, { username: '', relationship: '', declaration: false });
        sent.value = true;
        await auth.bootstrap(true);
    } catch (error) {
        errors.value = fieldErrorsOf(error);
        alert.value = errorMessageOf(error, t);
        await focusFirstError();
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <PanelLayout
        :title="t('guardians.linkRequest.title')"
        :lede="t('guardians.linkRequest.lede')"
        :nav="nav"
        :nav-label="t('guardians.nav.overview')"
    >
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'guardian' }">{{ t('guardians.linkRequest.back') }}</RouterLink>
        </template>

        <PanelAlert v-if="sent" tone="success" :message="t('guardians.linkRequest.sent')">
            <RouterLink :to="{ name: 'guardian' }">{{ t('guardians.linkRequest.back') }}</RouterLink>
        </PanelAlert>
        <PanelAlert v-if="alert" :message="alert" />

        <form ref="form" class="p-form" novalidate @submit.prevent="submit">
            <section class="panel-card" aria-labelledby="guardian-link-institute">
                <h2 id="guardian-link-institute" class="panel-card__title">{{ t('instructors.directory.label') }}</h2>
                <InstituteDirectoryPicker
                    v-model="draft.institute"
                    purpose="guardian_link"
                    :error="errors.requested_institute_id"
                />
            </section>

            <section class="panel-card" aria-labelledby="guardian-link-student">
                <h2 id="guardian-link-student" class="panel-card__title">{{ t('guardians.enrol.childHeading') }}</h2>
                <div class="p-form__grid">
                    <FormField
                        v-slot="{ id, describedBy, invalid }"
                        :label="t('guardians.linkRequest.username')"
                        :hint="t('guardians.linkRequest.usernameHint')"
                        :error="errors.student_username"
                    >
                        <input
                            :id="id"
                            v-model="draft.username"
                            class="p-field__control"
                            type="text"
                            name="student_username"
                            autocomplete="off"
                            autocapitalize="none"
                            spellcheck="false"
                            dir="ltr"
                            maxlength="64"
                            :aria-describedby="describedBy"
                            :aria-invalid="invalid ? 'true' : undefined"
                        />
                    </FormField>
                    <FormField
                        v-slot="{ id, describedBy, invalid }"
                        :label="t('guardians.enrol.relationship')"
                        :error="errors.relationship"
                    >
                        <select
                            :id="id"
                            v-model="draft.relationship"
                            class="p-field__control"
                            name="relationship"
                            :aria-describedby="describedBy"
                            :aria-invalid="invalid ? 'true' : undefined"
                        >
                            <option value="" disabled>{{ t('guardians.enrol.relationshipPlaceholder') }}</option>
                            <option
                                v-for="relationship in GUARDIAN_RELATIONSHIPS"
                                :key="relationship"
                                :value="relationship"
                            >
                                {{ t(`guardians.relationship.${relationship}`) }}
                            </option>
                        </select>
                    </FormField>
                </div>

                <div class="p-field" :class="{ 'is-invalid': errors.declaration_accepted }">
                    <label class="p-check">
                        <input
                            v-model="draft.declaration"
                            type="checkbox"
                            name="declaration_accepted"
                            :aria-invalid="errors.declaration_accepted ? 'true' : undefined"
                            :aria-describedby="declarationErrorId"
                        />
                        <span>{{ t('guardians.linkRequest.declaration') }}</span>
                    </label>
                    <span :id="declarationErrorId" class="p-field__error">{{ errors.declaration_accepted }}</span>
                </div>
            </section>

            <div class="p-actions">
                <button
                    type="submit"
                    class="btn btn--brand btn--lg"
                    :disabled="busy"
                    :aria-busy="busy ? 'true' : undefined"
                >
                    {{ busy ? t('guardians.linkRequest.submitting') : t('guardians.linkRequest.submit') }}
                </button>
            </div>
        </form>
    </PanelLayout>
</template>
