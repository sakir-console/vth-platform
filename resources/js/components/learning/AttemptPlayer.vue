<script setup lang="ts">
/**
 * An in-app class check (Phase 5, S2–S5; D-208, D-227): one question at a time
 * with the Phase 4 mini-games, a confirm step before each answer ("উত্তর
 * দেবে?"), the progress, a list of answered and unanswered questions, and the
 * hand-in with a confirmation naming the unanswered count. Each game gets the
 * item as its question (`id` = `item_id`, `answer: null`) and is disabled once
 * answered; an answered or resumed item shows the child's own choice from
 * `given`, and an unanswered one the child's unsent draft. Nothing here ever
 * says whether an answer was right: no feedback, stars, hints or explanations,
 * and `AnswerFeedback` is never mounted. The page sends the writes; drafts live
 * in this component's memory only (§9.7).
 */
import '@css/panel/learning.css';

import { computed, nextTick, reactive, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

import type { AttemptAnswerInput, AttemptQuestionView, AttemptState } from '@/api/assessments';
import type { CheckQuestionView } from '@/api/learning';
import ConfirmDialog from '@/components/panel/ConfirmDialog.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { toLatinDigits } from '@/utils/digits';

import ChoiceGame from './games/ChoiceGame.vue';
import FillBlankGame from './games/FillBlankGame.vue';
import MatchPairsGame from './games/MatchPairsGame.vue';
import NumberGame from './games/NumberGame.vue';
import OrderGame from './games/OrderGame.vue';

export type AttemptAnswerPayload = Omit<AttemptAnswerInput, 'request_key' | 'item_id'>;

const props = withDefaults(
    defineProps<{
        questions: AttemptQuestionView[];
        attempt: AttemptState;
        pending?: boolean;
        error?: string;
        note?: string;
    }>(),
    { pending: false, error: '', note: '' },
);
const emit = defineEmits<{ answer: [itemId: string, answer: AttemptAnswerPayload]; handIn: [] }>();

const { t } = useI18n();
const { formatInteger, formatDigits } = useLocaleFormat();

interface Draft {
    option: number | null;
    number: string;
    pairs: (number | null)[];
    order: number[];
}

/** The child's unsent choices, per item, in memory only. */
const drafts = reactive<Record<string, Draft>>({});
const index = ref(0);
const confirming = ref(false);
const handInOpen = ref(false);
const announcement = ref('');
const heading = ref<HTMLElement | null>(null);
/** Keyboard focus follows the answer flow: answer → "yes" → the next question (WCAG 2.4.3). */
const answerButton = ref<HTMLButtonElement | null>(null);
const confirmYes = ref<HTMLButtonElement | null>(null);
const nextButton = ref<HTMLButtonElement | null>(null);

function firstOpenIndex(): number {
    const found = props.questions.findIndex((question) => !question.answered && !question.unavailable);

    return found === -1 ? 0 : found;
}

index.value = firstOpenIndex();

const current = computed<AttemptQuestionView | null>(() => props.questions[index.value] ?? null);

function emptyDraft(question: AttemptQuestionView): Draft {
    return {
        option: null,
        number: '',
        pairs: (question.pairs?.left ?? []).map(() => null),
        order: question.items.map((item) => item.key),
    };
}

/** The unsent draft of a question (read only; drafts are created when a question is shown). */
function draftFor(question: AttemptQuestionView): Draft {
    return drafts[question.item_id] ?? emptyDraft(question);
}

watch(
    () => current.value?.item_id,
    () => {
        const question = current.value;

        if (question !== null && drafts[question.item_id] === undefined) {
            drafts[question.item_id] = emptyDraft(question);
        }
    },
    { immediate: true },
);

/** The item as the games know a question: its item id, and never an answer or its correctness. */
const game = computed<CheckQuestionView | null>(() => {
    const question = current.value;

    if (question === null || question.unavailable) {
        return null;
    }

    return {
        id: question.item_id,
        position: question.position,
        type: question.type,
        lang: question.lang,
        prompt: question.prompt,
        options: question.options,
        items: question.items,
        pairs: question.pairs,
        sentence: question.sentence,
        answer: null,
    };
});

const locked = computed(() => current.value === null || current.value.answered || current.value.unavailable);

/** What the game shows: the child's own stored answer once given, else the unsent draft. */
const option = computed<number | null>({
    get: () => {
        const question = current.value;

        return question === null
            ? null
            : question.answered
              ? (question.given?.option_key ?? null)
              : draftFor(question).option;
    },
    set: (value) => {
        if (current.value !== null && !locked.value) {
            draftFor(current.value).option = value;
            confirming.value = false;
        }
    },
});
const number = computed<string>({
    get: () => {
        const question = current.value;

        if (question === null) {
            return '';
        }

        if (question.answered) {
            return question.given?.number === null || question.given?.number === undefined
                ? ''
                : formatDigits(String(question.given.number));
        }

        return draftFor(question).number;
    },
    set: (value) => {
        if (current.value !== null && !locked.value) {
            draftFor(current.value).number = value;
            confirming.value = false;
        }
    },
});
const pairs = computed<(number | null)[]>({
    get: () => {
        const question = current.value;

        if (question === null) {
            return [];
        }

        return question.answered ? [...(question.given?.arrangement ?? [])] : draftFor(question).pairs;
    },
    set: (value) => {
        if (current.value !== null && !locked.value) {
            draftFor(current.value).pairs = value;
            confirming.value = false;
        }
    },
});
const order = computed<number[]>({
    get: () => {
        const question = current.value;

        if (question === null) {
            return [];
        }

        if (question.answered) {
            return question.given?.arrangement
                ? [...question.given.arrangement]
                : question.items.map((item) => item.key);
        }

        return draftFor(question).order;
    },
    set: (value) => {
        if (current.value !== null && !locked.value) {
            draftFor(current.value).order = value;
            confirming.value = false;
        }
    },
});

/** Exactly the field the item's type needs (the Phase 4 L9 rules), or null while incomplete. */
const payload = computed<AttemptAnswerPayload | null>(() => {
    const question = current.value;

    if (question === null || locked.value) {
        return null;
    }

    switch (question.type) {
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

            return complete && new Set(keys).size === keys.length ? { arrangement: keys as number[] } : null;
        }
        case 'order':
            return order.value.length > 0 ? { arrangement: [...order.value] } : null;
    }

    return null;
});

