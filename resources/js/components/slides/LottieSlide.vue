<script setup lang="ts">
/**
 * A pre-made animation slide: `LottieView` with its play/pause toggle
 * ("ছবি চালু"), and its caption below. Whether it plays is decided by the
 * player (or, in the static deck, by the toggle alone).
 */
import type { Locale } from '@/api/contentTypes';
import type { DeliveredSlide } from '@/api/library';

import LottieView, { type AnimationState } from './LottieView.vue';

defineProps<{ slide: Extract<DeliveredSlide, { kind: 'lottie' }>; lang: Locale; play: boolean }>();
const emit = defineEmits<{ 'update:play': [play: boolean]; state: [state: AnimationState] }>();
</script>

<template>
    <figure class="slide-figure">
        <LottieView
            :url="slide.visual.url"
            :alt="slide.alt"
            :lang="lang"
            :loop="slide.loop"
            :still-frame="slide.still_frame"
            :play="play"
            controls
            @update:play="emit('update:play', $event)"
            @state="emit('state', $event)"
        />
        <figcaption v-if="slide.caption" class="slide-figure__caption slide-text">{{ slide.caption }}</figcaption>
    </figure>
</template>
