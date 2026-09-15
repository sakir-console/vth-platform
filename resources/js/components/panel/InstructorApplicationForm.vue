<script setup lang="ts">
/**
 * Institute choice, professional details and the disclosure declaration,
 * shared by new-visitor registration and applications from an existing
 * account. The parent owns the draft object.
 */
import { useId } from 'vue';
import { useI18n } from 'vue-i18n';

import type { InstructorApplicationDraft } from '@/api/instructors';

import FormField from './FormField.vue';
import InstituteDirectoryPicker from './InstituteDirectoryPicker.vue';

defineProps<{ draft: InstructorApplicationDraft; errors: Record<string, string> }>();

const { t } = useI18n();
const declarationErrorId = useId();
</script>

<template>
    <InstituteDirectoryPicker v-model="draft.institute" :error="errors.requested_institute_id" />

    <div class="p-form__grid">
        <FormField
            v-slot="{ id, describedBy, invalid }"
            :label="t('instructors.form.designation')"
            :hint="t('instructors.form.designationHint')"
            :error="errors.designation"
            optional
        >
            <input
                :id="id"
                v-model="draft.designation"
                class="p-field__control"
                type="text"
                name="designation"
                maxlength="120"
                autocomplete="organization-title"
                :aria-describedby="describedBy"
                :aria-invalid="invalid ? 'true' : undefined"
            />
        </FormField>
        <FormField
            v-slot="{ id, describedBy, invalid }"
            :label="t('instructors.form.message')"
            :hint="t('instructors.form.messageHint')"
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
            <span>{{ t('instructors.form.declaration') }}</span>
        </label>
        <span :id="declarationErrorId" class="p-field__error">{{ errors.declaration_accepted }}</span>
    </div>
</template>
