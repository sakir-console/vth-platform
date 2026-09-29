<script setup lang="ts">
/** A pre-made picture slide: the picture with its alt text, and its caption below. */
import type { DeliveredSlide } from '@/api/library';

withDefaults(defineProps<{ slide: Extract<DeliveredSlide, { kind: 'image' }>; eager?: boolean }>(), { eager: false });
</script>

<template>
    <figure class="slide-figure">
        <img
            class="slide-figure__image"
            :src="slide.visual.url"
            :alt="slide.alt"
            :width="slide.visual.width ?? undefined"
            :height="slide.visual.height ?? undefined"
            :loading="eager ? 'eager' : 'lazy'"
            decoding="async"
        />
        <figcaption v-if="slide.caption" class="slide-figure__caption slide-text">{{ slide.caption }}</figcaption>
    </figure>
</template>
