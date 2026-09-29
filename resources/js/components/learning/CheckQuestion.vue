<script setup lang="ts">
/**
 * One check question as its mini-game (§10.5, D-191), with the answer's
 * submit button. It keeps the child's unsent choice and sends exactly the
 * field its type needs: choices and blanks `option_key`, numbers `number`,
 * matches and orders `arrangement` (shown keys). Nothing marks a right answer
 * before the server's response.
 */
import '@css/panel/learning.css';

import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

import type { AnswerInput, CheckQuestionView } from '@/api/learning';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { toLatinDigits } from '@/utils/digits';

import ChoiceGame from './games/ChoiceGame.vue';
import FillBlankGame from './games/FillBlankGame.vue';
import MatchPairsGame from './games/MatchPairsGame.vue';
import NumberGame from './games/NumberGame.vue';
import OrderGame from './games/OrderGame.vue';

export type AnswerPayload = Omit<AnswerInput, 'request_key' | 'run_question_id'>;

const props = withDefaults(defineProps<{ question: CheckQuestionView; pending?: boolean }>(), { pending: false });
const emit = defineEmits<{ submit: [answer: AnswerPayload] }>();

const { t } = useI18n();
const { formatDigits } = useLocaleFormat();

const option = ref<number | null>(null);
const number = ref('');
const pairs = ref<(number | null)[]>([]);
const order = ref<number[]>([]);

/** A new question starts empty; an answered one shows the child's answer, locked. */
watch(
    () => props.question.id,
    () => {
        const answer = props.question.answer;
        option.value = answer?.option_key ?? null;
        number.value =
            answer?.number === null || answer?.number === undefined ? '' : formatDigits(String(answer.number));
        pairs.value =
            props.question.type === 'match' && answer?.arrangement
                ? [...answer.arrangement]
                : (props.question.pairs?.left ?? []).map(() => null);
        order.value =
            props.question.type === 'order' && answer?.arrangement
                ? [...answer.arrangement]
                : props.question.items.map((item) => item.key);
    },
    { immediate: true },
);

const locked = computed(() => props.question.answer !== null);

const payload = computed<AnswerPayload | null>(() => {
    switch (props.question.type) {
        case 'choice':
        case 'blank':
            return option.value === null ? null : { option_key: option.value as 1 | 2 | 3 | 4 };
        case 'number': {
            const value = toLatinDigits(number.value.trim());

            return /^-?\d{1,5}$/.test(value) ? { number: value } : null;
        }
        case 'match': {
            const keys = pairs.value;
            const complete = keys.length > 0 && keys.every((key) => key !== null);

            // A permutation of the shown right keys; the server refuses anything else (422 arrangement_invalid).
            return complete && new Set(keys).size === keys.length ? { arrangement: keys as number[] } : null;
        }
        case 'order':
            return order.value.length > 0 ? { arrangement: [...order.value] } : null;
    }

    return null;
});

const canSubmit = computed(() => payload.value !== null && !locked.value && !props.pending);

function submit(): void {
    if (canSubmit.value && payload.value !== null) {
        emit('submit', payload.value);
    }
}
</script>

<template>
    <form
        class="learn-question"
        data-testid="check-question"
        :data-type="question.type"
        novalidate
        @submit.prevent="submit"
    >
        <ChoiceGame v-if="question.type === 'choice'" v-model="option" :question="question" :disabled="locked" />
        <FillBlankGame v-else-if="question.type === 'blank'" v-model="option" :question="question" :disabled="locked" />
        <NumberGame v-else-if="question.type === 'number'" v-model="number" :question="question" :disabled="locked" />
        <MatchPairsGame v-else-if="question.type === 'match'" v-model="pairs" :question="question" :disabled="locked" />
        <OrderGame v-else v-model="order" :question="question" :disabled="locked" />

        <div v-if="!locked" class="p-actions">
            <button
                type="submit"
                class="btn btn--brand learn-action"
                data-testid="check-submit"
                :disabled="!canSubmit"
                :aria-disabled="!canSubmit ? 'true' : undefined"
                :aria-busy="pending ? 'true' : undefined"
            >
                {{ t('learning.check.submit') }}
            </button>
        </div>
    </form>
</template>
