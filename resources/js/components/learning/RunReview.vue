<script setup lang="ts">
/**
 * The end-of-run review of a completed lesson or review run, on the day it
 * ended only (D-154): each question with its explanation and, for every
 * type in the same order, first the child's answer ("তোমার উত্তর"), then the
 * right one ("সঠিক উত্তর"): for a match the child's pairs (with a pair's own
 * feedback where the child chose another text) before the right ones, for an
 * order the child's order before the right one. Questions still waiting in
 * another open lesson are left out and counted in one line.
 */
import '@css/panel/learning.css';

import { useI18n } from 'vue-i18n';

import type { ReviewedQuestion } from '@/api/learning';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

defineProps<{ review: ReviewedQuestion[]; withheld: number }>();

const { t } = useI18n();
const { formatDigits } = useLocaleFormat();

function optionText(question: ReviewedQuestion, key: number | null): string {
    return question.options.find((option) => option.key === key)?.text ?? '';
}

function rightOption(question: ReviewedQuestion): string {
    return question.options.find((option) => option.is_correct)?.text ?? '';
}

function number(value: number | null): string {
    return value === null ? '' : formatDigits(String(value));
}
</script>

<template>
    <section
        v-if="review.length || withheld > 0"
        class="panel-card learn-card run-review"
        data-testid="run-review"
        aria-labelledby="run-review-title"
    >
        <h2 id="run-review-title" class="panel-card__title">{{ t('learning.result.review') }}</h2>
        <p v-if="review.length" class="p-note">{{ t('learning.result.reviewToday') }}</p>

        <ol v-if="review.length" class="run-review__list">
            <li
                v-for="question in review"
                :key="question.run_question_id"
                class="run-review__item"
                :data-type="question.type"
            >
                <p class="run-review__prompt" :lang="question.lang">{{ question.prompt }}</p>
                <p class="run-review__mark" :class="question.given.correct ? 'is-right' : 'is-not-yet'">
                    <svg class="learn-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <path v-if="question.given.correct" d="M5 12.5l4.5 4.5L19 7.5" />
                        <circle v-else cx="12" cy="12" r="8" fill="none" stroke="currentColor" stroke-width="2" />
                    </svg>
                    {{ question.given.correct ? t('learning.result.itemRight') : t('learning.result.itemNotYet') }}
                </p>

                <dl v-if="question.type === 'choice' || question.type === 'blank'" class="p-facts">
                    <div data-answer="given">
                        <dt>{{ t('learning.result.yourAnswer') }}</dt>
                        <dd :lang="question.lang">{{ optionText(question, question.given.option_key) }}</dd>
                    </div>
                    <div v-if="!question.given.correct" data-answer="right">
                        <dt>{{ t('learning.result.rightAnswer') }}</dt>
                        <dd :lang="question.lang">{{ rightOption(question) }}</dd>
                    </div>
                </dl>

                <dl v-else-if="question.type === 'number'" class="p-facts">
                    <div data-answer="given">
                        <dt>{{ t('learning.result.yourAnswer') }}</dt>
                        <dd>{{ number(question.given.number) }}</dd>
                    </div>
                    <div v-if="!question.given.correct" data-answer="right">
                        <dt>{{ t('learning.result.rightAnswer') }}</dt>
                        <dd>{{ number(question.correct_number) }}</dd>
                    </div>
                </dl>

                <table v-else-if="question.type === 'match'" class="run-review__table">
                    <thead>
                        <tr>
                            <th scope="col">{{ t('learning.result.pair') }}</th>
                            <th scope="col" data-answer="given">{{ t('learning.result.yourAnswer') }}</th>
                            <th scope="col" data-answer="right">{{ t('learning.result.rightAnswer') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="(pair, index) in question.correct_items" :key="index">
                            <th scope="row" :lang="question.lang">{{ pair.text }}</th>
                            <td data-answer="given">
                                <span :lang="question.lang">{{ question.given.item_texts?.[index] ?? '' }}</span>
                                <span
                                    v-if="pair.feedback && question.given.item_texts?.[index] !== pair.match_text"
                                    class="run-review__feedback"
                                    :lang="question.lang"
                                    >{{ pair.feedback }}</span
                                >
                            </td>
                            <td :lang="question.lang" data-answer="right">{{ pair.match_text }}</td>
                        </tr>
                    </tbody>
                </table>

                <div v-else-if="question.type === 'order'" class="run-review__orders">
                    <div data-answer="given">
                        <p class="run-review__label">{{ t('learning.result.yourAnswer') }}</p>
                        <ol class="run-review__order">
                            <li
                                v-for="(text, index) in question.given.item_texts ?? []"
                                :key="index"
                                :lang="question.lang"
                            >
                                {{ text }}
                            </li>
                        </ol>
                    </div>
                    <div data-answer="right">
                        <p class="run-review__label">{{ t('learning.result.rightAnswer') }}</p>
                        <ol class="run-review__order">
                            <li v-for="(item, index) in question.correct_items" :key="index" :lang="question.lang">
                                {{ item.text }}
                            </li>
                        </ol>
                    </div>
                </div>

                <p v-if="question.explanation" class="run-review__explanation">
                    <span class="run-review__label">{{ t('learning.result.explanation') }}:</span>
                    {{ ' ' }}<span :lang="question.lang">{{ question.explanation }}</span>
                </p>
            </li>
        </ol>

        <p v-if="withheld > 0" class="p-note" data-testid="review-later">
            {{ t('learning.result.reviewLater') }}
        </p>
    </section>
</template>
