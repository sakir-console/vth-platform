<script setup lang="ts">
/**
 * What the child sees after an answer (§10.5, D-154, D-192): icon + text,
 * never colour alone, and never the right answer. A wrong answer shows the
 * chosen option's feedback or the question's hint; in a full run it offers a
 * simpler explanation (L7), in a check-only review the lesson again, and in a
 * probe neither, because the walk teaches. A right answer's own feedback,
 * when it has one, sits beside the celebration.
 */
import '@css/panel/learning.css';

import { useI18n } from 'vue-i18n';
import { type RouteLocationRaw, RouterLink } from 'vue-router';

import type { Locale } from '@/api/contentTypes';
import type { GivenAnswer } from '@/api/learning';

withDefaults(
    defineProps<{
        answer: GivenAnswer;
        lang: Locale;
        showSimpler?: boolean;
        lessonAgain?: RouteLocationRaw | null;
        pending?: boolean;
    }>(),
    { showSimpler: false, lessonAgain: null, pending: false },
);
const emit = defineEmits<{ simpler: [] }>();

const { t } = useI18n();
</script>

<template>
    <div
        v-if="!answer.correct || answer.feedback"
        class="answer-feedback"
        :class="answer.correct ? 'answer-feedback--right' : 'answer-feedback--not-yet'"
        role="status"
        tabindex="-1"
        data-testid="answer-feedback"
    >
        <p v-if="!answer.correct" class="answer-feedback__title">
            <svg class="learn-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                <circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="2" />
                <path
                    d="M9 10h.01M15 10h.01M8.5 15c1.8-1.3 5.2-1.3 7 0"
                    stroke="currentColor"
                    stroke-width="2"
                    fill="none"
                />
            </svg>
            {{ t('learning.feedback.notYet') }}
        </p>
        <p v-if="answer.feedback" class="answer-feedback__text" :lang="lang">{{ answer.feedback }}</p>
        <div v-if="!answer.correct && (showSimpler || lessonAgain)" class="p-actions">
            <button
                v-if="showSimpler"
                type="button"
                class="btn btn--brand learn-action"
                data-testid="simpler-after-mistake"
                :disabled="pending"
                :aria-disabled="pending ? 'true' : undefined"
                @click="emit('simpler')"
            >
                {{ t('learning.player.simplerAfterMistake') }}
            </button>
            <RouterLink
                v-else-if="lessonAgain"
                class="btn btn--brand learn-action"
                data-testid="lesson-again"
                :to="lessonAgain"
                >{{ t('learning.player.lessonAgain') }}</RouterLink
            >
        </div>
    </div>
</template>
