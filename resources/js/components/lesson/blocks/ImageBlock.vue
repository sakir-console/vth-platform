<script setup lang="ts">
/**
 * An image from the private media library. A decorative image has empty alt
 * text, so screen readers skip it; its size is set so the page does not shift.
 */
import type { DeliveredBlock } from '@/api/library';

defineProps<{ block: Extract<DeliveredBlock, { type: 'image' }> }>();
</script>

<template>
    <figure class="lesson-figure">
        <img
            class="lesson-figure__image"
            :src="block.media.url"
            :alt="block.decorative ? '' : block.alt"
            :width="block.media.width ?? undefined"
            :height="block.media.height ?? undefined"
            loading="lazy"
            decoding="async"
        />
        <figcaption v-if="block.caption" class="lesson-figure__caption lesson-text">{{ block.caption }}</figcaption>
    </figure>
</template>
