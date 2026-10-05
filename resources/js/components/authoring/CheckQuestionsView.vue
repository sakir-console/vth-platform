<script setup lang="ts">
/**
 * The check questions of a version that cannot be edited here (in review,
 * published, superseded, withdrawn or discarded), read-only and with their
 * answers (D-173): per language the prompt, explanation and hint, the options
 * or tiles with the correct one marked by an icon and words and the reason
 * of every wrong one, the number answer, the pairs, or the items in their
 * correct order, and (Phase 5) the misconception each wrong answer is linked
 * to. Author text is rendered as text.
 */
import '@css/panel/authoring.css';

import { useI18n } from 'vue-i18n';

import type { AvailableMisconception, EditorCheckQuestion } from '@/api/content';
import type { Locale, LocalizedText } from '@/api/contentTypes';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { textOf } from '@/utils/studio';

const props = withDefaults(
    defineProps<{
        questions: EditorCheckQuestion[];
        concepts?: { learning_concept_id: string; key: string; name: LocalizedText }[];
        /** The version's catalogue, naming the linked misconceptions (Phase 5). */
        misconceptions?: AvailableMisconception[];
    }>(),
    { concepts: () => [], misconceptions: () => [] },
);

const { t, locale } = useI18n();
const { formatInteger } = useLocaleFormat();

const languagesOf = (question: EditorCheckQuestion): Locale[] =>
    question.translations.en === null ? ['bn'] : ['bn', 'en'];

function conceptName(id: string | null): string {
    if (id === null) {
        return t('authoring.checks.view.noConcept');
    }

    const concept = props.concepts.find((candidate) => candidate.learning_concept_id === id);

    return concept ? textOf(locale.value, concept.name) || concept.key : t('authoring.checks.conceptGone');
}

function misconceptionName(id: string): string {
    const found = props.misconceptions.find((entry) => entry.learning_misconception_id === id);

    return found ? textOf(locale.value, found.title) || found.key : t('authoring.misconceptions.unknown');
}

const sorted = <T extends { position: number }>(list: T[]): T[] => [...list].sort((a, b) => a.position - b.position);
</script>

<template>
    <div class="authoring-checks-view" data-testid="check-questions-view">
        <p v-if="questions.length === 0" class="p-empty">{{ t('authoring.checks.view.none') }}</p>
        <ol v-else class="check-preview__list">
            <li
                v-for="question in sorted(questions)"
                :key="question.id"
                class="check-preview__item"
                data-testid="check-question-view"
                :data-type="question.type"
            >
                <p class="check-preview__meta">
                    {{
                        t('lessons.checks.questionOf', {
                            position: formatInteger(question.position),
                            type: t(`lessons.checks.types.${question.type}`),
                        })
                    }}
                    · {{ t('lessons.checks.concept') }}: {{ conceptName(question.learning_concept_id) }}
                </p>
                <div
                    v-for="lang in languagesOf(question)"
                    :key="lang"
                    class="authoring-checks-view__lang"
                    :data-locale="lang"
                >
                    <p class="authoring-checks-view__language">{{ t(`authoring.blocks.languages.${lang}`) }}</p>
                    <p class="check-preview__prompt lesson-text" :lang="lang">
                        {{ question.translations[lang]?.prompt ?? '—' }}
                    </p>

                    <ul v-if="question.options.length" class="check-preview__options">
                        <li
                            v-for="option in sorted(question.options)"
                            :key="option.id"
                            class="check-preview__option"
                            :class="{ 'is-correct': option.is_correct }"
                        >
                            <span class="check-preview__text" :lang="lang">{{
                                option.translations[lang]?.text ?? '—'
                            }}</span>
                            <span v-if="option.is_correct" class="check-preview__mark"
                                ><span aria-hidden="true">✓ </span>{{ t('lessons.checks.correct') }}</span
                            >
                            <span
                                v-if="!option.is_correct && option.learning_misconception_id"
                                class="check-preview__chip"
                                data-testid="misconception-chip"
                                >{{
                                    t('lessons.checks.mistake', {
                                        title: misconceptionName(option.learning_misconception_id),
                                    })
                                }}</span
                            >
                            <span v-if="option.translations[lang]?.feedback" class="check-preview__feedback">
                                <span class="check-preview__label">{{ `${t('lessons.checks.feedback')}: ` }}</span>
                                <span class="lesson-text" :lang="lang">{{ option.translations[lang]?.feedback }}</span>
                            </span>
                        </li>
                    </ul>

                    <ul v-if="question.type === 'match'" class="check-preview__pairs">
                        <li
                            v-for="item in sorted(question.items)"
                            :key="item.id"
                            class="check-preview__pair"
                            data-testid="check-preview-pair"
                        >
                            <span class="check-preview__pair-line">
                                <span :lang="lang">{{ item.translations[lang]?.text ?? '—' }}</span>
                                <span
                                    class="check-preview__arrow"
                                    role="img"
                                    :aria-label="t('lessons.checks.matches')"
                                    >{{ ' ↔ ' }}</span
                                >
                                <span :lang="lang">{{ item.translations[lang]?.match_text ?? '—' }}</span>
                            </span>
                            <span
                                v-if="item.translations[lang]?.feedback"
                                class="check-preview__feedback"
                                data-testid="check-preview-pair-note"
                            >
                                <span class="check-preview__label">{{ `${t('lessons.checks.pairFeedback')}: ` }}</span>
                                <span class="lesson-text" :lang="lang">{{ item.translations[lang]?.feedback }}</span>
                            </span>
                        </li>
                    </ul>
                    <ol v-if="question.type === 'order'" class="check-preview__order">
                        <li
                            v-for="(item, index) in sorted(question.items)"
                            :key="item.id"
                            class="check-preview__step"
                            data-testid="check-preview-step"
                        >
                            <span class="check-preview__step-no" aria-hidden="true">{{
                                formatInteger(index + 1)
                            }}</span>
                            <span class="check-preview__step-text" :lang="lang">{{
                                item.translations[lang]?.text ?? '—'
                            }}</span>
                        </li>
                    </ol>

                    <p v-if="question.translations[lang]?.hint" class="check-preview__hint">
                        <span class="check-preview__label">{{ `${t('lessons.checks.hint')}: ` }}</span>
                        <span class="lesson-text" :lang="lang">{{ question.translations[lang]?.hint }}</span>
                    </p>
                    <p class="check-preview__explanation">
                        <span class="check-preview__label">{{ `${t('lessons.checks.explanation')}: ` }}</span>
                        <span class="lesson-text" :lang="lang">{{
                            question.translations[lang]?.explanation ?? '—'
                        }}</span>
                    </p>
                </div>
                <p v-if="question.type === 'number'" class="check-preview__answer">
                    <span class="check-preview__label">{{ `${t('lessons.checks.answer')}: ` }}</span>
                    {{ question.number_answer === null ? '—' : formatInteger(question.number_answer) }}
                </p>
                <ul v-if="(question.wrong_numbers ?? []).length" class="check-preview__wrong-numbers">
                    <li
                        v-for="row in question.wrong_numbers"
                        :key="row.value"
                        class="check-preview__chip"
                        data-testid="wrong-number-chip"
                    >
                        {{
                            t('lessons.checks.wrongNumber', {
                                value: formatInteger(row.value),
                                title: misconceptionName(row.learning_misconception_id),
                            })
                        }}
                    </li>
                </ul>
            </li>
        </ol>
    </div>
</template>
