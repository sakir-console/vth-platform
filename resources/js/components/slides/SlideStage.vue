<script setup lang="ts">
/**
 * One slide by its kind, with "ছবির বর্ণনা" (the alt text on request) for a
 * picture or an animation. Author text carries the lesson's language; the
 * interface labels keep the interface language. An interactive scene (O-16)
 * shows the description of the scene slide it is on, so it brings its own, and
 * its own Continue (the player is where the lesson goes on).
 */
import { useI18n } from 'vue-i18n';

import type { Locale } from '@/api/contentTypes';
import type { DeliveredBlock, DeliveredSlide } from '@/api/library';

import BlockSlide from './BlockSlide.vue';
import ImageSlide from './ImageSlide.vue';
import LottieSlide from './LottieSlide.vue';
import type { AnimationState } from './LottieView.vue';
import SceneSlide from './scene/SceneSlide.vue';

withDefaults(
    defineProps<{
        slide: DeliveredSlide;
        blocks: DeliveredBlock[];
        lang: Locale;
        animationPlay: boolean;
        scenePause?: number;
    }>(),
    { scenePause: 0 },
);
const emit = defineEmits<{
    'update:animationPlay': [play: boolean];
    animationState: [state: AnimationState];
    continue: [];
}>();

const { t, locale } = useI18n();
</script>

<template>
    <div class="slide-stage" :lang="lang">
        <BlockSlide v-if="slide.kind === 'blocks'" :slide="slide" :blocks="blocks" />
        <ImageSlide v-else-if="slide.kind === 'image'" :slide="slide" eager />
        <SceneSlide
            v-else-if="slide.kind === 'scene'"
            :slide="slide"
            :pause-signal="scenePause"
            :lang="lang"
            can-continue
            @continue="emit('continue')"
        />
        <LottieSlide
            v-else
            :slide="slide"
            :lang="lang"
            :play="animationPlay"
            @update:play="emit('update:animationPlay', $event)"
            @state="emit('animationState', $event)"
        />
        <details v-if="slide.kind === 'image' || slide.kind === 'lottie'" class="slide-description">
            <summary :lang="locale">{{ t('slides.controls.description') }}</summary>
            <p class="slide-text">{{ slide.alt }}</p>
        </details>
    </div>
</template>
