<script setup lang="ts">
/**
 * One question of the open round at a time ("Question 1 of 3"), then the
 * answer's feedback and "Next question" (§10.5). No time limit. Focus moves to
 * the feedback after each answer and to the question heading when the next
 * question appears.
 */
import '@css/panel/learning.css';

import { computed, nextTick, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { RouteLocationRaw } from 'vue-router';

import type { CheckQuestionView, CheckRound, RewardDelta } from '@/api/learning';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

import AnswerFeedback from './AnswerFeedback.vue';
import Celebration from './Celebration.vue';
import CheckQuestion, { type AnswerPayload } from './CheckQuestion.vue';

export interface AnsweredQuestion {
    question: CheckQuestionView;
    rewards: RewardDelta;
}

const props = withDefaults(
    defineProps<{
        round: CheckRound;
        questionId: string | null;
        pending?: boolean;
        result?: AnsweredQuestion | null;
        showSimpler?: boolean;
        lessonAgain?: RouteLocationRaw | null;
        hasNext?: boolean;
    }>(),
    { pending: false, result: null, showSimpler: false, lessonAgain: null, hasNext: false },
);
const emit = defineEmits<{ submit: [question: CheckQuestionView, answer: AnswerPayload]; simpler: []; next: [] }>();

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();
const root = ref<HTMLElement | null>(null);
const heading = ref<HTMLElement | null>(null);

const index = computed(() =>
    Math.max(
        0,
        props.round.questions.findIndex((entry) => entry.id === props.questionId),
    ),
);
const question = computed<CheckQuestionView | undefined>(() => {
    const shown = props.round.questions[index.value];

    return props.result !== null && props.result.question.id === shown?.id ? props.result.question : shown;
});
const shownResult = computed(() =>
    props.result !== null && props.result.question.id === question.value?.id ? props.result : null,
);

watch(shownResult, (result) => {
    if (result !== null) {
        void nextTick(() => root.value?.querySelector<HTMLElement>('.celebration, .answer-feedback')?.focus());
    }
});

watch(
    () => props.questionId,
    (next, previous) => {
        if (previous !== undefined && next !== previous) {
            void nextTick(() => heading.value?.focus());
        }
    },
);

defineExpose({ focus: () => heading.value?.focus() });
</script>

<template>
    <div ref="root" class="learn-round">
        <h2 ref="heading" class="learn-round__counter" tabindex="-1">
            {{
                t('learning.check.questionOf', {
                    current: formatInteger(index + 1),
                    total: formatInteger(round.questions.length),
                })
            }}
        </h2>
        <CheckQuestion
            v-if="question"
            :key="question.id"
            :question="question"
            :pending="pending"
            @submit="(answer) => emit('submit', question!, answer)"
        />
        <template v-if="shownResult && shownResult.question.answer">
            <Celebration v-if="shownResult.question.answer.correct" :rewards="shownResult.rewards" />
            <AnswerFeedback
                :answer="shownResult.question.answer"
                :lang="shownResult.question.lang"
                :show-simpler="showSimpler"
                :lesson-again="lessonAgain"
                :pending="pending"
                @simpler="emit('simpler')"
            />
            <div v-if="hasNext" class="p-actions">
                <button
                    type="button"
                    class="btn btn--brand learn-action"
                    data-testid="next-question"
                    :disabled="pending"
                    :aria-disabled="pending ? 'true' : undefined"
                    @click="emit('next')"
                >
                    {{ t('learning.check.next') }}
                </button>
            </div>
        </template>
    </div>
</template>
