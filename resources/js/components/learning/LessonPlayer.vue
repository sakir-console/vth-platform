<script setup lang="ts">
/**
 * The lesson player (§10.5): one explanation at a time as a slide deck, then
 * the check round as mini-games, then the result. It keeps the run's play
 * mode, one pending flag for its writes (L7, L8, L9) and the child's place in
 * the round; the server decides every state. A refusal that only an
 * out-of-date screen can meet reloads the run (L6) and explains gently in a
 * `role="status"` note. Nothing about playback is sent to the server.
 */
import '@css/panel/learning.css';

import { computed, nextTick, onBeforeUnmount, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import { VARIANTS } from '@/api/contentTypes';
import type {
    CheckQuestionView,
    DeliveredVariant,
    LearningRun,
    LearningRunState,
    LearningRunStatus,
} from '@/api/learning';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import SlidePlayer, { type SlidePlayerLabels } from '@/components/slides/SlidePlayer.vue';
import type { PlayMode } from '@/components/slides/useSlidePlayback';
import { useLearningApi } from '@/composables/useLearningApi';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { learningErrorMessage } from '@/utils/learning';

import AnswerFeedback from './AnswerFeedback.vue';
import Celebration from './Celebration.vue';
import type { AnswerPayload } from './CheckQuestion.vue';
import CheckRound, { type AnsweredQuestion } from './CheckRound.vue';
import ExplainAgainBar from './ExplainAgainBar.vue';
import HelpCard from './HelpCard.vue';
import NextStepCard from './NextStepCard.vue';
import RunResult from './RunResult.vue';
import RunReview from './RunReview.vue';
import { useLearnerWrite } from './useLearnerWrite';
import VariantNotice from './VariantNotice.vue';

const props = defineProps<{ run: LearningRun; instituteId: string }>();

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();
const api = useLearningApi();
const { pending, error, note, write } = useLearnerWrite();

const state = shallowRef<LearningRun>(props.run);
/** The play mode the child chose on the first start card; kept for every later deck of this run. */
const mode = ref<PlayMode | null>(null);
const notice = ref('');
const heading = ref<HTMLElement | null>(null);
const player = ref<{ pause?: () => void; endHeld?: boolean } | null>(null);
/**
 * The end card has only just followed an interactive game (O-16): the buttons kept below the player ignore a finger
 * for a moment too, like the card (`slide-end-hold`), so a double tap on the last slide cannot press them.
 */
const endHeld = computed(() => player.value?.endHeld === true);
const round = ref<{ focus: () => void } | null>(null);
const resultRoot = ref<HTMLElement | null>(null);

/** The question shown in the open round, the child's last answer, and whether a deck is shown while checking. */
const questionId = ref<string | null>(null);
const lastAnswer = shallowRef<AnsweredQuestion | null>(null);
const deckShown = ref(false);
/**
 * Counts the explanations delivered in this player. The slide player is keyed on it, so every new
 * explanation starts again at slide 1 in the chosen mode, also when the server sends the same variant
 * again (a lesson with one explanation, or the last alternative repeated).
 */
const deckRound = ref(0);

type Stage = LearningRunStatus | 'withdrawn';

const stage = computed<Stage>(() => (state.value.content_withdrawn ? 'withdrawn' : state.value.status));
const entry = computed(
    () => state.value.lesson?.variants.find((candidate) => candidate.variant === state.value.current_variant) ?? null,
);
const lessonLang = computed(() => state.value.lesson?.locale ?? state.value.lang);
const labels = computed<SlidePlayerLabels>(() => ({
    startTitle: t('learning.player.startTitle'),
    startAutoplay: t('learning.player.startAutoplay'),
    startManual: t('learning.player.startManual'),
    endTitle: t('learning.player.endTitle'),
}));

const params = computed(() => ({ instituteId: props.instituteId }));
const lessonLink = computed(() => ({
    name: 'student-learn-lesson',
    params: { ...params.value, classSubjectId: state.value.class_subject_id, contentId: state.value.content_id },
}));
const subjectLink = computed(() => ({
    name: 'student-learn-subject',
    params: { ...params.value, classSubjectId: state.value.class_subject_id },
}));

/**
 * A targeted practice run (Phase 5, D-206): labelled "{minutes} মিনিটের অনুশীলন · {learner_title}" with the
 * child-facing title only, and never pointing at lesson-only places (the lesson launcher, the next lesson).
 */
const practice = computed(() => state.value.kind === 'practice');
const practiceHeader = computed(() => {
    const focus = state.value.focus_misconception;
    const minutes = state.value.lesson?.estimated_minutes ?? null;

    if (!practice.value || focus === null) {
        return null;
    }

    return {
        keypath: minutes === null ? 'learning.practice.runHeaderPlain' : 'learning.practice.runHeader',
        minutes: minutes === null ? '' : formatInteger(minutes),
        title: focus.learner_title,
        lang: focus.lang,
    };
});
/** Where "start again" goes after a run closed: the practice launcher for a practice run, else the lesson's. */
const restartLink = computed(() => {
    const focus = state.value.focus_misconception;

    if (!practice.value) {
        return lessonLink.value;
    }

    return focus === null
        ? subjectLink.value
        : {
              name: 'student-learn-practice',
              params: {
                  ...params.value,
                  classSubjectId: state.value.class_subject_id,
                  misconceptionId: focus.learning_misconception_id,
              },
          };
});

/** A full run may ask for a simpler explanation after a mistake while its round is open (D-192). */
const offersSimpler = computed(
    () => state.value.mode === 'full' && state.value.status === 'checking' && state.value.lesson !== null,
);
/** A check-only review links to its lesson instead (D-192); a probe offers neither, because the walk teaches. */
const lessonAgain = computed(() =>
    state.value.mode === 'check_only' && state.value.kind === 'review' ? lessonLink.value : null,
);

function firstUnanswered(): string | null {
    const questions = state.value.round?.questions ?? [];

    return (questions.find((question) => question.answer === null) ?? questions[questions.length - 1])?.id ?? null;
}

const hasNext = computed(
    () =>
        state.value.status === 'checking' &&
        (state.value.round?.questions ?? []).some((question) => question.answer === null),
);

// "I've read it" waits for the minimum reading time, counted from each response's arrival (§6.4).
const readReady = ref(true);
let readTimer: ReturnType<typeof setTimeout> | undefined;

function armReadWait(ms: number | null): void {
    clearTimeout(readTimer);

    if (ms !== null && ms > 0) {
        readReady.value = false;
        readTimer = setTimeout(() => {
            readReady.value = true;
        }, ms);
    } else {
        readReady.value = true;
    }
}

onBeforeUnmount(() => clearTimeout(readTimer));

/** Adds a delivered explanation to the lesson when it is missing there, in the fixed variant order. */
function withVariant(lesson: LearningRun['lesson'], variant: DeliveredVariant | null): LearningRun['lesson'] {
    if (lesson === null || variant === null || lesson.variants.some((known) => known.variant === variant.variant)) {
        return lesson;
    }

    return {
        ...lesson,
        variants: [...lesson.variants, variant].sort(
            (a, b) => VARIANTS.indexOf(a.variant) - VARIANTS.indexOf(b.variant),
        ),
    };
}

function apply(run: LearningRunState, variant: DeliveredVariant | null): void {
    state.value = { ...run, lesson: withVariant(state.value.lesson, variant) };
    armReadWait(run.read_wait_ms);
}

function reset(run: LearningRun): void {
    state.value = run;
    armReadWait(run.read_wait_ms);
    questionId.value = run.status === 'checking' ? firstUnanswered() : null;
    lastAnswer.value = null;
    deckShown.value = false;
}

watch(() => props.run, reset, { immediate: true });

/** Announces a new explanation and moves focus to the player's heading. */
function announce(text: string): void {
    notice.value = '';
    void nextTick(() => {
        notice.value = text;
        heading.value?.focus();
    });
}

async function reload(): Promise<void> {
    try {
        reset(await api.run(props.instituteId, state.value.id));
    } catch (failure) {
        error.value = learningErrorMessage(failure, t);
    }
}

/** L7: the next explanation, while explaining, or after a mistake while a full run's round is open. */
async function explainAgain(): Promise<void> {
    const from = state.value.current_variant;

    if (from === null || pending.value) {
        return;
    }

    player.value?.pause?.();
    const outcome = await write(`confusion:${from}`, (request_key) =>
        api.explainAgain(props.instituteId, state.value.id, {
            request_key,
            from_variant: from,
            block_lineage_id: null,
        }),
    );

    if (outcome === null) {
        return;
    }

    if (outcome.ok) {
        apply(outcome.value.run, outcome.value.variant);
        deckRound.value++;
        lastAnswer.value = state.value.status === 'checking' ? lastAnswer.value : null;
        deckShown.value = state.value.status === 'checking';
        announce(t('learning.player.newExplanation'));
    } else if (outcome.stale) {
        await reload();
    }
}

/** L8: opens the next round, or completes a lesson without questions as read. */
async function check(): Promise<void> {
    if (pending.value || (!state.value.has_questions && !readReady.value)) {
        return;
    }

    player.value?.pause?.();
    const roundNumber = (state.value.rounds_used + 1) as 1 | 2;
    const outcome = await write(`check:${roundNumber}`, (request_key) =>
        api.check(props.instituteId, state.value.id, { request_key, round_number: roundNumber }),
    );

    if (outcome === null) {
        return;
    }

    if (outcome.ok) {
        apply(outcome.value, null);
        lastAnswer.value = null;
        deckShown.value = false;
        questionId.value = state.value.status === 'checking' ? firstUnanswered() : null;
        void nextTick(() => (state.value.status === 'checking' ? round.value?.focus() : focusResult()));
    } else if (outcome.stale) {
        await reload();
    }
}

/** L9: one answer; the response says whether it was right and what the run does next. */
async function answer(question: CheckQuestionView, payload: AnswerPayload): Promise<void> {
    if (pending.value) {
        return;
    }

    // A changed answer is a new action with its own key; a retry of the same answer replays under the old one.
    const outcome = await write(`answer:${question.id}:${JSON.stringify(payload)}`, (request_key) =>
        api.answer(props.instituteId, state.value.id, { request_key, run_question_id: question.id, ...payload }),
    );

    if (outcome === null) {
        return;
    }

    if (outcome.ok) {
        const result = outcome.value;
        lastAnswer.value = { question: result.question, rewards: result.rewards };
        apply(result.run, result.variant);

        if (result.run.status === 'explaining') {
            // A round that was not passed is explained again another way (D-160).
            deckShown.value = false;
            deckRound.value++;
            announce(t('learning.player.reExplained'));
        } else if (result.run.status !== 'checking') {
            // The run is complete: the last answer's feedback gives way to the result, which takes focus.
            lastAnswer.value = null;
            void nextTick(focusResult);
        }
    } else if (outcome.stale) {
        await reload();
    }
}

function nextQuestion(): void {
    if (pending.value) {
        return;
    }

    lastAnswer.value = null;
    questionId.value = firstUnanswered();
}

/** Shows the current explanation again while checking, with no request. */
function showExplanation(): void {
    deckShown.value = true;
    void nextTick(() => heading.value?.focus());
}

function backToQuestions(): void {
    deckShown.value = false;
    notice.value = '';

    if (lastAnswer.value !== null && lastAnswer.value.question.answer !== null) {
        lastAnswer.value = null;
        questionId.value = firstUnanswered();
    }

    void nextTick(() => round.value?.focus());
}

function focusResult(): void {
    resultRoot.value?.querySelector<HTMLElement>('#run-result-title')?.focus();
}
</script>

<template>
    <div
        class="lesson-player"
        data-testid="lesson-player"
        :data-stage="stage"
        :data-substage="stage === 'checking' && deckShown ? 'explain' : undefined"
    >
        <p v-if="state.remediation_id && state.focus_concept" class="lesson-player__banner">
            <i18n-t keypath="learning.player.walkBanner" tag="span" scope="global">
                <template #concept>
                    <RouterLink
                        :to="{
                            name: 'student-learn-remediation',
                            params: { ...params, remediationId: state.remediation_id },
                        }"
                        :lang="state.focus_concept.lang"
                        >{{ state.focus_concept.name || state.focus_concept.key }}</RouterLink
                    >
                </template>
            </i18n-t>
        </p>

        <i18n-t
            v-if="stage !== 'withdrawn' && practiceHeader"
            :keypath="practiceHeader.keypath"
            tag="p"
            class="lesson-player__title"
            data-testid="practice-header"
            scope="global"
        >
            <template #minutes>{{ practiceHeader.minutes }}</template>
            <template #title>
                <span :lang="practiceHeader.lang">{{ practiceHeader.title }}</span>
            </template>
        </i18n-t>
        <p v-else-if="stage !== 'withdrawn' && state.title" class="lesson-player__title" :lang="state.lang">
            {{ state.title }}
        </p>

        <p v-if="note" class="p-note lesson-player__note" role="status">{{ note }}</p>
        <PanelAlert v-if="error" :message="error" />
        <VariantNotice :text="notice" />

        <!-- Withdrawn: no lesson or question text (§8.1). -->
        <section v-if="stage === 'withdrawn'" class="panel-card learn-card">
            <p>{{ t('learning.player.withdrawn') }}</p>
            <div class="p-actions">
                <RouterLink class="btn btn--brand learn-action" :to="subjectLink">{{
                    t('learning.next.backToSubject')
                }}</RouterLink>
            </div>
        </section>

        <section v-else-if="stage === 'expired'" class="panel-card learn-card">
            <p>{{ t(`learning.player.closed.${state.closed_reason ?? 'idle'}`) }}</p>
            <div class="p-actions">
                <RouterLink
                    v-if="state.remediation_id"
                    class="btn btn--brand learn-action"
                    :to="{
                        name: 'student-learn-remediation',
                        params: { ...params, remediationId: state.remediation_id },
                    }"
                    >{{ t('learning.player.toWalk') }}</RouterLink
                >
                <RouterLink v-else class="btn btn--brand learn-action" :to="restartLink">{{
                    practice ? t('learning.practice.startAgain') : t('learning.player.startAgain')
                }}</RouterLink>
            </div>
        </section>

        <template v-else>
            <!--
                The result replaces the last question's feedback: that answer's stars are in the result and its
                explanation in the answer review, so no per-question line is left above the result.
            -->
            <div v-if="stage === 'completed' && state.result" ref="resultRoot" class="lesson-player__result">
                <RunResult :result="state.result" :walk="state.remediation_id !== null" :practice="practice" />
                <RunReview :review="state.review" :withheld="state.review_withheld" />
                <NextStepCard :next="state.result.next" :institute-id="instituteId" :practice="practice" />
            </div>

            <template v-else-if="stage === 'explaining' || (stage === 'checking' && deckShown)">
                <div
                    v-if="stage === 'explaining' && lastAnswer && lastAnswer.question.answer"
                    class="lesson-player__last"
                >
                    <Celebration v-if="lastAnswer.question.answer.correct" :rewards="lastAnswer.rewards" />
                    <AnswerFeedback :answer="lastAnswer.question.answer" :lang="lastAnswer.question.lang" />
                </div>
                <div v-if="entry" class="lesson-player__deck">
                    <h2 ref="heading" class="lesson-player__heading" tabindex="-1" data-testid="variant-heading">
                        {{ t(`learning.player.variantShown.${entry.variant}`) }}
                    </h2>
                    <SlidePlayer
                        :key="deckRound"
                        ref="player"
                        :variant="entry"
                        :lang="lessonLang"
                        :mode="mode"
                        :labels="labels"
                        @update:mode="mode = $event"
                    >
                        <template #end>
                            <ExplainAgainBar
                                v-if="stage === 'explaining'"
                                copy
                                :has-questions="state.has_questions"
                                :pending="pending"
                                :read-ready="readReady"
                                @explain-again="explainAgain"
                                @show-me="check"
                                @finish-reading="check"
                            />
                            <div v-else class="p-actions">
                                <button type="button" class="btn btn--brand learn-action" @click="backToQuestions">
                                    {{ t('learning.player.backToQuestions') }}
                                </button>
                            </div>
                        </template>
                    </SlidePlayer>
                </div>

                <ExplainAgainBar
                    v-if="stage === 'explaining'"
                    :class="{ 'slide-end-hold': endHeld }"
                    :has-questions="state.has_questions"
                    :pending="pending"
                    :read-ready="readReady"
                    @explain-again="explainAgain"
                    @show-me="check"
                    @finish-reading="check"
                />
                <div v-else class="p-actions" :class="{ 'slide-end-hold': endHeld }">
                    <button
                        type="button"
                        class="btn btn--brand learn-action"
                        data-testid="back-to-questions"
                        @click="backToQuestions"
                    >
                        {{ t('learning.player.backToQuestions') }}
                    </button>
                </div>

                <HelpCard
                    v-if="stage === 'explaining' && state.help"
                    :help="state.help"
                    :institute-id="instituteId"
                    :class-subject-id="state.class_subject_id"
                />
            </template>

            <template v-else-if="stage === 'checking' && state.round">
                <i18n-t
                    v-if="state.mode === 'check_only' && state.focus_concept"
                    keypath="learning.player.checkOnly"
                    tag="h2"
                    class="lesson-player__heading"
                    scope="global"
                >
                    <template #concept>
                        <span :lang="state.focus_concept.lang">{{
                            state.focus_concept.name || state.focus_concept.key
                        }}</span>
                    </template>
                </i18n-t>
                <CheckRound
                    ref="round"
                    :round="state.round"
                    :question-id="questionId"
                    :pending="pending"
                    :result="lastAnswer"
                    :show-simpler="offersSimpler"
                    :lesson-again="lessonAgain"
                    :has-next="hasNext"
                    @submit="answer"
                    @simpler="explainAgain"
                    @next="nextQuestion"
                />
                <div v-if="state.mode === 'full' && entry" class="p-actions">
                    <button
                        type="button"
                        class="btn btn--ghost learn-action"
                        data-testid="explanation-again"
                        aria-expanded="false"
                        @click="showExplanation"
                    >
                        {{ t('learning.player.explanationAgain') }}
                    </button>
                </div>
            </template>
        </template>
    </div>
</template>
