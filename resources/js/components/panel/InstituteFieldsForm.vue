<script setup lang="ts">
/**
 * Institute details shared by registration, new drafts and editing. Contact
 * details are institute information, not sign-in identifiers. The EIIN is
 * optional and only format-checked.
 */
import { computed, useId } from 'vue';
import { useI18n } from 'vue-i18n';

import { type ApplicationFieldName, type ApplicationFields, INSTITUTE_TYPES } from '@/api/institutes';
import { DIVISIONS, districtsOf } from '@/utils/institutes';

import FormField from './FormField.vue';

withDefaults(defineProps<{ errors?: Record<string, string> }>(), { errors: () => ({}) });

const model = defineModel<ApplicationFields>({ required: true });

const { t } = useI18n();
const eiinLegendId = useId();

const districts = computed(() => districtsOf(model.value.division));

function set<K extends ApplicationFieldName>(field: K, value: ApplicationFields[K]): void {
    model.value = { ...model.value, [field]: value };
}

function setText(field: ApplicationFieldName, event: Event): void {
    const value = (event.target as HTMLInputElement | HTMLSelectElement).value;
    set(field, (value === '' ? null : value) as never);
}

function setDivision(event: Event): void {
    const division = (event.target as HTMLSelectElement).value || null;
    const district =
        model.value.district !== null && districtsOf(division).includes(model.value.district)
            ? model.value.district
            : null;
    model.value = { ...model.value, division, district };
}

function setHasEiin(value: boolean): void {
    model.value = { ...model.value, has_eiin: value, eiin: value ? model.value.eiin : null };
}

const TEXT_FIELDS = ['institute_name', 'institute_name_en', 'address_line'] as const;
</script>

