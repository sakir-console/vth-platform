<script setup lang="ts">
/**
 * "Fill in the blank": the sentence with its gap as a labelled slot showing
 * the chosen tile, and the tiles as a radio group. Nothing marks the right
 * tile before the server's response.
 */
import '@css/panel/learning.css';

import { computed, useId } from 'vue';
import { useI18n } from 'vue-i18n';

import type { CheckQuestionView } from '@/api/learning';

const props = defineProps<{ question: CheckQuestionView; modelValue: number | null; disabled?: boolean }>();
const emit = defineEmits<{ 'update:modelValue': [value: number] }>();

const { t } = useI18n();
const name = useId();
const tilesId = useId();

const chosenText = computed(() => props.question.options.find((option) => option.key === props.modelValue)?.text);
const sentence = computed(() => props.question.sentence ?? { before: props.question.prompt, after: '' });
</script>

<template>
    <fieldset class="learn-game" data-testid="game-blank">
        <legend class="learn-game__prompt">
            <span :lang="question.lang">{{ sentence.before }}</span>
            <span class="learn-blank" :class="{ 'is-filled': chosenText !== undefined }" data-testid="blank-slot">
                <span class="sr-only">{{ t('learning.games.blankSlot') }}: </span>
                <span v-if="chosenText !== undefined" :lang="question.lang">{{ chosenText }}</span>
            </span>
            <span :lang="question.lang">{{ sentence.after }}</span>
        </legend>
        <p :id="tilesId" class="learn-game__hint">{{ t('learning.games.blank') }}</p>
        <div class="learn-tiles" role="radiogroup" :aria-labelledby="tilesId">
            <label v-for="option in question.options" :key="option.key" class="learn-tile">
                <input
                    class="learn-tile__input"
                    type="radio"
                    :name="name"
                    :value="option.key"
                    :checked="modelValue === option.key"
                    :disabled="disabled"
                    @change="emit('update:modelValue', option.key)"
                />
                <span class="learn-tile__text" :lang="question.lang">{{ option.text }}</span>
            </label>
        </div>
    </fieldset>
</template>
