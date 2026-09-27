<script setup lang="ts">
/**
 * Where a lesson belongs in the current published curriculum version: a
 * topic (and optionally one textbook problem of it) for a topic lesson, and
 * the concepts it teaches (at least one, at most ten). Only the current
 * version's topics, problems and concepts are offered; the API checks them
 * again (§5.5, §5.9).
 */
import { computed, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';

import type { ContentAnchor } from '@/api/contentTypes';
import type { CurriculumVersionDetail, TopicNode } from '@/api/curriculum';
import FormField from '@/components/panel/FormField.vue';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { textOf } from '@/utils/studio';

import { MAX_CONCEPTS } from './draft';

const props = withDefaults(
    defineProps<{ outline: CurriculumVersionDetail | null; anchor: ContentAnchor; errors?: Record<string, string> }>(),
    { errors: () => ({}) },
);

const topic = defineModel<string>('topic', { required: true });
const exercise = defineModel<string>('exercise', { required: true });
const concepts = defineModel<string[]>('concepts', { required: true });

const { t, locale } = useI18n();
const { formatInteger, formatDigits } = useLocaleFormat();
const conceptsLegendId = useId();
const conceptsHintId = useId();
const conceptsErrorId = useId();

const chapters = computed(() => [...(props.outline?.chapters ?? [])].sort((a, b) => a.number - b.number));
const topics = computed(() => chapters.value.flatMap((chapter) => chapter.topics));
const chosenTopic = computed<TopicNode | null>(
    () => topics.value.find((candidate) => candidate.id === topic.value) ?? null,
);
const exercises = computed(() => [...(chosenTopic.value?.exercises ?? [])].sort((a, b) => a.position - b.position));
const linked = computed(() => new Set(chosenTopic.value?.concepts.map((link) => link.key) ?? []));
const available = computed(() => [...(props.outline?.concepts ?? [])].sort((a, b) => a.position - b.position));
const full = computed(() => concepts.value.length >= MAX_CONCEPTS);

/** A problem of another topic is never kept. */
watch(topic, () => {
    if (exercise.value !== '' && !exercises.value.some((candidate) => candidate.id === exercise.value)) {
        exercise.value = '';
    }
});

function chapterLabel(number: number, title: string): string {
    const term = t(`curriculum.sectionTerms.${props.outline?.section_term ?? 'chapter'}`, {
        number: formatInteger(number),
    });

    return title ? `${term}: ${title}` : term;
}

function topicLabel(node: TopicNode, index: number): string {
    const title =
        textOf(locale.value, node.title) || t('curriculum.outline.topicNumber', { number: formatInteger(index + 1) });

    if (node.page_start === null || node.page_end === null) {
        return title;
    }

    return `${title} (${t('lessons.textbook.pages', { start: formatInteger(node.page_start), end: formatInteger(node.page_end) })})`;
}

function toggle(id: string, checked: boolean): void {
    concepts.value = checked
        ? [...concepts.value.filter((candidate) => candidate !== id), id]
        : concepts.value.filter((candidate) => candidate !== id);
}

const conceptsError = computed(
    () =>
        props.errors.learning_concept_ids ??
        Object.entries(props.errors).find(([path]) => path.startsWith('learning_concept_ids.'))?.[1] ??
        '',
);
</script>

<template>
    <div class="authoring-anchor" data-testid="anchor-picker">
        <p v-if="outline === null" class="p-note">{{ t('authoring.anchor.noOutline') }}</p>
        <template v-else>
            <div v-if="anchor === 'topic'" class="authoring-grid">
                <FormField
                    v-slot="{ id, describedBy, invalid }"
                    :label="t('authoring.anchor.topic')"
                    :error="errors.curriculum_topic_id ?? ''"
                >
                    <select
                        :id="id"
                        v-model="topic"
                        class="p-field__control"
                        name="curriculum_topic_id"
                        data-path="curriculum_topic_id"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid ? 'true' : undefined"
                    >
                        <option value="">{{ t('authoring.anchor.chooseTopic') }}</option>
                        <optgroup
                            v-for="chapter in chapters"
                            :key="chapter.id"
                            :label="chapterLabel(chapter.number, textOf(locale, chapter.title))"
                        >
                            <option v-for="(node, index) in chapter.topics" :key="node.id" :value="node.id">
                                {{ topicLabel(node, index) }}
                            </option>
                        </optgroup>
                    </select>
                </FormField>
                <FormField
                    v-slot="{ id, describedBy, invalid }"
                    :label="t('authoring.anchor.exercise')"
                    :error="errors.curriculum_exercise_id ?? ''"
                    optional
                >
                    <select
                        :id="id"
                        v-model="exercise"
                        class="p-field__control"
                        name="curriculum_exercise_id"
                        data-path="curriculum_exercise_id"
                        :disabled="chosenTopic === null"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid ? 'true' : undefined"
                    >
                        <option value="">{{ t('authoring.anchor.noExercise') }}</option>
                        <option v-for="entry in exercises" :key="entry.id" :value="entry.id">
                            {{
                                t('lessons.textbook.exercise', {
                                    page: formatInteger(entry.page_number),
                                    label: formatDigits(entry.label),
                                })
                            }}
                        </option>
                    </select>
                </FormField>
            </div>

            <fieldset
                class="p-choice p-choice--stacked authoring-concepts"
                :class="{ 'is-invalid': conceptsError }"
                data-path="learning_concept_ids"
                :aria-labelledby="conceptsLegendId"
                :aria-describedby="`${conceptsHintId} ${conceptsErrorId}`"
            >
                <legend :id="conceptsLegendId">{{ t('authoring.anchor.concepts') }}</legend>
                <p :id="conceptsHintId" class="p-field__hint">
                    {{
                        anchor === 'concept'
                            ? t('authoring.anchor.conceptsHintConcept', { count: formatInteger(MAX_CONCEPTS) })
                            : t('authoring.anchor.conceptsHint', { count: formatInteger(MAX_CONCEPTS) })
                    }}
                </p>
                <p v-if="available.length === 0" class="p-note">{{ t('authoring.anchor.noConcepts') }}</p>
                <label v-for="concept in available" :key="concept.learning_concept_id">
                    <input
                        type="checkbox"
                        name="learning_concept_ids"
                        :value="concept.learning_concept_id"
                        :checked="concepts.includes(concept.learning_concept_id)"
                        :disabled="full && !concepts.includes(concept.learning_concept_id)"
                        @change="toggle(concept.learning_concept_id, ($event.target as HTMLInputElement).checked)"
                    />
                    <span>
                        {{ textOf(locale, concept.name) || concept.key }}
                        <span class="authoring-concepts__key" dir="ltr">{{ concept.key }}</span>
                        <span v-if="anchor === 'topic' && linked.has(concept.key)" class="authoring-concepts__linked">{{
                            t('authoring.anchor.inTopic')
                        }}</span>
                    </span>
                </label>
                <span :id="conceptsErrorId" class="p-field__error">{{ conceptsError }}</span>
            </fieldset>
        </template>
    </div>
</template>
