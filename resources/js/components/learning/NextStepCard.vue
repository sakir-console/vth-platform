<script setup lang="ts">
/**
 * What to do after a finished run (§6.10): the next lesson, an earlier step
 * first, a short practice of a mistake that keeps coming back (Phase 5), back
 * to the walk, tomorrow's refresher or back to the subject. After a practice
 * run no next lesson is offered: the child goes back to the subject instead.
 */
import '@css/panel/learning.css';

import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import type { NextStep } from '@/api/learning';
import { useDateFormat } from '@/composables/useDateFormat';
import { localDateInstant } from '@/utils/learning';

import FoundationOfferCard from './FoundationOfferCard.vue';

withDefaults(defineProps<{ next: NextStep; instituteId: string; practice?: boolean }>(), { practice: false });

const { t } = useI18n();
const { formatDate } = useDateFormat();
</script>

<template>
    <section
        class="panel-card learn-card next-step"
        data-testid="next-step"
        :data-next="next.type"
        aria-labelledby="next-step-title"
    >
        <h2 id="next-step-title" class="panel-card__title">{{ t('learning.next.heading') }}</h2>

        <template v-if="next.type === 'next_lesson' && !practice">
            <i18n-t keypath="learning.next.nextLesson" tag="p" scope="global">
                <template #title>
                    <span :lang="next.lang">{{ next.title }}</span>
                </template>
            </i18n-t>
            <div class="p-actions">
                <RouterLink
                    class="btn btn--brand learn-action"
                    :to="{
                        name: 'student-learn-lesson',
                        params: { instituteId, classSubjectId: next.class_subject_id, contentId: next.content_id },
                    }"
                    >{{ t('learning.next.startNextLesson') }}</RouterLink
                >
            </div>
        </template>

        <FoundationOfferCard
            v-else-if="next.type === 'foundation_offer'"
            plain
            :institute-id="instituteId"
            :class-subject-id="next.class_subject_id"
            :concept="next.concept"
        />

        <template v-else-if="next.type === 'practice_offer'">
            <i18n-t keypath="learning.nextSteps.practice_offer" tag="p" class="learn-offer__text" scope="global">
                <template #title>
                    <span :lang="next.misconception.lang">{{ next.misconception.learner_title }}</span>
                </template>
            </i18n-t>
            <div class="p-actions">
                <RouterLink
                    class="btn btn--brand learn-action"
                    data-testid="next-practice"
                    :to="{
                        name: 'student-learn-practice',
                        params: {
                            instituteId,
                            classSubjectId: next.class_subject_id,
                            misconceptionId: next.misconception.learning_misconception_id,
                        },
                    }"
                    >{{ t('learning.practice.start') }}</RouterLink
                >
            </div>
        </template>

        <template v-else-if="next.type === 'continue_remediation'">
            <p>{{ t('learning.next.continueRemediation') }}</p>
            <div class="p-actions">
                <RouterLink
                    class="btn btn--brand learn-action"
                    :to="{
                        name: 'student-learn-remediation',
                        params: { instituteId, remediationId: next.remediation_id },
                    }"
                    >{{ t('learning.next.toRemediation') }}</RouterLink
                >
            </div>
        </template>

        <template v-else>
            <p v-if="next.type === 'refresher_tomorrow'">
                {{ t('learning.next.refresherTomorrow', { date: formatDate(localDateInstant(next.due_on)) }) }}
            </p>
            <div class="p-actions">
                <RouterLink
                    class="btn btn--ghost learn-action"
                    :to="{
                        name: 'student-learn-subject',
                        params: { instituteId, classSubjectId: next.class_subject_id },
                    }"
                    >{{ t('learning.next.backToSubject') }}</RouterLink
                >
            </div>
        </template>
    </section>
</template>
