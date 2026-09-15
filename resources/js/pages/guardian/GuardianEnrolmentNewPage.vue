<script setup lang="ts">
/**
 * A signed-in guardian applies to enrol a child at an institute. Only the
 * child's name and the relationship are collected; academic details belong
 * to a later phase. One submission key is kept for the life of this form, so
 * a retried or repeated submission returns the same application.
 */
import { nextTick, reactive, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRouter } from 'vue-router';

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
import { newSubmissionKey } from '@/utils/guardians';

const { t } = useI18n();
const router = useRouter();
const auth = useAuthStore();
const api = useGuardianApi();
const nav = useGuardianNav();

const submissionKey = newSubmissionKey();
const form = ref<HTMLFormElement | null>(null);
const draft = reactive<{
    institute: DirectoryInstitute | null;
    student_display_name: string;
    relationship: GuardianRelationship | '';
    applicant_message: string;
    declaration: boolean;
}>({ institute: null, student_display_name: '', relationship: '', applicant_message: '', declaration: false });
const errors = ref<Record<string, string>>({});
const alert = ref('');
const busy = ref(false);
const declarationErrorId = useId();

async function focusFirstError(): Promise<void> {
    await nextTick();
    form.value?.querySelector<HTMLElement>('[aria-invalid="true"]')?.focus();
}

async function submit(): Promise<void> {
    alert.value = '';
    const local: Record<string, string> = {};

    if (draft.institute === null) {
        local.requested_institute_id = t('instructors.directory.required');
    }

    if (draft.student_display_name.trim() === '') {
        local.student_display_name = t('guardians.enrol.nameRequired');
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
        const application = await api.apply({
            requested_institute_id: draft.institute.id,
            student_display_name: draft.student_display_name.trim(),
            relationship: draft.relationship,
            applicant_message: draft.applicant_message.trim() || null,
            declaration_accepted: true,
            submission_key: submissionKey,
        });

        await auth.bootstrap(true);
        await router.replace({ name: 'guardian-enrolment', params: { applicationId: application.id } });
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
        :title="t('guardians.enrol.title')"
        :lede="t('guardians.enrol.lede')"
        :nav="nav"
        :nav-label="t('guardians.nav.overview')"
    >
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'guardian' }">{{ t('guardians.enrol.back') }}</RouterLink>
        </template>

        <PanelAlert v-if="alert" :message="alert" />

        <form ref="form" class="p-form" novalidate @submit.prevent="submit">
            <section class="panel-card" aria-labelledby="guardian-enrol-institute">
                <h2 id="guardian-enrol-institute" class="panel-card__title">
                    {{ t('instructors.directory.label') }}
                </h2>
                <InstituteDirectoryPicker
                    v-model="draft.institute"
                    purpose="student"
                    :error="errors.requested_institute_id"
                />
            </section>

            <section class="panel-card" aria-labelledby="guardian-enrol-child">
                <h2 id="guardian-enrol-child" class="panel-card__title">{{ t('guardians.enrol.childHeading') }}</h2>
                <div class="p-form__grid">
                    <FormField
                        v-slot="{ id, describedBy, invalid }"
                        :label="t('guardians.enrol.childName')"
                        :hint="t('guardians.enrol.childNameHint')"
                        :error="errors.student_display_name"
                    >
                        <input
                            :id="id"
                            v-model="draft.student_display_name"
                            class="p-field__control"
                            type="text"
                            name="student_display_name"
                            autocomplete="off"
                            maxlength="120"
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
                    <FormField
                        v-slot="{ id, describedBy, invalid }"
                        :label="t('guardians.enrol.message')"
                        :hint="t('guardians.enrol.messageHint')"
                        :error="errors.applicant_message"
                        optional
                        full
                    >
                        <textarea
                            :id="id"
                            v-model="draft.applicant_message"
                            class="p-field__control"
                            name="applicant_message"
                            maxlength="1000"
                            :aria-describedby="describedBy"
                            :aria-invalid="invalid ? 'true' : undefined"
                        ></textarea>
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
                        <span>{{ t('guardians.enrol.declaration') }}</span>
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
                    {{ busy ? t('guardians.enrol.submitting') : t('guardians.enrol.submit') }}
                </button>
            </div>
        </form>
    </PanelLayout>
</template>