const canAnswer = computed(() => payload.value !== null && !props.pending);
const unanswered = computed(
    () => props.questions.filter((question) => !question.answered && !question.unavailable).length,
);

function askToAnswer(): void {
    if (canAnswer.value) {
        confirming.value = true;
        // The answer button leaves the page; focus the question that replaced it.
        void nextTick(() => confirmYes.value?.focus());
    }
}

function cancelConfirm(): void {
    confirming.value = false;
    void nextTick(() => answerButton.value?.focus());
}

function sendAnswer(): void {
    if (current.value !== null && payload.value !== null && !props.pending) {
        emit('answer', current.value.item_id, payload.value);
    }
}

function go(to: number): void {
    if (to < 0 || to >= props.questions.length) {
        return;
    }

    index.value = to;
    confirming.value = false;
    void nextTick(() => heading.value?.focus());
}

function nextOpen(): void {
    const after = props.questions.findIndex(
        (question, position) => position > index.value && !question.answered && !question.unavailable,
    );

    go(after === -1 ? Math.min(index.value + 1, props.questions.length - 1) : after);
}

// An answer is kept: say so, and leave the confirm step.
watch(
    () => current.value?.answered,
    (answered, before) => {
        if (answered === true && before === false) {
            confirming.value = false;
            announcement.value = '';
            void nextTick(() => {
                announcement.value = t('learning.assessments.saved');
                // The confirm step is gone: go on from "next", or from the question when it is the last one.
                (nextButton.value ?? heading.value)?.focus();
            });
        }
    },
);

// A reloaded attempt (another tab, a withdrawn question) may have fewer questions.
watch(
    () => props.questions.length,
    (length) => {
        if (index.value >= length) {
            index.value = firstOpenIndex();
        }
    },
);

function stateOf(question: AttemptQuestionView): string {
    if (question.unavailable) {
        return t('learning.assessments.removed');
    }

    return question.answered ? t('learning.assessments.answered') : t('learning.assessments.notAnswered');
}

const handInText = computed(() =>
    unanswered.value > 0
        ? t('learning.assessments.handInConfirm', { count: formatInteger(unanswered.value) })
        : t('learning.assessments.handInConfirmAll'),
);

/** Closes the hand-in question; the page replaces this player once the attempt is handed in. */
function closeHandIn(): void {
    if (!props.pending) {
        handInOpen.value = false;
    }
}
</script>

