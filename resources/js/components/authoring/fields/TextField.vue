<script setup lang="ts">
/**
 * One labelled text field of the lesson editor. The control carries its
 * document path (`data-path`), so the error summary can move focus to it,
 * and the language of its text (`lang`).
 */
import FormField from '@/components/panel/FormField.vue';

withDefaults(
    defineProps<{
        label: string;
        path: string;
        errors?: Record<string, string>;
        hint?: string;
        maxlength?: number;
        lang?: string;
        optional?: boolean;
        multiline?: boolean;
        numeric?: boolean;
    }>(),
    {
        errors: () => ({}),
        hint: '',
        maxlength: undefined,
        lang: undefined,
        optional: false,
        multiline: false,
        numeric: false,
    },
);

const model = defineModel<string>({ required: true });
</script>

<template>
    <FormField
        v-slot="{ id, describedBy, invalid }"
        :label="label"
        :hint="hint"
        :error="errors[path] ?? ''"
        :optional="optional"
    >
        <textarea
            v-if="multiline"
            :id="id"
            v-model="model"
            class="p-field__control authoring-textarea"
            :name="path"
            :data-path="path"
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
            :name="path"
            :data-path="path"
            :inputmode="numeric ? 'numeric' : undefined"
            :maxlength="numeric ? 4 : maxlength"
            :lang="lang"
            :dir="lang === 'en' ? 'ltr' : undefined"
            autocomplete="off"
            :aria-describedby="describedBy"
            :aria-invalid="invalid ? 'true' : undefined"
        />
    </FormField>
</template>
