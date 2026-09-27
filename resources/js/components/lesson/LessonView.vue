<script setup lang="ts">
/**
 * A delivered lesson (library and preview): where it sits in the textbook,
 * its concepts, and its explanation variants as tabs. The whole lesson
 * carries its own `lang`, and a notice explains when it is shown in another
 * language than the interface (D-137). Author text is always rendered as
 * text, never as HTML.
 */
import '@css/panel/lesson.css';

import { computed, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';

import { type Variant, VARIANTS } from '@/api/contentTypes';
import type { LessonDelivery } from '@/api/library';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

import LessonBlock from './LessonBlock.vue';
import VariantTabs from './VariantTabs.vue';

const props = defineProps<{ delivery: LessonDelivery }>();

const { t, locale } = useI18n();
const { formatInteger, formatDigits } = useLocaleFormat();
const idPrefix = useId();

/** Non-empty variants in the fixed "explain it again" order, whatever order the response used. */
const variants = computed(() =>
    [...props.delivery.variants]
        .filter((entry) => entry.blocks.length > 0)
        .sort((a, b) => VARIANTS.indexOf(a.variant) - VARIANTS.indexOf(b.variant)),
);
const selected = ref<Variant>('primary');

watch(
    () => [props.delivery.version_id, variants.value.map((entry) => entry.variant).join()],
    () => {
        const available = variants.value.map((entry) => entry.variant);

        if (!available.includes(selected.value)) {
            selected.value = available[0] ?? 'primary';
        }
    },
    { immediate: true },
);

const otherLanguage = computed(() => props.delivery.locale !== locale.value);

function pages(start: number | null, end: number | null): string {
    if (start === null || end === null) {
        return '';
    }

    return start === end
        ? t('lessons.textbook.page', { page: formatInteger(start) })
        : t('lessons.textbook.pages', { start: formatInteger(start), end: formatInteger(end) });
}

/** "Textbook · Chapter 4: title · topic · pages · Page 28 · Problem 3", from the pieces present. */
const context = computed(() => {
    const book = props.delivery.textbook;

    if (book === null) {
        return [];
    }

    return [
        book.textbook_title,
        book.chapter
            ? `${t(`curriculum.sectionTerms.${book.section_term}`, { number: formatInteger(book.chapter.number) })}: ${book.chapter.title}`
            : '',
        book.topic?.title ?? '',
        pages(book.page_start, book.page_end),
        book.exercise
            ? t('lessons.textbook.exercise', {
                  page: formatInteger(book.exercise.page_number),
                  label: formatDigits(book.exercise.label),
              })
            : '',
    ].filter((part) => part !== '');
});
</script>

<template>
    <div class="lesson">
        <p v-if="otherLanguage" class="lesson-notice" role="note">
            {{ t('lessons.view.localeNotice', { language: t(`lessons.languages.${delivery.locale}`) }) }}
        </p>

        <article class="lesson-article" :lang="delivery.locale">
            <header class="lesson-header">
                <p class="lesson-kind">{{ t(`lessons.kinds.${delivery.kind}`) }}</p>
                <h2 class="lesson-title">{{ delivery.title }}</h2>
                <p v-if="delivery.summary" class="lesson-summary lesson-text">{{ delivery.summary }}</p>
                <p v-if="context.length" class="lesson-context">
                    <span class="sr-only">{{ t('lessons.textbook.label') }}: </span>
                    <template v-for="(part, index) in context" :key="index"
                        ><span v-if="index > 0" aria-hidden="true"> · </span><span>{{ part }}</span></template
                    >
                </p>
                <p v-if="delivery.estimated_minutes" class="lesson-meta">
                    {{ t('lessons.view.minutes', { count: formatInteger(delivery.estimated_minutes) }) }}
                </p>
                <div v-if="delivery.concepts.length" class="lesson-concepts">
                    <p class="lesson-concepts__label">{{ t('lessons.view.concepts') }}</p>
                    <ul class="lesson-chips">
                        <li v-for="concept in delivery.concepts" :key="concept.learning_concept_id" class="lesson-chip">
                            {{ concept.name || concept.key }}
                        </li>
                    </ul>
                </div>
            </header>

            <p v-if="variants.length === 0" class="p-empty">{{ t('lessons.view.empty') }}</p>
            <template v-else>
                <VariantTabs
                    v-if="variants.length > 1"
                    v-model="selected"
                    :variants="variants.map((entry) => entry.variant)"
                    :id-prefix="idPrefix"
                />
                <section
                    v-for="entry in variants"
                    :id="`${idPrefix}-panel-${entry.variant}`"
                    :key="entry.variant"
                    class="lesson-panel"
                    :role="variants.length > 1 ? 'tabpanel' : undefined"
                    :aria-labelledby="variants.length > 1 ? `${idPrefix}-tab-${entry.variant}` : undefined"
                    :aria-label="variants.length > 1 ? undefined : t(`lessons.variants.${entry.variant}`)"
                    :tabindex="variants.length > 1 ? 0 : undefined"
                    :hidden="entry.variant !== selected"
                >
                    <LessonBlock v-for="block in entry.blocks" :key="block.id" :block="block" />
                </section>
            </template>
        </article>
    </div>
</template>
