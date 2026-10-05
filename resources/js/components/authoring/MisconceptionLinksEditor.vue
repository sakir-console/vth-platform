<script setup lang="ts">
/**
 * Wrong-answer links of one check question (Phase 5, D-202): beside every
 * wrong option or tile of a choice or blank question, the misconception the
 * wrong answer comes from ("কোনোটি নয়" by default, never on the correct
 * one), and for a number question up to three "wrong number → misconception"
 * rows. The question's own concept's misconceptions come first. A link whose
 * misconception the version can no longer name (the current edition dropped
 * it) is shown as "will be dropped on save" and is sent as null.
 */
import '@css/panel/authoring.css';

import { computed, nextTick, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';

import type { AvailableMisconception } from '@/api/content';
import FormField from '@/components/panel/FormField.vue';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { textOf } from '@/utils/studio';

import { type CheckDraft, emptyWrongNumber, MAX_WRONG_NUMBERS, usesOptions } from './draft';

const props = withDefaults(
    defineProps<{
        question: CheckDraft;
        /** The question's document path, e.g. `check_questions.2`. */
        path: string;
        misconceptions: AvailableMisconception[];
        errors?: Record<string, string>;
    }>(),
    { errors: () => ({}) },
);

const { t, locale } = useI18n();
const { formatInteger } = useLocaleFormat();
const idPrefix = useId();
const announcement = ref('');

/** The question's own concept first, then the rest, each in catalogue order. */
const choices = computed(() => {
    const own = props.misconceptions.filter(
        (entry) => entry.learning_concept_id === props.question.learning_concept_id,
    );
    const others = props.misconceptions.filter(
        (entry) => entry.learning_concept_id !== props.question.learning_concept_id,
    );

    return [...own, ...others].map((entry) => ({
        id: entry.learning_misconception_id,
        label: textOf(locale.value, entry.title) || entry.key,
    }));
});

const known = (id: string) => id === '' || props.misconceptions.some((entry) => entry.learning_misconception_id === id);
const wrongOptions = computed(() =>
    props.question.options.map((option, index) => ({ option, index })).filter((entry) => !entry.option.is_correct),
);
const shown = computed(
    () =>
        props.misconceptions.length > 0 ||
        props.question.options.some((option) => option.misconception !== '') ||
        props.question.wrong_numbers.length > 0,
);

function optionName(index: number): string {
    const option = props.question.options[index];
    const text = option ? option.bn.text.trim() || option.en.text.trim() : '';
    const position = formatInteger(index + 1);
    const name =
        props.question.type === 'blank'
            ? t('authoring.checks.options.tile', { position })
            : t('authoring.checks.options.option', { position });

    return text === '' ? name : `${name} (${text})`;
}

function announce(message: string): void {
    announcement.value = '';
    void nextTick(() => {
        announcement.value = message;
    });
}

function addRow(): void {
    const own = choices.value[0]?.id ?? '';
    props.question.wrong_numbers.push(emptyWrongNumber(own));
    const position = props.question.wrong_numbers.length;
    announce(t('authoring.misconceptions.rowAdded', { position: formatInteger(position) }));
    void nextTick(() =>
        document.querySelector<HTMLElement>(`[data-path="${props.path}.wrong_numbers.${position - 1}"] input`)?.focus(),
    );
}

function removeRow(index: number): void {
    props.question.wrong_numbers.splice(index, 1);
    announce(t('authoring.misconceptions.rowRemoved', { position: formatInteger(index + 1) }));
    void nextTick(() =>
        document
            .querySelector<HTMLElement>(`[data-path="${props.path}.wrong_numbers"] [data-action="add-wrong-number"]`)
            ?.focus(),
    );
}
</script>

<template>
    <fieldset
        v-if="shown && (usesOptions(question.type) || question.type === 'number')"
        class="authoring-links"
        data-testid="misconception-links"
        :data-path="question.type === 'number' ? `${path}.wrong_numbers` : undefined"
    >
        <legend class="authoring-check__entries-legend">
            {{
                question.type === 'number'
                    ? t('authoring.misconceptions.wrongNumbers')
                    : t('authoring.misconceptions.title')
            }}
        </legend>
        <p class="sr-only" aria-live="polite">{{ announcement }}</p>

        <template v-if="usesOptions(question.type)">
            <p class="p-field__hint">{{ t('authoring.misconceptions.notOnCorrect') }}</p>
            <div
                v-for="{ option, index } in wrongOptions"
                :key="option.uid"
                class="authoring-links__row"
                data-testid="misconception-option-link"
                :data-position="index + 1"
                :data-path="`${path}.options.${index}.learning_misconception_id`"
            >
                <FormField
                    v-slot="{ id, describedBy, invalid }"
                    :label="t('authoring.misconceptions.optionSelectFor', { option: optionName(index) })"
                    :hint="known(option.misconception) ? '' : t('authoring.misconceptions.willDrop')"
                    :error="errors[`${path}.options.${index}.learning_misconception_id`] ?? ''"
                >
                    <select
                        :id="id"
                        v-model="option.misconception"
                        class="p-field__control"
                        :name="`${idPrefix}-${option.uid}-misconception`"
                        data-testid="misconception-select"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid ? 'true' : undefined"
                    >
                        <option value="">{{ t('authoring.misconceptions.none') }}</option>
                        <option v-for="choice in choices" :key="choice.id" :value="choice.id">
                            {{ choice.label }}
                        </option>
                        <option v-if="!known(option.misconception)" :value="option.misconception">
                            {{ t('authoring.misconceptions.willDrop') }}
                        </option>
                    </select>
                </FormField>
            </div>
        </template>

        <template v-else>
            <p class="p-field__hint">
                {{ t('authoring.misconceptions.wrongNumbersHint', { max: formatInteger(MAX_WRONG_NUMBERS) }) }}
            </p>
            <p v-if="errors[`${path}.wrong_numbers`]" class="p-field__error">
                {{ errors[`${path}.wrong_numbers`] }}
            </p>
            <div
                v-for="(row, index) in question.wrong_numbers"
                :key="row.uid"
                class="authoring-links__row authoring-links__row--number"
                data-testid="wrong-number-row"
                :data-path="`${path}.wrong_numbers.${index}`"
            >
                <FormField
                    v-slot="{ id, describedBy, invalid }"
                    :label="t('authoring.misconceptions.wrongNumber', { position: formatInteger(index + 1) })"
                    :error="errors[`${path}.wrong_numbers.${index}.value`] ?? ''"
                >
                    <input
                        :id="id"
                        v-model="row.value"
                        class="p-field__control"
                        inputmode="numeric"
                        maxlength="7"
                        autocomplete="off"
                        :name="`${idPrefix}-${row.uid}-value`"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid ? 'true' : undefined"
                    />
                </FormField>
                <span class="authoring-links__arrow" aria-hidden="true">→</span>
                <FormField
                    v-slot="{ id, describedBy, invalid }"
                    :label="t('authoring.misconceptions.misconception')"
                    :hint="known(row.misconception) ? '' : t('authoring.misconceptions.willDrop')"
                    :error="errors[`${path}.wrong_numbers.${index}.learning_misconception_id`] ?? ''"
                >
                    <select
                        :id="id"
                        v-model="row.misconception"
                        class="p-field__control"
                        :name="`${idPrefix}-${row.uid}-misconception`"
                        data-testid="wrong-number-select"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid ? 'true' : undefined"
                    >
                        <option value="">{{ t('authoring.misconceptions.choose') }}</option>
                        <option v-for="choice in choices" :key="choice.id" :value="choice.id">
                            {{ choice.label }}
                        </option>
                        <option v-if="!known(row.misconception)" :value="row.misconception">
                            {{ t('authoring.misconceptions.willDrop') }}
                        </option>
                    </select>
                </FormField>
                <button
                    type="button"
                    class="btn btn--ghost btn--sm"
                    :aria-label="t('authoring.misconceptions.removeRowNamed', { position: formatInteger(index + 1) })"
                    @click="removeRow(index)"
                >
                    {{ t('authoring.misconceptions.removeRow') }}
                </button>
            </div>
            <button
                type="button"
                class="btn btn--ghost btn--sm"
                data-action="add-wrong-number"
                :disabled="question.wrong_numbers.length >= MAX_WRONG_NUMBERS || misconceptions.length === 0"
                @click="addRow"
            >
                {{ t('authoring.misconceptions.addWrongNumber') }}
            </button>
        </template>
    </fieldset>
</template>