<template>
    <div class="attempt-player learn-question" data-testid="attempt-player">
        <p class="attempt-player__progress" data-testid="attempt-progress">
            {{
                t('learning.assessments.progress', {
                    total: formatInteger(attempt.total),
                    answered: formatInteger(attempt.answered),
                })
            }}
        </p>
        <p class="attempt-player__live" role="status" aria-live="polite" data-testid="attempt-live">
            {{ announcement }}
        </p>
        <p v-if="note" class="p-note" role="status">{{ note }}</p>
        <PanelAlert v-if="error && !handInOpen" :message="error" />

        <section
            v-if="current"
            class="panel-card learn-card attempt-player__question"
            aria-labelledby="attempt-counter"
        >
            <h2 id="attempt-counter" ref="heading" class="learn-round__counter" tabindex="-1">
                {{
                    t('learning.check.questionOf', {
                        current: formatInteger(index + 1),
                        total: formatInteger(questions.length),
                    })
                }}
            </h2>

            <p v-if="current.unavailable" class="p-note" data-testid="attempt-removed">
                {{ t('learning.assessments.removed') }}
            </p>

            <form
                v-else-if="game"
                class="learn-question"
                data-testid="attempt-question"
                :data-type="game.type"
                :data-answered="current.answered ? 'true' : 'false'"
                novalidate
                @submit.prevent="askToAnswer"
            >
                <ChoiceGame v-if="game.type === 'choice'" v-model="option" :question="game" :disabled="locked" />
                <FillBlankGame v-else-if="game.type === 'blank'" v-model="option" :question="game" :disabled="locked" />
                <NumberGame v-else-if="game.type === 'number'" v-model="number" :question="game" :disabled="locked" />
                <MatchPairsGame v-else-if="game.type === 'match'" v-model="pairs" :question="game" :disabled="locked" />
                <OrderGame v-else v-model="order" :question="game" :disabled="locked" />

                <p v-if="current.answered" class="attempt-player__given" data-testid="attempt-answered">
                    {{ t('learning.assessments.answered') }}
                </p>

                <div
                    v-else-if="confirming"
                    class="attempt-player__confirm"
                    role="group"
                    aria-labelledby="attempt-confirm-prompt"
                    data-testid="attempt-confirm"
                >
                    <p id="attempt-confirm-prompt" class="learn-card__lead">{{ t('learning.assessments.confirm') }}</p>
                    <div class="p-actions">
                        <button
                            ref="confirmYes"
                            type="button"
                            class="btn btn--brand learn-action"
                            aria-describedby="attempt-confirm-prompt"
                            data-testid="attempt-confirm-yes"
                            :disabled="pending"
                            :aria-busy="pending ? 'true' : undefined"
                            @click="sendAnswer"
                        >
                            {{ t('learning.assessments.confirmYes') }}
                        </button>
                        <button
                            type="button"
                            class="btn btn--ghost learn-action"
                            :disabled="pending"
                            data-testid="attempt-confirm-no"
                            @click="cancelConfirm"
                        >
                            {{ t('learning.assessments.confirmNo') }}
                        </button>
                    </div>
                </div>

                <div v-else class="p-actions">
                    <button
                        ref="answerButton"
                        type="submit"
                        class="btn btn--brand learn-action"
                        data-testid="attempt-answer"
                        :disabled="!canAnswer"
                        :aria-disabled="!canAnswer ? 'true' : undefined"
                    >
                        {{ t('learning.assessments.answer') }}
                    </button>
                </div>
            </form>

            <div class="p-actions attempt-player__moves">
                <button
                    v-if="index > 0"
                    type="button"
                    class="btn btn--ghost learn-action"
                    data-testid="attempt-previous"
                    @click="go(index - 1)"
                >
                    {{ t('learning.assessments.previous') }}
                </button>
                <button
                    v-if="index < questions.length - 1"
                    type="button"
                    ref="nextButton"
                    class="btn btn--ghost learn-action"
                    data-testid="attempt-next"
                    @click="nextOpen"
                >
                    {{ t('learning.assessments.next') }}
                </button>
            </div>
        </section>

        <nav class="panel-card learn-card attempt-player__review" :aria-label="t('learning.assessments.review')">
            <h2 class="panel-card__title">{{ t('learning.assessments.review') }}</h2>
            <ol class="attempt-review" data-testid="attempt-review">
                <li v-for="(question, position) in questions" :key="question.item_id">
                    <button
                        type="button"
                        class="attempt-review__item"
                        :class="{ 'is-answered': question.answered, 'is-removed': question.unavailable }"
                        :aria-current="position === index ? 'step' : undefined"
                        @click="go(position)"
                    >
                        <span class="attempt-review__number">{{
                            t('learning.assessments.goTo', { number: formatInteger(position + 1) })
                        }}</span>
                        <span class="attempt-review__state">{{ stateOf(question) }}</span>
                    </button>
                </li>
            </ol>
            <div class="p-actions">
                <button
                    type="button"
                    class="btn btn--brand learn-action"
                    data-testid="attempt-hand-in"
                    :disabled="pending"
                    @click="handInOpen = true"
                >
                    {{ t('learning.assessments.handIn') }}
                </button>
            </div>
        </nav>

        <ConfirmDialog
            :open="handInOpen"
            :title="t('learning.assessments.handInTitle')"
            :text="handInText"
            :confirm-label="t('learning.assessments.handIn')"
            :busy="pending"
            :error="error"
            @close="closeHandIn"
            @confirm="emit('handIn')"
        />
    </div>
</template>
