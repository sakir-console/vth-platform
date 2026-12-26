<script setup lang="ts">
/**
 * A PowerPoint deck in a pre-made deck (owner decision O-16): one row that stands alone in its way of explaining
 * and holds a whole interactive scene per language. It has only what a scene needs: the chosen file's converted
 * slides (read-only), the notes, the button to replace the file, and English (all or nothing, D-187). It has no
 * description, caption, time on screen or kind of its own; the description a screen reader says for each slide
 * comes from the file and is listed under the slides for the author and the reviewer to read.
 */
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

import type { Locale, Variant } from '@/api/contentTypes';

import { emptySlideBody, type SlideDraft, setScene } from '../draft';
import SceneDeckImporter, { type ConvertedScene } from './SceneDeckImporter.vue';

const props = withDefaults(
    defineProps<{
        slide: SlideDraft;
        variant: Variant;
        index: number;
        errors?: Record<string, string>;
        /** The most slides the Bangla deck may have (12 in a refresher or a practice set), or null. */
        maxSlides?: number | null;
    }>(),
    { errors: () => ({}), maxSlides: null },
);
const emit = defineEmits<{ remove: []; english: [added: boolean]; converted: [lang: Locale, count: number] }>();

const { t } = useI18n();

const path = computed(() => `slides.${props.variant}.${props.index}`);
const languages = computed<Locale[]>(() => (props.slide.en === null ? ['bn'] : ['bn', 'en']));
/**
 * What the row itself is told: the errors of the row and of its other fields (the picture and the description are
 * made from the scene and cannot be edited here), but not those inside a scene, which its importer shows.
 */
const rowErrors = computed(() => {
    const prefix = `${path.value}.`;
    const scenePath = (lang: string) => `${path.value}.translations.${lang}.scene`;
    const messages = Object.entries(props.errors)
        .filter(
            ([key]) =>
                (key === path.value || key.startsWith(prefix)) &&
                !['bn', 'en'].some((lang) => key === scenePath(lang) || key.startsWith(`${scenePath(lang)}.`)),
        )
        .map(([, message]) => message)
        .filter((message) => message !== '');

    return [...new Set(messages)];
});

function onConverted(lang: Locale, result: ConvertedScene): void {
    const body = props.slide[lang];

    if (body === null) {
        return;
    }

    setScene(body, result.scene, result.notes);
    emit('converted', lang, result.scene.slides.length);
}

function toggleEnglish(): void {
    props.slide.en = props.slide.en === null ? emptySlideBody() : null;
    emit('english', props.slide.en !== null);
}
</script>

<template>
    <fieldset
        class="authoring-block authoring-slide authoring-scene-row"
        :class="{ 'is-invalid': rowErrors.length > 0 }"
        data-testid="slide-row"
        data-type="scene"
        :data-position="index + 1"
        :data-path="path"
    >
        <legend class="authoring-block__legend">{{ t('authoring.scene.legend') }}</legend>
        <ul v-if="rowErrors.length" class="authoring-block__errors">
            <li v-for="message in rowErrors" :key="message" class="p-field__error">{{ message }}</li>
        </ul>

        <div class="authoring-check__langs">
            <fieldset
                v-for="lang in languages"
                :key="lang"
                class="authoring-lang"
                :data-path="`${path}.translations.${lang}`"
            >
                <legend class="authoring-lang__legend">{{ t(`authoring.blocks.languages.${lang}`) }}</legend>
                <p v-if="lang === 'en'" class="p-field__hint">{{ t('authoring.scene.englishHint') }}</p>
                <SceneDeckImporter
                    :lang="lang"
                    :scene="slide[lang]!.scene"
                    :notes="slide[lang]!.sceneNotes"
                    :path="`${path}.translations.${lang}.scene`"
                    :errors="errors"
                    :max-slides="maxSlides"
                    @converted="onConverted(lang, $event)"
                />
            </fieldset>
        </div>

        <div class="p-actions authoring-block__actions">
            <button
                type="button"
                class="btn btn--ghost btn--sm authoring-scene__small"
                :aria-expanded="slide.en !== null ? 'true' : 'false'"
                data-action="toggle-english"
                @click="toggleEnglish"
            >
                {{ slide.en === null ? t('authoring.blocks.addEnglish') : t('authoring.blocks.removeEnglish') }}
            </button>
            <button
                type="button"
                class="btn btn--ghost btn--sm authoring-scene__small"
                data-action="remove-slide"
                @click="emit('remove')"
            >
                {{ t('authoring.scene.remove') }}
            </button>
        </div>
    </fieldset>
</template>
