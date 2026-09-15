<script setup lang="ts">
/**
 * Guardian name, mobile number or email, and relationship for accounts an
 * Institute Admin creates or invites. The server decides whether the details
 * create a new account or invite an existing one. The parent owns the draft.
 */
import { useI18n } from 'vue-i18n';

import { GUARDIAN_RELATIONSHIPS } from '@/api/guardians';
import type { GuardianAccountDraft } from '@/utils/guardians';

import FormField from './FormField.vue';

defineProps<{ draft: GuardianAccountDraft; errors: Record<string, string> }>();

const { t } = useI18n();
</script>

<template>
    <div class="p-form__grid">
        <FormField
            v-slot="{ id, describedBy, invalid }"
            :label="t('guardians.accounts.guardianName')"
            :error="errors['guardian.display_name']"
        >
            <input
                :id="id"
                v-model="draft.display_name"
                class="p-field__control"
                type="text"
                name="guardian_display_name"
                autocomplete="off"
                maxlength="120"
                :aria-describedby="describedBy"
                :aria-invalid="invalid ? 'true' : undefined"
            />
        </FormField>
        <FormField
            v-slot="{ id, describedBy, invalid }"
            :label="t('guardians.accounts.relationship')"
            :error="errors['guardian.relationship']"
        >
            <select
                :id="id"
                v-model="draft.relationship"
                class="p-field__control"
                name="guardian_relationship"
                :aria-describedby="describedBy"
                :aria-invalid="invalid ? 'true' : undefined"
            >
                <option value="" disabled>{{ t('guardians.enrol.relationshipPlaceholder') }}</option>
                <option v-for="relationship in GUARDIAN_RELATIONSHIPS" :key="relationship" :value="relationship">
                    {{ t(`guardians.relationship.${relationship}`) }}
                </option>
            </select>
        </FormField>
        <FormField
            v-slot="{ id, describedBy, invalid }"
            :label="t('guardians.accounts.phone')"
            :hint="t('guardians.accounts.identifierHint')"
            :error="errors['guardian.phone']"
        >
            <input
                :id="id"
                v-model="draft.phone"
                class="p-field__control"
                type="tel"
                name="guardian_phone"
                autocomplete="off"
                dir="ltr"
                maxlength="32"
                :aria-describedby="describedBy"
                :aria-invalid="invalid ? 'true' : undefined"
            />
        </FormField>
        <FormField
            v-slot="{ id, describedBy, invalid }"
            :label="t('guardians.accounts.email')"
            :error="errors['guardian.email']"
            optional
        >
            <input
                :id="id"
                v-model="draft.email"
                class="p-field__control"
                type="email"
                name="guardian_email"
                autocomplete="off"
                dir="ltr"
                maxlength="254"
                :aria-describedby="describedBy"
                :aria-invalid="invalid ? 'true' : undefined"
            />
        </FormField>
    </div>
</template>
