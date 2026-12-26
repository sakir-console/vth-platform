<script setup lang="ts">
/**
 * A deck as a static list (§10.5; library, Studio preview and read-only
 * views): each slide's picture, or its animation at the still frame with a
 * play/pause toggle, its caption, its alt text as a visible description, and
 * its narration (`preload="none"`) with the transcript. Nothing moves until a
 * toggle is pressed, and starting one animation stops any other (2.2.2). An
 * interactive scene (O-16) is the same component the player uses, so a
 * reviewer or the library plays exactly what a child plays; it brings its own
 * description and slide counter and has no narration. Here there is no lesson to
 * go on to: a button that ends the game starts it again, with a note.
 */
import '@css/panel/slides.css';

import { computed, ref } from 'vue';
import { useI18n } from 'vue-i18n';

import type { Locale } from '@/api/contentTypes';
import type { DeliveredBlock, DeliveredMedia, DeliveredSlide } from '@/api/library';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

import BlockSlide from './BlockSlide.vue';
import ImageSlide from './ImageSlide.vue';
import LottieSlide from './LottieSlide.vue';
import SceneSlide from './scene/SceneSlide.vue';

const props = withDefaults(
    defineProps<{
        slides: DeliveredSlide[];
        lang: Locale;
        /** The variant's blocks, for slides generated from blocks. */
        blocks?: DeliveredBlock[];
        source?: 'blocks' | 'slides';
    }>(),
    { blocks: () => [], source: 'slides' },
);

const { t, locale } = useI18n();
const { formatInteger } = useLocaleFormat();
const playing = ref<string | null>(null);

interface Narration {
    media: DeliveredMedia;
    transcript: string;
}

const rows = computed(() =>
    props.slides.map((slide) => {
        let narration: Narration | null = null;

        if (slide.kind === 'blocks') {
            const block = props.blocks.find(
                (candidate): candidate is Extract<DeliveredBlock, { type: 'audio' }> =>
                    candidate.type === 'audio' && candidate.lineage_id === slide.narration_lineage_id,
            );
            narration = block ? { media: block.media, transcript: block.transcript } : null;
        } else if (slide.kind !== 'scene' && slide.narration) {
            narration = { media: slide.narration, transcript: slide.transcript ?? '' };
        }

        return {
            slide,
            narration,
            label: t('slides.controls.slideOf', {
                current: formatInteger(slide.index),
                total: formatInteger(props.slides.length),
            }),
        };
    }),
);

function setPlaying(key: string, play: boolean): void {
    if (play) {
        playing.value = key;
    } else if (playing.value === key) {
        playing.value = null;
    }
}
</script>

<template>
    <section class="slide-deck" data-testid="slide-deck-view" :aria-label="t('slides.deck.label')">
        <p class="slide-deck__source" :lang="locale">
            {{ source === 'slides' ? t('slides.deck.premade') : t('slides.deck.generated') }}
        </p>
        <ol class="slide-deck__list" :lang="lang">
            <li v-for="row in rows" :key="row.slide.key" class="slide-deck__item">
                <p v-if="row.slide.kind !== 'scene'" class="slide-deck__number" :lang="locale">{{ row.label }}</p>
                <BlockSlide v-if="row.slide.kind === 'blocks'" :slide="row.slide" :blocks="blocks" />
                <ImageSlide v-else-if="row.slide.kind === 'image'" :slide="row.slide" />
                <SceneSlide v-else-if="row.slide.kind === 'scene'" :slide="row.slide" :lang="lang" />
                <LottieSlide
                    v-else
                    :slide="row.slide"
                    :lang="lang"
                    :play="playing === row.slide.key"
                    @update:play="setPlaying(row.slide.key, $event)"
                />
                <p
                    v-if="row.slide.kind === 'image' || row.slide.kind === 'lottie'"
                    class="slide-description slide-text"
                >
                    <span class="slide-description__label" :lang="locale">{{ t('slides.controls.description') }}:</span>
                    {{ row.slide.alt }}
                </p>
                <div v-if="row.narration" class="slide-deck__narration">
                    <audio
                        controls
                        preload="none"
                        :src="row.narration.media.url"
                        :aria-label="t('slides.controls.listen')"
                        :lang="locale"
                    ></audio>
                    <p class="slide-text">{{ row.narration.transcript }}</p>
                </div>
            </li>
        </ol>
    </section>
</template>
