<script setup lang="ts">
/** One labelled text or number field of the curriculum editor, with its error linked to the control. */
import FormField from '@/components/panel/FormField.vue';

withDefaults(
    defineProps<{
        label: string;
        name: string;
        error?: string;
        hint?: string;
        numeric?: boolean;
        maxlength?: number;
        lang?: string;
        optional?: boolean;
        multiline?: boolean;
    }>(),
    { error: '', hint: '', numeric: false, maxlength: undefined, lang: undefined, optional: false, multiline: false },
);

const model = defineModel<string>({ required: true });
</script>

<template>
    <FormField v-slot="{ id, describedBy, invalid }" :label="label" :hint="hint" :error="error" :optional="optional">
        <textarea
            v-if="multiline"
            :id="id"
            v-model="model"
            class="p-field__control studio-textarea"
            :name="name"
            :maxlength="maxlength"
            :lang="lang"
            :aria-describedby="describedBy"
            :aria-invalid="invalid ? 'true' : undefined"
        ></textarea>
        <input
            v-else
            :id="id"
            v-model="model"
            class="p-field__control"
            :name="name"
            :inputmode="numeric ? 'numeric' : undefined"
            :maxlength="numeric ? 4 : maxlength"
            :lang="lang"
            :dir="lang === 'en' || name.endsWith('key') ? 'ltr' : undefined"
            autocomplete="off"
            :aria-describedby="describedBy"
            :aria-invalid="invalid ? 'true' : undefined"
        />
    </FormField>
</template>
