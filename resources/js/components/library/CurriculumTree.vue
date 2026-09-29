<script setup lang="ts">
/**
 * The published curriculum of a class subject: chapters, topics with their
 * textbook problems, concepts and lessons, then the lessons anchored to
 * concepts. Read-only. Curriculum text carries the language it was delivered
 * in; interface labels stay in the interface language.
 */
import '@css/panel/lesson.css';

import { useI18n } from 'vue-i18n';
import type { RouteLocationRaw } from 'vue-router';

import type { LibrarySubject, LibraryTopic } from '@/api/library';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

import LessonList from './LessonList.vue';

defineProps<{
    curriculum: NonNullable<LibrarySubject['curriculum']>;
    linkFor: (contentId: string) => RouteLocationRaw;
    /** A learner's status label for a lesson (Phase 4); the library pages never pass it. */
    statusFor?: (contentId: string) => string | null;
}>();

const { t } = useI18n();
const { formatInteger, formatDigits } = useLocaleFormat();

function pages(start: number | null, end: number | null): string {
    if (start === null || end === null) {
        return '';
    }

    return start === end
        ? t('lessons.textbook.page', { page: formatInteger(start) })
        : t('lessons.textbook.pages', { start: formatInteger(start), end: formatInteger(end) });
}

function exercises(topic: LibraryTopic): string {
    return topic.exercises
        .map((exercise) =>
            t('lessons.textbook.exercise', {
                page: formatInteger(exercise.page_number),
                label: formatDigits(exercise.label),
            }),
        )
        .join(', ');
}
</script>

<template>
    <div class="library-tree">
        <section
            v-for="chapter in curriculum.chapters"
            :key="chapter.id"
            class="panel-card library-chapter"
            :aria-labelledby="`chapter-${chapter.id}`"
        >
            <h2 :id="`chapter-${chapter.id}`" class="library-chapter__title">
                {{
                    t(`curriculum.sectionTerms.${curriculum.section_term}`, { number: formatInteger(chapter.number) })
                }}:
                <span :lang="curriculum.locale">{{ chapter.title }}</span>
            </h2>
            <p v-if="pages(chapter.page_start, chapter.page_end)" class="library-meta">
                {{ pages(chapter.page_start, chapter.page_end) }}
            </p>
            <div class="library-topics">
                <section
                    v-for="topic in chapter.topics"
                    :key="topic.id"
                    class="library-topic"
                    :aria-labelledby="`topic-${topic.id}`"
                >
                    <h3 :id="`topic-${topic.id}`" class="library-topic__title" :lang="curriculum.locale">
                        {{ topic.title }}
                    </h3>
                    <p v-if="pages(topic.page_start, topic.page_end)" class="library-meta">
                        {{ pages(topic.page_start, topic.page_end) }}
                    </p>
                    <p v-if="topic.exercises.length" class="library-meta">
                        {{ t('lessons.library.exercises') }}: {{ exercises(topic) }}
                    </p>
                    <ul v-if="topic.concepts.length" class="lesson-chips" :aria-label="t('lessons.view.concepts')">
                        <li v-for="concept in topic.concepts" :key="concept.learning_concept_id" class="lesson-chip">
                            <span :lang="curriculum.locale">{{ concept.name || concept.key }}</span> ({{
                                t(`lessons.library.relations.${concept.relation}`)
                            }})
                        </li>
                    </ul>
                    <LessonList
                        :lessons="topic.lessons"
                        :link-for="linkFor"
                        :title-lang="curriculum.locale"
                        :status-for="statusFor"
                    />
                </section>
            </div>
        </section>

        <section
            v-if="curriculum.concept_lessons.length"
            class="panel-card library-chapter"
            aria-labelledby="library-concept-lessons"
        >
            <h2 id="library-concept-lessons" class="library-chapter__title">
                {{ t('lessons.library.conceptLessons') }}
            </h2>
            <div class="library-topics">
                <section
                    v-for="group in curriculum.concept_lessons"
                    :key="group.learning_concept_id"
                    class="library-topic"
                    :aria-labelledby="`concept-${group.learning_concept_id}`"
                >
                    <h3
                        :id="`concept-${group.learning_concept_id}`"
                        class="library-topic__title"
                        :lang="curriculum.locale"
                    >
                        {{ group.name || group.key }}
                    </h3>
                    <p v-if="group.role === 'foundation'" class="library-meta">
                        {{
                            group.level_number
                                ? t('lessons.library.foundationLevel', { level: formatInteger(group.level_number) })
                                : t('lessons.library.foundation')
                        }}
                    </p>
                    <LessonList
                        :lessons="group.lessons"
                        :link-for="linkFor"
                        :title-lang="curriculum.locale"
                        :status-for="statusFor"
                    />
                </section>
            </div>
        </section>
    </div>
</template>
