<script setup lang="ts">
/**
 * Chapters, their topics, each topic's textbook problems and concept links.
 * Rows move with Move up / Move down buttons (never drag and drop) and every
 * move is announced. Page numbers accept Bengali digits.
 */
import '@css/panel/studio.css';

import { nextTick, ref } from 'vue';
import { useI18n } from 'vue-i18n';

import type { TopicConceptRelation } from '@/api/contentTypes';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

import {
    conceptName,
    type CurriculumDraft,
    type DraftChapter,
    type DraftTopic,
    emptyChapter,
    emptyExercise,
    emptyTopic,
    move,
    parseNumber,
    uid,
} from './draft';
import DraftInput from './DraftInput.vue';

const props = withDefaults(defineProps<{ draft: CurriculumDraft; errors?: Record<string, string> }>(), {
    errors: () => ({}),
});

const RELATIONS: readonly TopicConceptRelation[] = ['introduces', 'practises'];

const { t, locale } = useI18n();
const { formatInteger } = useLocaleFormat();
const announcement = ref('');
const root = ref<HTMLElement | null>(null);

function chapterLabel(chapter: DraftChapter, index: number): string {
    const number = parseNumber(chapter.number) ?? index + 1;

    return t(`curriculum.sectionTerms.${props.draft.section_term}`, { number: formatInteger(number) });
}

function topicLabel(topic: DraftTopic, index: number): string {
    const title = topic.title.bn.trim() || topic.title.en.trim();

    return title || t('curriculum.outline.topicNumber', { number: formatInteger(index + 1) });
}

function announce(message: string): void {
    announcement.value = '';
    void nextTick(() => {
        announcement.value = message;
    });
}

function focusField(name: string): void {
    void nextTick(() => document.querySelector<HTMLElement>(`[data-row="${name}"] input`)?.focus());
}

/**
 * After a move, focus stays on the same button of the moved row (Vue re-inserts
 * the row, which drops focus), or on its other move button at an end.
 */
function focusMove(row: string, delta: -1 | 1): void {
    void nextTick(() => {
        const actions = root.value?.querySelector<HTMLElement>(`[data-row="${row}"] > [data-actions]`);
        const own = actions?.querySelector<HTMLButtonElement>(`[data-move="${delta}"]`);
        const other = actions?.querySelector<HTMLButtonElement>(`[data-move="${-delta}"]`);
        (own && !own.disabled ? own : other)?.focus();
    });
}

/** After a removal, focus moves to the button that adds a row of the same kind. */
function focusButton(selector: string): void {
    void nextTick(() => root.value?.querySelector<HTMLElement>(selector)?.focus());
}

function addChapter(): void {
    const numbers = props.draft.chapters.map((chapter) => parseNumber(chapter.number) ?? 0);
    const chapter = emptyChapter(Math.max(0, ...numbers) + 1);
    props.draft.chapters.push(chapter);
    announce(t('curriculum.outline.chapterAdded', { name: chapterLabel(chapter, props.draft.chapters.length - 1) }));
    focusField(chapter.uid);
}

function moveChapter(index: number, delta: -1 | 1): void {
    const chapter = props.draft.chapters[index];
    const target = move(props.draft.chapters, index, delta);

    if (chapter !== undefined && target !== null) {
        announce(
            t('curriculum.outline.moved', {
                name: chapterLabel(chapter, target),
                position: formatInteger(target + 1),
                total: formatInteger(props.draft.chapters.length),
            }),
        );
        focusMove(chapter.uid, delta);
    }
}

function removeChapter(index: number): void {
    const [chapter] = props.draft.chapters.splice(index, 1);

    if (chapter !== undefined) {
        announce(t('curriculum.outline.removed', { name: chapterLabel(chapter, index) }));
        focusButton('[data-action="add-chapter"]');
    }
}

function addTopic(chapter: DraftChapter): void {
    const topic = emptyTopic();
    chapter.topics.push(topic);
    announce(t('curriculum.outline.topicAdded', { position: formatInteger(chapter.topics.length) }));
    focusField(topic.uid);
}

