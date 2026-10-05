<script setup lang="ts">
/**
 * One class check of the student (Phase 5, S2–S5; D-208): an introduction with
 * its rules, "শুরু করি" (S3), then the attempt player; each confirmed answer
 * is sent once (S4) and the child hands in when they like (S5). While the check
 * is open nothing says whether an answer was right. After the end the child sees
 * "N of M right" (or only "handed in" when the server sends no result) and the
 * practice cards the view carries. A refusal that only an out-of-date screen
 * can meet reloads the check and explains gently. Nothing is kept outside this
 * page (§9.7).
 */
import '@css/panel/learning.css';

import { computed, onMounted, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';

import type { StudentAssessmentView } from '@/api/assessments';
import AttemptPlayer, { type AttemptAnswerPayload } from '@/components/learning/AttemptPlayer.vue';
import PracticeOfferCard from '@/components/learning/PracticeOfferCard.vue';
import { useLearnerWrite } from '@/components/learning/useLearnerWrite';
import LoadState from '@/components/panel/LoadState.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useAssessmentsApi } from '@/composables/useAssessmentsApi';
import { useDateFormat } from '@/composables/useDateFormat';
import { useLearnerNav } from '@/composables/useLearnerNav';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { localizedName } from '@/utils/institutes';
import { learningErrorMessage, localDateInstant } from '@/utils/learning';

const { t, locale } = useI18n();
const { formatDate } = useDateFormat();
const { formatInteger } = useLocaleFormat();
const route = useRoute();
const api = useAssessmentsApi();
const { pending, error: writeError, note, write, clearMessages } = useLearnerWrite();

const instituteId = computed(() => String(route.params.instituteId));
const assessmentId = computed(() => String(route.params.assessmentId));
const nav = useLearnerNav(instituteId);

const {
    data: loaded,
    loading,
    error,
    run,
    sameScope,
} = useLoader((signal) => api.myAssessment(instituteId.value, assessmentId.value, signal), {
    scope: useRouteScope('instituteId', 'assessmentId'),
    reset: () => {
        view.value = null;
        clearMessages();
    },
});

/** The shown check: the last read, then every write's answer merged in. */
const view = shallowRef<StudentAssessmentView | null>(null);
watch(loaded, (next) => {
    view.value = next;
});

const assessment = computed(() => view.value?.assessment ?? null);
type Stage = 'upcoming' | 'intro' | 'playing' | 'handedIn' | 'ended';

const stage = computed<Stage | null>(() => {
    const current = view.value;

    if (current === null) {
        return null;
    }

    if (current.assessment.phase === 'ended' || current.attempt?.ended === true) {
        return 'ended';
    }

    if (current.assessment.phase === 'upcoming') {
        return 'upcoming';
    }

    if (current.attempt === null) {
        return 'intro';
    }

    return current.attempt.status === 'submitted' ? 'handedIn' : 'playing';
});

/** Reloads the check after a refusal of an out-of-date screen. */
async function reload(): Promise<void> {
    const stillCurrent = sameScope();

    try {
        const fresh = await api.myAssessment(instituteId.value, assessmentId.value);

        if (stillCurrent()) {
            view.value = fresh;
        }
    } catch (failure) {
        if (stillCurrent()) {
            writeError.value = learningErrorMessage(failure, t);
        }
    }
}

async function start(): Promise<void> {
    const stillCurrent = sameScope();
    const outcome = await write('start', (request_key) =>
        api.startAttempt(instituteId.value, assessmentId.value, { request_key }),
    );

    if (outcome === null || !stillCurrent()) {
        return;
    }

    if (outcome.ok) {
        view.value = outcome.value;
    } else if (outcome.stale) {
        await reload();
    }
}

async function answer(itemId: string, payload: AttemptAnswerPayload): Promise<void> {
    const stillCurrent = sameScope();
    // A changed answer is a new action with its own key; a retry of the same answer replays under the old one.
    const outcome = await write(`answer:${itemId}:${JSON.stringify(payload)}`, (request_key) =>
        api.answer(instituteId.value, assessmentId.value, { request_key, item_id: itemId, ...payload }),
    );

    if (outcome === null || !stillCurrent()) {
        return;
    }

    if (outcome.ok && view.value !== null) {
        const { question, attempt } = outcome.value;
        view.value = {
            ...view.value,
            attempt,
            assessment: {
                ...view.value.assessment,
                attempt: { status: attempt.status, answered: attempt.answered },
            },
            questions: view.value.questions.map((shown) => (shown.item_id === question.item_id ? question : shown)),
        };
    } else if (!outcome.ok && outcome.stale) {
        await reload();
    }
}

async function handIn(): Promise<void> {
    const stillCurrent = sameScope();
    const outcome = await write('submit', (request_key) =>
        api.submit(instituteId.value, assessmentId.value, { request_key }),
    );

    if (outcome === null || !stillCurrent()) {
        return;
    }

    if (outcome.ok) {
        view.value = outcome.value;
    } else if (outcome.stale) {
        await reload();
    }
}

const subjectName = computed(() => {
    const subject = assessment.value?.subject;

    return subject ? localizedName(locale.value, subject.name, subject.name_en) : '';
});

onMounted(run);
</script>

<template>
    <PanelLayout :title="t('learning.assessments.title')" :nav="nav" :nav-label="t('learning.nav.label')">
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'student-assessments', params: { instituteId } }">{{
                t('learning.assessments.back')
            }}</RouterLink>
        </template>

        <LoadState :loading="loading && view === null" :error="error" @retry="run">
            <template v-if="view && assessment">
                <section class="panel-card learn-card" aria-labelledby="check-title" data-testid="check-intro">
                    <h2 id="check-title" class="panel-card__title">{{ assessment.title }}</h2>
                    <p class="learn-card__meta">
                        {{ subjectName }} ·
                        {{ t('learning.assessments.questionCount', { count: formatInteger(assessment.item_count) }) }}
                    </p>
                    <template v-if="stage === 'upcoming'">
                        <p data-testid="check-upcoming">
                            {{
                                t('learning.assessments.notYetOpen', {
                                    date: formatDate(localDateInstant(assessment.opens_on)),
                                })
                            }}
                        </p>
                    </template>
                    <template v-else-if="stage === 'intro'">
                        <p>{{ t('learning.assessments.intro') }}</p>
                        <PanelAlert v-if="writeError" :message="writeError" />
                        <p v-if="note" class="p-note" role="status">{{ note }}</p>
                        <div class="p-actions">
                            <button
                                type="button"
                                class="btn btn--brand learn-action"
                                data-testid="check-start"
                                :disabled="pending"
                                :aria-busy="pending ? 'true' : undefined"
                                @click="start"
                            >
                                {{ t('learning.assessments.start') }}
                            </button>
                        </div>
                    </template>
                </section>

                <AttemptPlayer
                    v-if="stage === 'playing' && view.attempt"
                    :questions="view.questions"
                    :attempt="view.attempt"
                    :pending="pending"
                    :error="writeError"
                    :note="note"
                    @answer="answer"
                    @hand-in="handIn"
                />

                <section
                    v-else-if="stage === 'handedIn'"
                    class="panel-card learn-card"
                    role="status"
                    data-testid="check-handed-in"
                >
                    <p class="learn-card__lead">{{ t('learning.assessments.handedIn') }}</p>
                </section>

                <template v-else-if="stage === 'ended'">
                    <section class="panel-card learn-card" data-testid="check-ended">
                        <p v-if="view.result" class="learn-card__lead" data-testid="check-result">
                            {{
                                t('learning.assessments.result', {
                                    total: formatInteger(view.result.total),
                                    correct: formatInteger(view.result.correct),
                                })
                            }}
                        </p>
                        <p v-else-if="view.attempt" class="learn-card__lead" data-testid="check-handed-in-short">
                            {{ t('learning.assessments.handedInShort') }}
                        </p>
                        <p v-else class="learn-card__lead">{{ t('learning.assessments.notTaken') }}</p>
                    </section>

                    <section
                        v-if="view.practice.length"
                        class="learn-practice"
                        aria-labelledby="check-practice"
                        data-testid="check-practice"
                    >
                        <h2 id="check-practice" class="learn-section-title">
                            {{ t('learning.assessments.practiceHeading') }}
                        </h2>
                        <PracticeOfferCard
                            v-for="offer in view.practice"
                            :key="offer.misconception.learning_misconception_id"
                            :offer="offer"
                            :institute-id="instituteId"
                        />
                    </section>
                </template>
            </template>
        </LoadState>
    </PanelLayout>
</template>
