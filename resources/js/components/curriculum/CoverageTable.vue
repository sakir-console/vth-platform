<script setup lang="ts">
/**
 * Coverage of the current curriculum version (D-140): for each topic and
 * concept, the lessons placed or being written for it and which explanation
 * variants they have. Read-only.
 */
import '@css/panel/studio.css';

import { useId } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRouter } from 'vue-router';

import type { CoverageLesson, CurriculumCoverage } from '@/api/curriculum';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { vScrollRegion } from '@/directives/scrollRegion';
import { textOf } from '@/utils/studio';

import StudioStatusBadge from '../studio/StudioStatusBadge.vue';

defineProps<{ coverage: CurriculumCoverage }>();

const { t, locale } = useI18n();
const { formatInteger } = useLocaleFormat();
const router = useRouter();
const conceptsNoteId = `coverage-concepts-note-${useId()}`;

function variants(list: string[]): string {
    return list.map((variant) => t(`lessons.variants.${variant}`)).join(', ');
}

/** Lesson pages belong to the lesson studio; link to them only when this build has them. */
function linkTo(lesson: CoverageLesson): { name: string; params: { contentVersionId: string } } | null {
    const versionId = lesson.open?.version_id ?? lesson.published?.version_id;

    return versionId !== undefined && router.hasRoute('admin-content-version')
        ? { name: 'admin-content-version', params: { contentVersionId: versionId } }
        : null;
}

function pages(start: number | null, end: number | null): string {
    return start === null || end === null
        ? ''
        : t('lessons.textbook.pages', { start: formatInteger(start), end: formatInteger(end) });
}
</script>

<template>
    <div class="studio-coverage" data-testid="coverage-table">
        <p v-if="coverage.curriculum_version === null" class="p-empty">{{ t('curriculum.coverage.noVersion') }}</p>
        <template v-else>
            <p class="p-note">
                {{
                    t('curriculum.coverage.version', {
                        number: formatInteger(coverage.curriculum_version.version_number),
                        edition: coverage.curriculum_version.textbook_edition,
                    })
                }}
            </p>
            <div v-scroll-region class="data-table-wrap">
                <table class="data-table">
                    <caption class="sr-only">
                        {{
                            t('curriculum.coverage.topicsCaption')
                        }}
                    </caption>
                    <thead>
                        <tr>
                            <th scope="col">{{ t('curriculum.coverage.topic') }}</th>
                            <th scope="col">{{ t('curriculum.coverage.lessons') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="topic in coverage.topics" :key="topic.topic_id">
                            <th scope="row">
                                {{ textOf(locale, topic.title) || t('curriculum.view.missing') }}
                                <span class="data-table__meta">
                                    {{ formatInteger(topic.chapter_number) }}. {{ textOf(locale, topic.chapter_title) }}
                                </span>
                                <span v-if="pages(topic.page_start, topic.page_end)" class="data-table__meta">{{
                                    pages(topic.page_start, topic.page_end)
                                }}</span>
                            </th>
                            <td>
                                <p v-if="topic.lessons.length === 0" class="studio-gap">
                                    {{ t('curriculum.coverage.none') }}
                                </p>
                                <ul v-else class="studio-coverage__lessons">
                                    <li v-for="lesson in topic.lessons" :key="lesson.content_id">
                                        <RouterLink v-if="linkTo(lesson)" :to="linkTo(lesson)!">{{
                                            textOf(locale, lesson.title)
                                        }}</RouterLink>
                                        <span v-else>{{ textOf(locale, lesson.title) }}</span>
                                        <span class="data-table__meta">{{ t(`lessons.kinds.${lesson.kind}`) }}</span>
                                        <span v-if="lesson.published" class="data-table__meta">
                                            {{
                                                t('curriculum.coverage.published', {
                                                    variants: variants(lesson.published.variants),
                                                })
                                            }}
                                            <strong v-if="lesson.published.outdated">
                                                · {{ t('curriculum.coverage.outdated') }}</strong
                                            >
                                        </span>
                                        <span v-if="lesson.open" class="data-table__meta">
                                            <StudioStatusBadge :status="lesson.open.status" />
                                            {{ variants(lesson.open.variants) }}
                                        </span>
                                    </li>
                                </ul>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <p v-if="coverage.concepts.length" :id="conceptsNoteId" class="p-note" data-testid="coverage-concepts-note">
                {{ t('curriculum.coverage.conceptsNote') }}
            </p>
            <div v-if="coverage.concepts.length" v-scroll-region class="data-table-wrap">
                <table class="data-table" :aria-describedby="conceptsNoteId">
                    <caption class="sr-only">
                        {{
                            t('curriculum.coverage.conceptsCaption')
                        }}
                    </caption>
                    <thead>
                        <tr>
                            <th scope="col">{{ t('curriculum.coverage.concept') }}</th>
                            <th scope="col">{{ t('curriculum.coverage.conceptLessons') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="concept in coverage.concepts" :key="concept.learning_concept_id">
                            <th scope="row">
                                {{ textOf(locale, concept.name) || concept.key }}
                                <span class="data-table__meta">{{ t(`curriculum.roles.${concept.role}`) }}</span>
                            </th>
                            <td>
                                <p v-if="concept.lessons.length === 0" class="studio-gap">
                                    {{ t('curriculum.coverage.conceptNone') }}
                                </p>
                                <ul v-else class="studio-coverage__lessons">
                                    <li v-for="lesson in concept.lessons" :key="lesson.content_id">
                                        <RouterLink v-if="linkTo(lesson)" :to="linkTo(lesson)!">{{
                                            textOf(locale, lesson.title)
                                        }}</RouterLink>
                                        <span v-else>{{ textOf(locale, lesson.title) }}</span>
                                        <span class="data-table__meta">{{ t(`lessons.kinds.${lesson.kind}`) }}</span>
                                        <span v-if="lesson.published" class="data-table__meta">
                                            {{
                                                t('curriculum.coverage.published', {
                                                    variants: variants(lesson.published.variants),
                                                })
                                            }}
                                            <strong v-if="lesson.published.outdated">
                                                · {{ t('curriculum.coverage.outdated') }}</strong
                                            >
                                        </span>
                                        <span v-if="lesson.open" class="data-table__meta">
                                            <StudioStatusBadge :status="lesson.open.status" />
                                            {{ variants(lesson.open.variants) }}
                                        </span>
                                    </li>
                                </ul>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </template>
    </div>
</template>
