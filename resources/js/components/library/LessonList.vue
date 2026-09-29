<script setup lang="ts">
/** Published lessons placed under a topic or concept, each linking to the lesson viewer. */
import '@css/panel/lesson.css';

import { useI18n } from 'vue-i18n';
import { type RouteLocationRaw, RouterLink } from 'vue-router';

import type { LibraryLessonSummary } from '@/api/library';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

const props = defineProps<{
    lessons: LibraryLessonSummary[];
    linkFor: (contentId: string) => RouteLocationRaw;
    /** The language of the lesson titles, when it differs from the interface. */
    titleLang?: string;
    /** A learner's status label for a lesson (Phase 4); the library pages never pass it. */
    statusFor?: (contentId: string) => string | null;
}>();

const { t } = useI18n();
const { formatInteger, formatDigits } = useLocaleFormat();

function pages(lesson: LibraryLessonSummary): string {
    if (lesson.page_start === null || lesson.page_end === null) {
        return '';
    }

    return lesson.page_start === lesson.page_end
        ? t('lessons.textbook.page', { page: formatInteger(lesson.page_start) })
        : t('lessons.textbook.pages', { start: formatInteger(lesson.page_start), end: formatInteger(lesson.page_end) });
}

function status(contentId: string): string | null {
    return props.statusFor?.(contentId) ?? null;
}

function details(lesson: LibraryLessonSummary): string {
    return [
        t(`lessons.kinds.${lesson.kind}`),
        lesson.exercise
            ? t('lessons.textbook.exercise', {
                  page: formatInteger(lesson.exercise.page_number),
                  label: formatDigits(lesson.exercise.label),
              })
            : '',
        pages(lesson),
        t('lessons.library.variantCount', { count: formatInteger(lesson.variants.length) }),
        lesson.estimated_minutes ? t('lessons.view.minutes', { count: formatInteger(lesson.estimated_minutes) }) : '',
    ]
        .filter((part) => part !== '')
        .join(' · ');
}
</script>

<template>
    <ul v-if="lessons.length" class="library-lessons">
        <li v-for="lesson in lessons" :key="lesson.content_id" class="library-lesson">
            <RouterLink :to="linkFor(lesson.content_id)" :lang="titleLang">{{ lesson.title }}</RouterLink>
            <span v-if="status(lesson.content_id)" class="library-status">{{ status(lesson.content_id) }}</span>
            <span class="library-meta">{{ details(lesson) }}</span>
        </li>
    </ul>
    <p v-else class="p-empty">{{ t('lessons.library.noLessons') }}</p>
</template>
