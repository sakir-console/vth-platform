<script setup lang="ts">
/**
 * The converted PowerPoint deck, read-only (O-16): a thumbnail of each slide's picture with small counts of the
 * areas a child can tap and the things that move, a mark on slides PowerPoint hides, and below them the text a
 * screen reader will say for each slide, so the author and the four-eyes reviewer can read what a child who
 * cannot see the picture hears. Nothing here can be edited: a wrong slide is fixed in PowerPoint and the file is
 * chosen again.
 */
import { computed, inject, useId } from 'vue';
import { useI18n } from 'vue-i18n';

import type { Locale } from '@/api/contentTypes';
import type { ConversionNote, Scene } from '@/components/slides/scene/types';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

import { createMediaIndex, MEDIA_INDEX } from '../media';
import { summariseScene } from './sceneSummary';

const props = withDefaults(
    defineProps<{
        scene: Scene;
        /** What the converter said about the file; only the hidden-slide notes matter here. */
        notes?: readonly ConversionNote[];
        lang?: Locale;
        /** The address of a picture; the editor's media index by default. */
        urlOf?: (media: string) => string | null;
    }>(),
    { notes: () => [], lang: undefined, urlOf: undefined },
);

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();
const index = inject(MEDIA_INDEX, () => createMediaIndex(), true);
const altTitleId = useId();

const slides = computed(() => summariseScene(props.scene, props.notes));
const anyAuto = computed(() => slides.value.some((slide) => slide.altAuto));

function urlOf(media: string): string | null {
    return props.urlOf ? props.urlOf(media) : (index.get(media)?.url ?? null);
}
</script>

<template>
    <div class="authoring-scene-deck" data-testid="scene-deck">
        <ol
            class="authoring-scene-strip"
            :aria-label="t('authoring.scene.stripLabel', { count: formatInteger(slides.length) })"
            data-testid="scene-strip"
        >
            <li
                v-for="slide in slides"
                :key="slide.key"
                class="authoring-scene-strip__slide"
                data-testid="scene-strip-slide"
                :data-slide="slide.number"
                :data-hidden="slide.hidden ? 'true' : undefined"
            >
                <img
                    v-if="urlOf(slide.base)"
                    class="authoring-scene-strip__thumb"
                    :src="urlOf(slide.base)!"
                    alt=""
                    :width="scene.size.w"
                    :height="scene.size.h"
                    loading="lazy"
                />
                <span v-else class="authoring-scene-strip__thumb authoring-scene-strip__thumb--none" aria-hidden="true">
                    {{ formatInteger(slide.number) }}
                </span>
                <span class="authoring-scene-strip__title">
                    {{ t('authoring.scene.slide', { slide: formatInteger(slide.number) }) }}
                </span>
                <span v-if="slide.clickable > 0" class="authoring-scene-strip__count" data-testid="scene-clickable">
                    {{ t('authoring.scene.tapAreas', { count: formatInteger(slide.clickable) }) }}
                </span>
                <span v-if="slide.animated > 0" class="authoring-scene-strip__count" data-testid="scene-animated">
                    {{ t('authoring.scene.animated', { count: formatInteger(slide.animated) }) }}
                </span>
                <span v-if="slide.hidden" class="authoring-scene-strip__mark" data-testid="scene-hidden">
                    {{ t('authoring.scene.hiddenInFile') }}
                </span>
            </li>
        </ol>

        <section class="authoring-scene-alts" :aria-labelledby="altTitleId" data-testid="scene-alts">
            <h4 :id="altTitleId" class="authoring-scene-alts__title">{{ t('authoring.scene.altTitle') }}</h4>
            <p v-if="anyAuto" class="p-field__hint">{{ t('authoring.scene.altHint') }}</p>
            <ol class="authoring-scene-alts__list">
                <li v-for="slide in slides" :key="slide.key" data-testid="scene-alt" :data-slide="slide.number">
                    <span class="authoring-scene-alts__slide"
                        >{{ t('authoring.scene.slide', { slide: formatInteger(slide.number) }) }}: </span
                    ><span :lang="lang">{{ slide.alt }}</span>
                </li>
            </ol>
        </section>
    </div>
</template>