function moveTopic(chapter: DraftChapter, index: number, delta: -1 | 1): void {
    const topic = chapter.topics[index];
    const target = move(chapter.topics, index, delta);

    if (topic !== undefined && target !== null) {
        announce(
            t('curriculum.outline.moved', {
                name: topicLabel(topic, target),
                position: formatInteger(target + 1),
                total: formatInteger(chapter.topics.length),
            }),
        );
        focusMove(topic.uid, delta);
    }
}

function removeTopic(chapter: DraftChapter, index: number): void {
    const [topic] = chapter.topics.splice(index, 1);

    if (topic !== undefined) {
        announce(t('curriculum.outline.removed', { name: topicLabel(topic, index) }));
        focusButton(`[data-row="${chapter.uid}"] [data-action="add-topic"]`);
    }
}

function removeExercise(topic: DraftTopic, index: number): void {
    topic.exercises.splice(index, 1);
    focusButton(`[data-row="${topic.uid}"] [data-action="add-exercise"]`);
}

function removeLink(topic: DraftTopic, index: number): void {
    topic.concepts.splice(index, 1);
    focusButton(`[data-row="${topic.uid}"] [data-action="add-link"]`);
}

function addLink(topic: DraftTopic): void {
    topic.concepts.push({ uid: uid(), concept: props.draft.concepts[0]?.uid ?? '', relation: 'practises' });
}

const path = (c: number, rest = '') => `chapters.${c}${rest}`;
const topicPath = (c: number, m: number, rest = '') => `chapters.${c}.topics.${m}${rest}`;
</script>

