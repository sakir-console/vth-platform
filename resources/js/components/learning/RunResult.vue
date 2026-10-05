<script setup lang="ts">
/**
 * A finished run (§10.5): its outcome in kind words, how each idea moved, and
 * what the run earned (its stars by reason and its new badges), with the
 * small star pop for a passed or read run. Never a score, a percentage or a
 * sad animation. A foundation walk changes no mastery state (D-164): after a
 * passed lesson of a walk whose next step is tomorrow's refresher, each idea
 * that has not moved says that its dots grow after that refresher, so the
 * kind headline and an unchanged "needs a little help" never disagree. A
 * practice run (Phase 5) has its own kind headline and no lesson line.
 */
import '@css/panel/learning.css';

import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

import type { RunResult, StarReason } from '@/api/learning';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { prefersReducedMotion } from '@/composables/useReducedMotion';

import BadgeName from './rewards/BadgeName.vue';
import StarIcon from './rewards/StarIcon.vue';
import ConceptStateBadge from './ConceptStateBadge.vue';

const props = withDefaults(defineProps<{ result: RunResult; walk?: boolean; practice?: boolean }>(), {
    walk: false,
    practice: false,
});

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();
const still = prefersReducedMotion();

const REASONS: StarReason[] = [
    'correct_answer',
    'lesson_finished',
    'review_passed',
    'concept_mastered',
    'foundation_fixed',
];

/** The run's stars summed by reason, in the §6.14 order. */
const byReason = computed(() =>
    REASONS.map((reason) => ({
        reason,
        amount: props.result.rewards.awards
            .filter((award) => award.reason === reason)
            .reduce((sum, award) => sum + award.amount, 0),
    })).filter((entry) => entry.amount > 0),
);

const celebrate = computed(() => props.result.outcome === 'passed' || props.result.outcome === 'read');
const lessonDone = computed(
    () => !props.practice && props.result.rewards.awards.some((award) => award.reason === 'lesson_finished'),
);
const headline = computed(() => {
    if (props.practice && props.result.outcome !== 'read') {
        return t(
            props.result.outcome === 'passed' ? 'learning.practice.resultPassed' : 'learning.practice.resultNotYet',
        );
    }

    return t(`learning.result.${props.result.outcome === 'not_yet' ? 'notYet' : props.result.outcome}`);
});
/** A passed walk lesson: its ideas are confirmed by tomorrow's refresher, not by this run (D-164). */
const afterRefresher = computed(
    () => props.walk && props.result.outcome === 'passed' && props.result.next.type === 'refresher_tomorrow',
);
const hasRewards = computed(() => props.result.rewards.stars > 0 || props.result.rewards.badges.length > 0);
</script>

<template>
    <section class="panel-card learn-card run-result" data-testid="run-result" aria-labelledby="run-result-title">
        <h2 id="run-result-title" class="panel-card__title" tabindex="-1">
            {{ headline }}
        </h2>

        <ul v-if="result.concepts.length" class="learn-concepts">
            <li v-for="entry in result.concepts" :key="entry.concept.learning_concept_id" class="learn-concept">
                <span class="learn-concept__name" :lang="entry.concept.lang">{{
                    entry.concept.name || entry.concept.key
                }}</span>
                {{ ' ' }}<ConceptStateBadge :state="entry.state_after" />
                <span
                    v-if="afterRefresher && entry.state_after !== 'mastered'"
                    class="learn-concept__meta"
                    data-testid="dots-after-refresher"
                    >{{ t('learning.result.dotsAfterRefresher') }}</span
                >
            </li>
        </ul>

        <p v-if="lessonDone" class="learn-card__lead">{{ t('learning.celebrate.lessonDone') }}</p>

        <div v-if="hasRewards" class="run-rewards" data-testid="run-rewards">
            <p v-if="result.rewards.stars > 0" class="run-rewards__total">
                <span class="celebration__star" :class="{ 'celebration--still': still || !celebrate }">
                    <StarIcon class="learn-icon learn-icon--star" />
                    <span v-if="celebrate && !still" class="celebration__pop" aria-hidden="true">
                        <StarIcon v-for="n in 3" :key="n" class="celebration__spark" />
                    </span>
                </span>
                {{ t('learning.celebrate.stars', { count: formatInteger(result.rewards.stars) }) }}
            </p>
            <ul v-if="byReason.length" class="learn-list">
                <li v-for="entry in byReason" :key="entry.reason" class="run-rewards__reason">
                    {{ t(`learning.rewards.reasons.${entry.reason}`) }}:
                    {{ t('learning.rewards.plus', { count: formatInteger(entry.amount) }) }}
                </li>
            </ul>
            <ul v-if="result.rewards.badges.length" class="learn-list">
                <li
                    v-for="badge in result.rewards.badges"
                    :key="`${badge.key}-${badge.topic?.title ?? ''}`"
                    class="run-rewards__badge"
                >
                    <i18n-t keypath="learning.celebrate.badge" tag="span" scope="global">
                        <template #badge><BadgeName :badge="badge" /></template>
                    </i18n-t>
                </li>
            </ul>
        </div>
    </section>
</template>
