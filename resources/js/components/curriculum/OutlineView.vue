<script setup lang="ts">
/**
 * A curriculum version that the viewer may not edit (in review, published,
 * or another author's draft): textbook details, outline, concepts,
 * prerequisites and the misconception catalogue, with both languages shown
 * as staff see them.
 */
import '@css/panel/studio.css';

import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

import type { LocalizedText } from '@/api/contentTypes';
import type { CurriculumVersionDetail } from '@/api/curriculum';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { vScrollRegion } from '@/directives/scrollRegion';

const props = defineProps<{ version: CurriculumVersionDetail }>();

const { t } = useI18n();
const { formatInteger, formatDigits } = useLocaleFormat();

const conceptByKey = computed(() => new Map(props.version.concepts.map((concept) => [concept.key, concept])));

function name(key: string): string {
    const concept = conceptByKey.value.get(key);

    return concept?.name.bn ?? concept?.name.en ?? key;
}

const misconceptions = computed(() =>
    [...(props.version.misconceptions ?? [])].sort((a, b) => a.position - b.position),
);
const MISCONCEPTION_TEXTS = ['title', 'learner_title', 'teacher_tip', 'guardian_tip'] as const;

const orMissing = (value: string | null): string => value ?? t('curriculum.view.missing');
const both = (value: LocalizedText) => ({ bn: orMissing(value.bn), en: value.en });

function pages(start: number | null, end: number | null): string {
    return start === null || end === null
        ? t('curriculum.view.noPages')
        : t('lessons.textbook.pages', { start: formatInteger(start), end: formatInteger(end) });
}
</script>

