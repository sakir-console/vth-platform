<script setup lang="ts">
/**
 * The misconception a practice set works on (Phase 5, D-203): one select over
 * the version's `available_misconceptions`. A target the version can no
 * longer name (the current edition dropped it) is shown as "will be dropped
 * on save" and sent as null. Once a version of the set is published the API
 * keeps the target fixed, so the hint says to choose it with care.
 */
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

import type { AvailableMisconception } from '@/api/content';
import FormField from '@/components/panel/FormField.vue';
import { textOf } from '@/utils/studio';

const props = withDefaults(
    defineProps<{
        misconceptions: AvailableMisconception[];
        /** The concepts the practice set names: their misconceptions come first. */
        conceptIds?: string[];
        errors?: Record<string, string>;
    }>(),
    { conceptIds: () => [], errors: () => ({}) },
);
const model = defineModel<string>({ required: true });

const { t, locale } = useI18n();

const choices = computed(() => {
    const own = props.misconceptions.filter((entry) => props.conceptIds.includes(entry.learning_concept_id));
    const others = props.misconceptions.filter((entry) => !props.conceptIds.includes(entry.learning_concept_id));

    return [...own, ...others].map((entry) => ({
        id: entry.learning_misconception_id,
        label: textOf(locale.value, entry.title) || entry.key,
        learner: textOf(locale.value, entry.learner_title),
    }));
});
const stale = computed(
    () => model.value !== '' && !props.misconceptions.some((entry) => entry.learning_misconception_id === model.value),
);
const chosen = computed(() => choices.value.find((choice) => choice.id === model.value) ?? null);
const error = computed(
    () => props.errors['practice_target.learning_misconception_id'] ?? props.errors.practice_target ?? '',
);
</script>

<template>
    <div class="authoring-practice-target" data-testid="practice-target" data-path="practice_target">
        <FormField
            v-slot="{ id, describedBy, invalid }"
            :label="t('authoring.practice.target')"
            :hint="stale ? t('authoring.misconceptions.willDrop') : t('authoring.practice.targetHint')"
            :error="error"
        >
            <select
                :id="id"
                v-model="model"
                class="p-field__control"
                name="practice_target"
                data-testid="practice-target-select"
                :aria-describedby="describedBy"
                :aria-invalid="invalid ? 'true' : undefined"
            >
                <option value="">{{ t('authoring.practice.chooseTarget') }}</option>
                <option v-for="choice in choices" :key="choice.id" :value="choice.id">{{ choice.label }}</option>
                <option v-if="stale" :value="model">{{ t('authoring.misconceptions.willDrop') }}</option>
            </select>
        </FormField>
        <p v-if="chosen && chosen.learner" class="p-note" data-testid="practice-target-learner">
            {{ t('authoring.practice.learnerSees', { title: chosen.learner }) }}
        </p>
        <p v-if="misconceptions.length === 0" class="p-note">{{ t('authoring.practice.noCatalogue') }}</p>
    </div>
</template>