<template>
    <div class="p-form__grid">
        <FormField
            v-for="field in TEXT_FIELDS"
            :key="field"
            v-slot="{ id, describedBy, invalid }"
            :label="t(`panel.fields.${field}`)"
            :error="errors[field]"
            :optional="field === 'institute_name_en'"
            full
        >
            <input
                :id="id"
                class="p-field__control"
                type="text"
                :name="field"
                :value="model[field] ?? ''"
                :aria-describedby="describedBy"
                :aria-invalid="invalid ? 'true' : undefined"
                :lang="field === 'institute_name_en' ? 'en' : undefined"
                maxlength="255"
                @input="setText(field, $event)"
            />
        </FormField>

        <FormField
            v-slot="{ id, describedBy, invalid }"
            :label="t('panel.fields.institute_type')"
            :error="errors.institute_type"
        >
            <select
                :id="id"
                class="p-field__control"
                name="institute_type"
                :value="model.institute_type ?? ''"
                :aria-describedby="describedBy"
                :aria-invalid="invalid ? 'true' : undefined"
                @change="setText('institute_type', $event)"
            >
                <option value="">{{ t('panel.common.choose') }}</option>
                <option v-for="type in INSTITUTE_TYPES" :key="type" :value="type">
                    {{ t(`panel.instituteTypes.${type}`) }}
                </option>
            </select>
        </FormField>

        <div class="p-field" :class="{ 'is-invalid': errors.has_eiin }">
            <fieldset class="p-choice" :aria-describedby="errors.has_eiin ? eiinLegendId : undefined">
                <legend>{{ t('panel.fields.has_eiin') }}</legend>
                <label
                    ><input
                        type="radio"
                        name="has_eiin"
                        :checked="model.has_eiin === true"
                        @change="setHasEiin(true)"
                    />{{ t('panel.common.yes') }}</label
                >
                <label
                    ><input
                        type="radio"
                        name="has_eiin"
                        :checked="model.has_eiin === false"
                        @change="setHasEiin(false)"
                    />{{ t('panel.common.no') }}</label
                >
            </fieldset>
            <span v-if="model.has_eiin === false" class="p-field__hint">{{ t('panel.hints.noEiin') }}</span>
            <span :id="eiinLegendId" class="p-field__error">{{ errors.has_eiin }}</span>
        </div>

        <FormField
            v-if="model.has_eiin === true"
            v-slot="{ id, describedBy, invalid }"
            :label="t('panel.fields.eiin')"
            :hint="t('panel.hints.eiin')"
            :error="errors.eiin"
        >
            <input
                :id="id"
                class="p-field__control"
                type="text"
                inputmode="numeric"
                name="eiin"
                dir="ltr"
                :value="model.eiin ?? ''"
                :aria-describedby="describedBy"
                :aria-invalid="invalid ? 'true' : undefined"
                maxlength="40"
                @input="setText('eiin', $event)"
            />
        </FormField>

        <FormField v-slot="{ id, describedBy, invalid }" :label="t('panel.fields.division')" :error="errors.division">
            <select
                :id="id"
                class="p-field__control"
                name="division"
                :value="model.division ?? ''"
                :aria-describedby="describedBy"
                :aria-invalid="invalid ? 'true' : undefined"
                @change="setDivision"
            >
                <option value="">{{ t('panel.common.choose') }}</option>
                <option v-for="division in Object.keys(DIVISIONS)" :key="division" :value="division">
                    {{ t(`panel.locations.divisions.${division}`) }}
                </option>
            </select>
        </FormField>

        <FormField v-slot="{ id, describedBy, invalid }" :label="t('panel.fields.district')" :error="errors.district">
            <select
                :id="id"
                class="p-field__control"
                name="district"
                :value="model.district ?? ''"
                :disabled="districts.length === 0"
                :aria-describedby="describedBy"
                :aria-invalid="invalid ? 'true' : undefined"
                @change="setText('district', $event)"
            >
                <option value="">{{ t('panel.common.choose') }}</option>
                <option v-for="district in districts" :key="district" :value="district">
                    {{ t(`panel.locations.districts.${district}`) }}
                </option>
            </select>
        </FormField>

        <FormField
            v-for="field in ['upazila', 'union_name'] as const"
            :key="field"
            v-slot="{ id, describedBy, invalid }"
            :label="t(`panel.fields.${field}`)"
            :error="errors[field]"
            optional
        >
            <input
                :id="id"
                class="p-field__control"
                type="text"
                :name="field"
                :value="model[field] ?? ''"
                :aria-describedby="describedBy"
                :aria-invalid="invalid ? 'true' : undefined"
                maxlength="100"
                @input="setText(field, $event)"
            />
        </FormField>

        <p class="p-note p-form__full">{{ t('panel.hints.contactInfo') }}</p>

        <FormField
            v-slot="{ id, describedBy, invalid }"
            :label="t('panel.fields.contact_phone')"
            :hint="t('panel.hints.contactPhone')"
            :error="errors.contact_phone"
        >
            <input
                :id="id"
                class="p-field__control"
                type="tel"
                inputmode="tel"
                name="contact_phone"
                dir="ltr"
                autocomplete="off"
                :value="model.contact_phone ?? ''"
                :aria-describedby="describedBy"
                :aria-invalid="invalid ? 'true' : undefined"
                maxlength="40"
                @input="setText('contact_phone', $event)"
            />
        </FormField>

        <FormField
            v-slot="{ id, describedBy, invalid }"
            :label="t('panel.fields.contact_email')"
            :error="errors.contact_email"
            optional
        >
            <input
                :id="id"
                class="p-field__control"
                type="email"
                name="contact_email"
                dir="ltr"
                autocomplete="off"
                :value="model.contact_email ?? ''"
                :aria-describedby="describedBy"
                :aria-invalid="invalid ? 'true' : undefined"
                maxlength="254"
                @input="setText('contact_email', $event)"
            />
        </FormField>

        <FormField
            v-for="field in ['head_name', 'head_designation'] as const"
            :key="field"
            v-slot="{ id, describedBy, invalid }"
            :label="t(`panel.fields.${field}`)"
            :error="errors[field]"
        >
            <input
                :id="id"
                class="p-field__control"
                type="text"
                :name="field"
                :value="model[field] ?? ''"
                :aria-describedby="describedBy"
                :aria-invalid="invalid ? 'true' : undefined"
                maxlength="120"
                @input="setText(field, $event)"
            />
        </FormField>
    </div>
</template>
