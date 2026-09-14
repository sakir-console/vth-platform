<script setup lang="ts">
import { computed } from 'vue';

import { type ImageName, imageSources } from '@/content/images';

defineOptions({ inheritAttrs: false });

const props = withDefaults(
    defineProps<{
        image: ImageName;
        alt: string;
        sizes: string;
        loading?: 'lazy' | 'eager';
        priority?: boolean;
    }>(),
    { loading: 'lazy', priority: false },
);

const sources = computed(() => imageSources(props.image));
</script>

<template>
    <!-- .vth-picture is display: contents, so the design's img styles apply unchanged. -->
    <picture class="vth-picture">
        <source type="image/webp" :srcset="sources.webpSrcset" :sizes="sizes" />
        <img
            v-bind="$attrs"
            :src="sources.fallbackSrc"
            :srcset="sources.fallbackSrcset"
            :sizes="sizes"
            :width="sources.width"
            :height="sources.height"
            :alt="alt"
            :loading="priority ? 'eager' : loading"
            :fetchpriority="priority ? 'high' : undefined"
            decoding="async"
        />
    </picture>
</template>