<template>
    <div class="studio-outline" data-testid="outline-view">
        <section class="panel-card" aria-labelledby="outline-view-textbook">
            <h2 id="outline-view-textbook" class="panel-card__title">{{ t('curriculum.editor.textbook') }}</h2>
            <dl class="p-facts">
                <div>
                    <dt>{{ t('curriculum.fields.textbookTitleBn') }}</dt>
                    <dd>{{ version.textbook_title.bn ?? t('curriculum.view.missing') }}</dd>
                </div>
                <div>
                    <dt>{{ t('curriculum.fields.textbookTitleEn') }}</dt>
                    <dd :lang="version.textbook_title.en ? 'en' : undefined">
                        {{ version.textbook_title.en ?? t('curriculum.view.missing') }}
                    </dd>
                </div>
                <div>
                    <dt>{{ t('curriculum.fields.edition') }}</dt>
                    <dd>{{ version.textbook_edition }}</dd>
                </div>
                <div>
                    <dt>{{ t('curriculum.fields.sectionTerm') }}</dt>
                    <dd>{{ t(`curriculum.sectionTermNames.${version.section_term}`) }}</dd>
                </div>
                <div>
                    <dt>{{ t('curriculum.fields.pageCount') }}</dt>
                    <dd>
                        {{
                            version.page_count === null
                                ? t('curriculum.view.missing')
                                : formatInteger(version.page_count)
                        }}
                    </dd>
                </div>
            </dl>
        </section>

        <section class="panel-card" aria-labelledby="outline-view-outline">
            <h2 id="outline-view-outline" class="panel-card__title">{{ t('curriculum.outline.title') }}</h2>
            <p v-if="version.chapters.length === 0" class="p-empty">{{ t('curriculum.outline.empty') }}</p>
            <ol class="studio-tree">
                <li v-for="chapter in version.chapters" :key="chapter.id" class="studio-tree__chapter">
                    <p class="studio-tree__title">
                        {{
                            t(`curriculum.sectionTerms.${version.section_term}`, {
                                number: formatInteger(chapter.number),
                            })
                        }}:
                        {{ chapter.title.bn ?? t('curriculum.view.missing') }}
                        <span v-if="chapter.title.en" class="studio-tree__en" lang="en">({{ chapter.title.en }})</span>
                    </p>
                    <p class="studio-meta">{{ pages(chapter.page_start, chapter.page_end) }}</p>
                    <ol class="studio-tree__topics">
                        <li v-for="topic in chapter.topics" :key="topic.id">
                            <p class="studio-tree__topic">
                                {{ topic.title.bn ?? t('curriculum.view.missing') }}
                                <span v-if="topic.title.en" class="studio-tree__en" lang="en"
                                    >({{ topic.title.en }})</span
                                >
                            </p>
                            <p class="studio-meta">{{ pages(topic.page_start, topic.page_end) }}</p>
                            <p v-if="topic.exercises.length" class="studio-meta">
                                {{ t('curriculum.outline.exercises') }}:
                                {{
                                    topic.exercises
                                        .map((exercise) =>
                                            t('lessons.textbook.exercise', {
                                                page: formatInteger(exercise.page_number),
                                                label: formatDigits(exercise.label),
                                            }),
                                        )
                                        .join(', ')
                                }}
                            </p>
                            <p v-if="topic.concepts.length" class="studio-meta">
                                {{ t('curriculum.outline.concepts') }}:
                                {{
                                    topic.concepts
                                        .map(
                                            (link) =>
                                                `${name(link.key)} (${t(`curriculum.relations.${link.relation}`)})`,
                                        )
                                        .join(', ')
                                }}
                            </p>
                        </li>
                    </ol>
                </li>
            </ol>
        </section>

        <section class="panel-card" aria-labelledby="outline-view-concepts">
            <h2 id="outline-view-concepts" class="panel-card__title">{{ t('curriculum.concepts.title') }}</h2>
            <p v-if="version.concepts.length === 0" class="p-empty">{{ t('curriculum.concepts.empty') }}</p>
            <div v-else v-scroll-region class="data-table-wrap">
                <table class="data-table">
                    <caption class="sr-only">
                        {{
                            t('curriculum.concepts.title')
                        }}
                    </caption>
                    <thead>
                        <tr>
                            <th scope="col">{{ t('curriculum.concepts.key') }}</th>
                            <th scope="col">{{ t('curriculum.concepts.nameBn') }}</th>
                            <th scope="col">{{ t('curriculum.concepts.nameEn') }}</th>
                            <th scope="col">{{ t('curriculum.concepts.role') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="concept in version.concepts" :key="concept.learning_concept_id">
                            <td dir="ltr">{{ concept.key }}</td>
                            <td>{{ concept.name.bn ?? t('curriculum.view.missing') }}</td>
                            <td :lang="concept.name.en ? 'en' : undefined">
                                {{ concept.name.en ?? t('curriculum.view.missing') }}
                            </td>
                            <td>
                                {{ t(`curriculum.roles.${concept.role}`) }}
                                <span v-if="concept.level_number" class="data-table__meta">{{
                                    t('curriculum.view.level', { level: formatInteger(concept.level_number) })
                                }}</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>
        </section>

        <section class="panel-card" aria-labelledby="outline-view-prerequisites">
            <h2 id="outline-view-prerequisites" class="panel-card__title">{{ t('curriculum.prerequisites.title') }}</h2>
            <p v-if="version.prerequisites.length === 0" class="p-empty">{{ t('curriculum.prerequisites.empty') }}</p>
            <ul v-else class="studio-edges">
                <li v-for="edge in version.prerequisites" :key="`${edge.concept}-${edge.requires}`">
                    {{
                        t('curriculum.prerequisites.edge', {
                            concept: name(edge.concept),
                            requires: name(edge.requires),
                        })
                    }}
                </li>
            </ul>
        </section>

        <section class="panel-card" aria-labelledby="outline-view-misconceptions" data-testid="misconception-view">
            <h2 id="outline-view-misconceptions" class="panel-card__title">
                {{ t('curriculum.misconceptions.title') }}
            </h2>
            <p v-if="misconceptions.length === 0" class="p-empty">{{ t('curriculum.misconceptions.empty') }}</p>
            <ol v-else class="studio-misconception-list">
                <li
                    v-for="misconception in misconceptions"
                    :key="misconception.learning_misconception_id"
                    class="studio-misconception-view"
                    data-testid="misconception-view-row"
                >
                    <p class="studio-tree__title">
                        {{ misconception.title.bn ?? misconception.title.en ?? misconception.key }}
                        <span class="studio-meta" dir="ltr">{{ misconception.key }}</span>
                    </p>
                    <p class="studio-meta">
                        {{ t('curriculum.misconceptions.concept') }}: {{ name(misconception.concept) }}
                    </p>
                    <dl class="p-facts studio-misconception-view__texts">
                        <div v-for="field in MISCONCEPTION_TEXTS" :key="field">
                            <dt>{{ t(`curriculum.misconceptions.viewFields.${field}`) }}</dt>
                            <dd>
                                <span lang="bn">{{ both(misconception[field]).bn }}</span>
                                <span v-if="misconception[field].en" class="studio-tree__en" lang="en"
                                    >({{ misconception[field].en }})</span
                                >
                            </dd>
                        </div>
                    </dl>
                </li>
            </ol>
        </section>
    </div>
</template>
