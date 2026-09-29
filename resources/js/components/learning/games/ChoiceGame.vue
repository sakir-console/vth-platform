<script setup lang="ts">
/**
 * "Tap the right answer": native radios styled as big tiles. Nothing marks a
 * right answer before the server's response; options are known only by
 * their shown key (D-154).
 */
import '@css/panel/learning.css';

import { useId } from 'vue';
import { useI18n } from 'vue-i18n';

import type { CheckQuestionView } from '@/api/learning';

defineProps<{ question: CheckQuestionView; modelValue: number | null; disabled?: boolean }>();
const emit = defineEmits<{ 'update:modelValue': [value: number] }>();

const { t } = useI18n();
const name = useId();
const hintId = useId();
</script>

<template>
    <fieldset class="learn-game" data-testid="game-choice" :aria-describedby="hintId">
        <legend class="learn-game__prompt" :lang="question.lang">{{ question.prompt }}</legend>
        <p :id="hintId" class="learn-game__hint">{{ t('learning.games.choice') }}</p>
        <div class="learn-tiles">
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
