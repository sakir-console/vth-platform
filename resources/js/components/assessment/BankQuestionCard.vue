<script setup lang="ts">
/**
 * One question of the teacher's bank, with its answer key (the teacher is
 * staff, D-227): the prompt, the options with the correct one marked
 * "সঠিক" and the mistake chip on each linked wrong option, the number answer
 * with its linked wrong numbers, the concept and source, and a warning when
 * the question was already in an ended in-app check of the institute.
 * Content text is shown as text, never as HTML.
 */
import '@css/panel/assessments.css';

import { useI18n } from 'vue-i18n';

import type { BankQuestion } from '@/api/assessments';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

withDefaults(
    defineProps<{
        question: BankQuestion;
        /** Show the "যোগ করুন" button. */
        addable?: boolean;
        added?: boolean;
        disabled?: boolean;
        headingLevel?: 'h3' | 'h4';
    }>(),
    { addable: false, added: false, disabled: false, headingLevel: 'h3' },
);

const emit = defineEmits<{ add: [] }>();

const { t } = useI18n();
const { formatNumber } = useLocaleFormat();

function number(value: number): string {
    return formatNumber(value, { useGrouping: false, maximumFractionDigits: 3 });
}
</script>

<template>
    <article class="bank-card" data-testid="bank-question" :data-question-id="question.question_id">
        <div class="bank-card__head">
            <span class="status-badge status-badge--info">{{ t(`assessments.types.${question.type}`) }}</span>
            <span v-if="!question.markable_on_paper" class="status-badge">{{
                t('assessments.builder.notMarkable')
            }}</span>
            <slot name="head" />
        </div>
        <component :is="headingLevel" class="bank-card__prompt" :lang="question.lang">{{ question.prompt }}</component>

        <ul v-if="question.options.length > 0" class="bank-card__options">
            <li
                v-for="option in question.options"
                :key="option.letter"
                class="bank-card__option"
                :class="{ 'is-correct': option.is_correct }"
                data-testid="bank-option"
            >
                <span class="option-letter" dir="ltr">{{ option.letter }}</span>
                <span :lang="question.lang">{{ option.text }}</span>
                <span
                    v-if="option.is_correct"
                    class="status-badge status-badge--success"
                    data-testid="correct-marker"
                    >{{ t('assessments.builder.correct') }}</span
                >
                <span
                    v-if="option.misconception"
                    class="mistake-chip"
                    :lang="option.misconception.lang"
                    data-testid="mistake-chip"
                    >{{ option.misconception.title }}</span
                >
            </li>
        </ul>

        <template v-if="question.type === 'number' && question.number_answer !== null">
            <p class="bank-card__option is-correct">
                {{ t('assessments.builder.answer', { answer: number(question.number_answer) }) }}
                <span class="status-badge status-badge--success">{{ t('assessments.builder.correct') }}</span>
            </p>
            <ul v-if="question.wrong_numbers.length > 0" class="bank-card__options">
                <li v-for="wrong in question.wrong_numbers" :key="wrong.value" class="bank-card__option">
                    <span>{{ t('assessments.builder.wrongNumber', { value: number(wrong.value) }) }}</span>
                    <span class="mistake-chip" :lang="wrong.misconception.lang" data-testid="mistake-chip">{{
                        wrong.misconception.title
                    }}</span>
                </li>
            </ul>
        </template>

        <ol v-if="question.type === 'order' && question.items.length > 0" class="bank-card__options">
            <li v-for="item in question.items" :key="item.position" class="bank-card__option" :lang="question.lang">
                {{ item.text }}
            </li>
        </ol>

        <ul v-if="question.type === 'match' && question.items.length > 0" class="bank-card__options">
            <li v-for="item in question.items" :key="item.position" class="bank-card__option" :lang="question.lang">
                {{ t('assessments.builder.pairLine', { left: item.text, right: item.match_text ?? '' }) }}
            </li>
        </ul>

        <p class="bank-card__meta">
            <span :lang="question.concept.lang">{{
                t('assessments.builder.concept', { name: question.concept.name })
            }}</span>
            ·
            <span :lang="question.lang">{{ t('assessments.builder.source', { title: question.content_title }) }}</span>
        </p>
        <p v-if="question.used_in_ended_checks > 0" class="bank-card__note" role="note" data-testid="used-before">
            {{ t('assessments.builder.usedBefore') }}
        </p>
        <slot />
        <div v-if="addable" class="bank-card__actions">
            <button
                type="button"
                class="btn btn--ghost btn--sm"
                :disabled="added || disabled"
                :aria-label="added ? undefined : t('assessments.builder.addLabel', { prompt: question.prompt })"
                data-testid="bank-add"
                @click="emit('add')"
            >
                {{ added ? t('assessments.builder.added') : t('assessments.builder.add') }}
            </button>
        </div>
    </article>
</template>
