<script setup lang="ts">
/**
 * An interactive slide (scene deck, O-16), as the player, the Studio preview and the library show it (D-198).
 * The delivered scene is read defensively first (`parseScene`): a scene that cannot be played degrades to the
 * start slide's picture and a notice instead of throwing. Otherwise `SceneBoard` plays it. `continue` reports that
 * the child leaves the scene (Continue, or a hotspot that ends it); the player turns it into "the lesson goes on".
 * Only the player sets `canContinue`: in the library and the read-only views there is no lesson to go on to, so the
 * scene starts again from its first slide instead. `pauseSignal` is bumped by the page when it needs everything to
 * stop moving (before a request). `lang` is the lesson's language.
 */
import '@css/panel/slides.css';
import './scene.css';

import { computed, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

import type { Locale } from '@/api/contentTypes';
import type { DeliveredSlide } from '@/api/library';

import SceneBoard from './SceneBoard.vue';
import { parseScene } from './sceneGuard';

const props = withDefaults(
    defineProps<{
        slide: Extract<DeliveredSlide, { kind: 'scene' }>;
        pauseSignal?: number;
        canContinue?: boolean;
        lang?: Locale;
    }>(),
    { pauseSignal: 0, canContinue: false, lang: undefined },
);
const emit = defineEmits<{ continue: [] }>();

const { t, locale } = useI18n();

const result = computed(() => parseScene(props.slide.scene));
const parsed = computed(() => (result.value.ok ? result.value.parsed : null));
const poster = computed(() => (result.value.ok ? null : result.value.poster));

/** A different scene in the same place starts afresh. */
const generation = ref(0);
watch(result, () => {
    generation.value += 1;
});
</script>

<template>
    <SceneBoard
        v-if="parsed !== null"
        :key="generation"
        :parsed="parsed"
        :pause-signal="pauseSignal"
        :can-continue="canContinue"
        :lang="lang"
        @continue="emit('continue')"
    />
    <figure v-else class="scene" data-testid="scene-slide" data-scene="malformed">
        <img
            v-if="poster !== null"
            class="slide-figure__image"
            :src="poster.url"
            :alt="slide.alt"
            decoding="async"
            data-testid="scene-poster"
        />
        <p class="scene__notice" role="status" :lang="locale" data-testid="scene-notice">
            {{ t('slides.scene.malformed') }}
        </p>
        <div v-if="canContinue" class="scene__tools" :lang="locale">
            <button
                type="button"
                class="slide-button slide-button--main"
                data-testid="slide-continue"
                @click="emit('continue')"
            >
                <span>{{ t('slides.controls.continue') }}</span>
                <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24"><path d="m9 5 7 7-7 7" /></svg>
            </button>
        </div>
    </figure>
</template>
