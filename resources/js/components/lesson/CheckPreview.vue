<script setup lang="ts">
/**
 * The check questions of a previewed lesson (Phase 4 §5.5, D-173), for the
 * reviewer: every question in the lesson's language with its answer (the
 * correct option or tile, the number, the pairs or the order), the reason
 * shown after each wrong option, the hint and the explanation. Correctness
 * is marked with an icon and words, never colour alone. Author text is
 * rendered as text. Phase 5: each wrong answer shows the misconception it is
 * linked to, and a practice set its target.
 */
import '@css/panel/authoring.css';

import { useI18n } from 'vue-i18n';

import type { PreviewCheckQuestion } from '@/api/content';
import type { Locale } from '@/api/contentTypes';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

withDefaults(
    defineProps<{
        questions: PreviewCheckQuestion[];
        lang: Locale;
        practiceTarget?: {
            learning_misconception_id: string;
            key: string;
            title: string;
            learner_title: string;
        } | null;
    }>(),
    { practiceTarget: null },
);

const { t, locale } = useI18n();
const { formatInteger } = useLocaleFormat();

const numberText = (value: number | null, lang: Locale) =>
    value === null ? '—' : lang === 'bn' ? formatInteger(value) : String(value);
</script>

<template>
    <section class="panel-card check-preview" aria-labelledby="check-preview-title" data-testid="check-preview">
        <h2 id="check-preview-title" class="panel-card__title">{{ t('lessons.checks.title') }}</h2>
        <dl v-if="practiceTarget" class="p-facts check-preview__target" data-testid="practice-target-preview">
            <div>
                <dt>{{ t('lessons.checks.practiceTarget') }}</dt>
                <dd :lang="lang">{{ practiceTarget.title }}</dd>
            </div>
            <div>
                <dt>{{ t('lessons.checks.practiceLearnerTitle') }}</dt>
                <dd :lang="lang">{{ practiceTarget.learner_title }}</dd>
            </div>
        </dl>
        <p v-if="questions.length === 0" class="p-empty">{{ t('lessons.checks.none') }}</p>
        <ol v-else class="check-preview__list">
            <li
                v-for="question in questions"
                :key="question.id"
                class="check-preview__item"
                data-testid="check-preview-question"
                :data-type="question.type"
            >
                <p class="check-preview__meta">
                    {{
                        t('lessons.checks.questionOf', {
                            position: formatInteger(question.position),
                            type: t(`lessons.checks.types.${question.type}`),
                        })
                    }}
                    <template v-if="question.concept">
                        · {{ t('lessons.checks.concept') }}:
                        <span :lang="lang">{{ question.concept.name || question.concept.key }}</span>
                    </template>
                </p>
                <div :lang="lang">
                    <p v-if="question.type === 'blank' && question.sentence" class="check-preview__prompt lesson-text">
                        {{ question.sentence.before
                        }}<span class="check-preview__gap"
                            ><span class="sr-only" :lang="locale">{{ t('lessons.checks.gap') }}: </span
                            >{{ question.options.find((option) => option.is_correct)?.text ?? '___' }}</span
                        >{{ question.sentence.after }}
                    </p>
                    <p v-else class="check-preview__prompt lesson-text">{{ question.prompt }}</p>
                </div>

                <ul v-if="question.options.length" class="check-preview__options" :lang="lang">
                    <li
                        v-for="option in question.options"
                        :key="option.id"
                        class="check-preview__option"
                        :class="{ 'is-correct': option.is_correct }"
                    >
                        <span class="check-preview__text">{{ option.text }}</span>
                        <span v-if="option.is_correct" class="check-preview__mark" :lang="locale"
                            ><span aria-hidden="true">✓ </span>{{ t('lessons.checks.correct') }}</span
                        >
                        <span
                            v-if="!option.is_correct && option.misconception"
                            class="check-preview__chip"
                            data-testid="misconception-chip"
                            :lang="locale"
                            >{{ `${t('lessons.checks.mistakeLabel')}: `
                            }}<span :lang="lang">{{ option.misconception.title }}</span></span
                        >
                        <span v-if="option.feedback" class="check-preview__feedback lesson-text">
                            <span class="check-preview__label" :lang="locale">{{
                                `${t('lessons.checks.feedback')}: `
                            }}</span>
                            {{ option.feedback }}
                        </span>
                    </li>
                </ul>

                <p v-if="question.type === 'number'" class="check-preview__answer">
                    <span class="check-preview__label">{{ `${t('lessons.checks.answer')}: ` }}</span>
                    <span :lang="lang">{{ numberText(question.number_answer, lang) }}</span>
                </p>
                <ul v-if="(question.wrong_numbers ?? []).length" class="check-preview__wrong-numbers">
                    <li
                        v-for="row in question.wrong_numbers"
                        :key="row.value"
                        class="check-preview__chip"
                        data-testid="wrong-number-chip"
                    >
                        {{ t('lessons.checks.wrongNumberLabel', { value: numberText(row.value, lang) }) }}
                        <span :lang="lang">{{ row.misconception.title }}</span>
                    </li>
                </ul>

                <div v-if="question.type === 'match'" class="check-preview__answer">
                    <p class="check-preview__label">{{ t('lessons.checks.pairs') }}</p>
                    <ul class="check-preview__pairs" :lang="lang">
                        <li
                            v-for="item in question.items"
                            :key="item.id"
                            class="check-preview__pair"
                            data-testid="check-preview-pair"
                        >
                            <span class="check-preview__pair-line">
                                <span>{{ item.text }}</span>
                                <span
                                    class="check-preview__arrow"
                                    role="img"
                                    :aria-label="t('lessons.checks.matches')"
                                    :lang="locale"
                                    >{{ ' ↔ ' }}</span
                                >
                                <span>{{ item.match_text }}</span>
                            </span>
                            <span
                                v-if="item.feedback"
                                class="check-preview__feedback lesson-text"
                                data-testid="check-preview-pair-note"
                            >
                                <span class="check-preview__label" :lang="locale">{{
                                    `${t('lessons.checks.pairFeedback')}: `
                                }}</span>
                                {{ item.feedback }}
                            </span>
                        </li>
                    </ul>
                </div>

                <div v-if="question.type === 'order'" class="check-preview__answer">
                    <p class="check-preview__label">{{ t('lessons.checks.order') }}</p>
                    <ol class="check-preview__order">
                        <li
                            v-for="(item, index) in question.items"
                            :key="item.id"
                            class="check-preview__step"
                            data-testid="check-preview-step"
                        >
                            <span class="check-preview__step-no" aria-hidden="true">{{
                                formatInteger(index + 1)
                            }}</span>
                            <span class="check-preview__step-text" :lang="lang">{{ item.text }}</span>
                        </li>
                    </ol>
                </div>

                <p v-if="question.hint" class="check-preview__hint">
                    <span class="check-preview__label">{{ `${t('lessons.checks.hint')}: ` }}</span>
                    <span class="lesson-text" :lang="lang">{{ question.hint }}</span>
                </p>
                <p class="check-preview__explanation">
                    <span class="check-preview__label">{{ `${t('lessons.checks.explanation')}: ` }}</span>
                    <span class="lesson-text" :lang="lang">{{ question.explanation }}</span>
                </p>
            </li>
        </ol>
    </section>
</template>