<template>
    <section
        ref="root"
        class="panel-card studio-editor-section"
        aria-labelledby="outline-title"
        data-testid="outline-editor"
    >
        <h2 id="outline-title" class="panel-card__title">{{ t('curriculum.outline.title') }}</h2>
        <p class="panel-card__lede">{{ t('curriculum.outline.lede') }}</p>
        <p class="sr-only" aria-live="polite" data-testid="outline-announcement">{{ announcement }}</p>

        <p v-if="draft.chapters.length === 0" class="p-empty">{{ t('curriculum.outline.empty') }}</p>

        <fieldset
            v-for="(chapter, c) in draft.chapters"
            :key="chapter.uid"
            class="studio-row studio-row--chapter"
            :data-row="chapter.uid"
        >
            <legend class="studio-row__legend">
                {{
                    t('curriculum.outline.chapterLegend', {
                        name: chapterLabel(chapter, c),
                        position: formatInteger(c + 1),
                        total: formatInteger(draft.chapters.length),
                    })
                }}
            </legend>
            <div class="studio-grid">
                <DraftInput
                    v-model="chapter.number"
                    :label="t('curriculum.outline.number')"
                    name="chapter_number"
                    numeric
                    :error="errors[path(c, '.number')]"
                />
                <DraftInput
                    v-model="chapter.page_start"
                    :label="t('curriculum.outline.pageStart')"
                    name="page_start"
                    numeric
                    optional
                    :error="errors[path(c, '.page_start')]"
                />
                <DraftInput
                    v-model="chapter.page_end"
                    :label="t('curriculum.outline.pageEnd')"
                    name="page_end"
                    numeric
                    optional
                    :error="errors[path(c, '.page_end')]"
                />
                <DraftInput
                    v-model="chapter.title.bn"
                    :label="t('curriculum.fields.titleBn')"
                    name="title_bn"
                    :maxlength="150"
                    :error="errors[path(c, '.title.bn')]"
                />
                <DraftInput
                    v-model="chapter.title.en"
                    :label="t('curriculum.fields.titleEn')"
                    name="title_en"
                    lang="en"
                    optional
                    :maxlength="150"
                    :error="errors[path(c, '.title.en')]"
                />
            </div>
            <div class="p-actions" data-actions>
                <button
                    type="button"
                    class="btn btn--ghost btn--sm"
                    :disabled="c === 0"
                    data-move="-1"
                    :aria-label="t('curriculum.outline.moveUpNamed', { name: chapterLabel(chapter, c) })"
                    @click="moveChapter(c, -1)"
                >
                    {{ t('curriculum.outline.moveUp') }}
                </button>
                <button
                    type="button"
                    class="btn btn--ghost btn--sm"
                    :disabled="c === draft.chapters.length - 1"
                    data-move="1"
                    :aria-label="t('curriculum.outline.moveDownNamed', { name: chapterLabel(chapter, c) })"
                    @click="moveChapter(c, 1)"
                >
                    {{ t('curriculum.outline.moveDown') }}
                </button>
                <button
                    type="button"
                    class="btn btn--ghost btn--sm"
                    data-action="remove-row"
                    :aria-label="t('curriculum.outline.removeNamed', { name: chapterLabel(chapter, c) })"
                    @click="removeChapter(c)"
                >
                    {{ t('curriculum.outline.remove') }}
                </button>
            </div>

            <fieldset
                v-for="(topic, m) in chapter.topics"
                :key="topic.uid"
                class="studio-row studio-row--topic"
                :data-row="topic.uid"
            >
                <legend class="studio-row__legend">
                    {{
                        t('curriculum.outline.topicLegend', {
                            position: formatInteger(m + 1),
                            total: formatInteger(chapter.topics.length),
                        })
                    }}
                </legend>
                <div class="studio-grid">
                    <DraftInput
                        v-model="topic.title.bn"
                        :label="t('curriculum.fields.titleBn')"
                        name="topic_title_bn"
                        :maxlength="150"
                        :error="errors[topicPath(c, m, '.title.bn')]"
                    />
                    <DraftInput
                        v-model="topic.title.en"
                        :label="t('curriculum.fields.titleEn')"
                        name="topic_title_en"
                        lang="en"
                        optional
                        :maxlength="150"
                        :error="errors[topicPath(c, m, '.title.en')]"
                    />
                    <DraftInput
                        v-model="topic.page_start"
                        :label="t('curriculum.outline.pageStart')"
                        name="topic_page_start"
                        numeric
                        optional
                        :error="errors[topicPath(c, m, '.page_start')]"
                    />
                    <DraftInput
                        v-model="topic.page_end"
                        :label="t('curriculum.outline.pageEnd')"
                        name="topic_page_end"
                        numeric
                        optional
                        :error="errors[topicPath(c, m, '.page_end')]"
                    />
                </div>

                <div class="studio-subsection">
                    <p class="studio-subsection__title">{{ t('curriculum.outline.exercises') }}</p>
                    <p v-if="topic.exercises.length === 0" class="p-note">{{ t('curriculum.outline.noExercises') }}</p>
                    <div v-for="(exercise, k) in topic.exercises" :key="exercise.uid" class="studio-inline">
                        <DraftInput
                            v-model="exercise.page_number"
                            :label="t('curriculum.outline.exercisePage')"
                            name="exercise_page"
                            numeric
                            :error="errors[topicPath(c, m, `.exercises.${k}.page_number`)]"
                        />
                        <DraftInput
                            v-model="exercise.label"
                            :label="t('curriculum.outline.exerciseLabel')"
                            name="exercise_label"
                            :maxlength="24"
                            :error="errors[topicPath(c, m, `.exercises.${k}.label`)]"
                        />
                        <button
                            type="button"
                            class="btn btn--ghost btn--sm"
                            :aria-label="t('curriculum.outline.removeExercise', { position: formatInteger(k + 1) })"
                            @click="removeExercise(topic, k)"
                        >
                            {{ t('curriculum.outline.remove') }}
                        </button>
                    </div>
                    <div class="p-actions">
                        <button
                            type="button"
                            class="btn btn--ghost btn--sm"
                            data-action="add-exercise"
                            @click="topic.exercises.push(emptyExercise())"
                        >
                            {{ t('curriculum.outline.addExercise') }}
                        </button>
                    </div>
                </div>

                <div class="studio-subsection">
                    <p class="studio-subsection__title">{{ t('curriculum.outline.concepts') }}</p>
                    <p v-if="errors[topicPath(c, m, '.concepts')]" class="p-field__error">
                        {{ errors[topicPath(c, m, '.concepts')] }}
                    </p>
                    <p v-if="draft.concepts.length === 0" class="p-note">
                        {{ t('curriculum.outline.addConceptsFirst') }}
                    </p>
                    <div v-for="(link, j) in topic.concepts" :key="link.uid" class="studio-inline">
                        <div class="p-field">
                            <label class="p-field__label" :for="`${link.uid}-concept`">{{
                                t('curriculum.outline.concept')
                            }}</label>
                            <select
                                :id="`${link.uid}-concept`"
                                v-model="link.concept"
                                class="p-field__control"
                                name="topic_concept"
                                :aria-describedby="`${link.uid}-concept-error`"
                                :aria-invalid="errors[topicPath(c, m, `.concepts.${j}.key`)] ? 'true' : undefined"
                            >
                                <option v-for="concept in draft.concepts" :key="concept.uid" :value="concept.uid">
                                    {{ conceptName(concept, locale) }}
                                </option>
                            </select>
                            <span :id="`${link.uid}-concept-error`" class="p-field__error">{{
                                errors[topicPath(c, m, `.concepts.${j}.key`)]
                            }}</span>
                        </div>
                        <div class="p-field">
                            <label class="p-field__label" :for="`${link.uid}-relation`">{{
                                t('curriculum.outline.relation')
                            }}</label>
                            <select
                                :id="`${link.uid}-relation`"
                                v-model="link.relation"
                                class="p-field__control"
                                name="topic_relation"
                                :aria-describedby="`${link.uid}-relation-error`"
                            >
                                <option v-for="relation in RELATIONS" :key="relation" :value="relation">
                                    {{ t(`curriculum.relations.${relation}`) }}
                                </option>
                            </select>
                            <span :id="`${link.uid}-relation-error`" class="p-field__error">{{
                                errors[topicPath(c, m, `.concepts.${j}.relation`)]
                            }}</span>
                        </div>
                        <button
                            type="button"
                            class="btn btn--ghost btn--sm"
                            :aria-label="t('curriculum.outline.removeLink', { position: formatInteger(j + 1) })"
                            @click="removeLink(topic, j)"
                        >
                            {{ t('curriculum.outline.remove') }}
                        </button>
                    </div>
                    <div class="p-actions">
                        <button
                            type="button"
                            class="btn btn--ghost btn--sm"
                            :disabled="draft.concepts.length === 0"
                            data-action="add-link"
                            @click="addLink(topic)"
                        >
                            {{ t('curriculum.outline.addLink') }}
                        </button>
                    </div>
                </div>

                <div class="p-actions" data-actions>
                    <button
                        type="button"
                        class="btn btn--ghost btn--sm"
                        :disabled="m === 0"
                        data-move="-1"
                        :aria-label="t('curriculum.outline.moveUpNamed', { name: topicLabel(topic, m) })"
                        @click="moveTopic(chapter, m, -1)"
                    >
                        {{ t('curriculum.outline.moveUp') }}
                    </button>
                    <button
                        type="button"
                        class="btn btn--ghost btn--sm"
                        :disabled="m === chapter.topics.length - 1"
                        data-move="1"
                        :aria-label="t('curriculum.outline.moveDownNamed', { name: topicLabel(topic, m) })"
                        @click="moveTopic(chapter, m, 1)"
                    >
                        {{ t('curriculum.outline.moveDown') }}
                    </button>
                    <button
                        type="button"
                        class="btn btn--ghost btn--sm"
                        data-action="remove-row"
                        :aria-label="t('curriculum.outline.removeNamed', { name: topicLabel(topic, m) })"
                        @click="removeTopic(chapter, m)"
                    >
                        {{ t('curriculum.outline.removeTopic') }}
                    </button>
                </div>
            </fieldset>

            <div class="p-actions">
                <button type="button" class="btn btn--ghost btn--sm" data-action="add-topic" @click="addTopic(chapter)">
                    {{ t('curriculum.outline.addTopic') }}
                </button>
            </div>
        </fieldset>

        <div class="p-actions">
            <button type="button" class="btn btn--ghost btn--sm" data-action="add-chapter" @click="addChapter">
                {{
                    t('curriculum.outline.addChapter', { term: t(`curriculum.sectionTermNames.${draft.section_term}`) })
                }}
            </button>
        </div>
    </section>
</template>
