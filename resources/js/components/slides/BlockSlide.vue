<script setup lang="ts">
/**
 * A slide generated from lesson blocks (D-186): its heading and content
 * blocks, found by lineage and rendered with the Phase 3 block components.
 * Its narration block is played by the player (or listed by the static deck),
 * never shown here as an `<audio controls>`.
 */
import '@css/panel/lesson.css';

import { computed } from 'vue';

import type { DeliveredBlock, DeliveredSlide } from '@/api/library';
import LessonBlock from '@/components/lesson/LessonBlock.vue';

const props = defineProps<{ slide: Extract<DeliveredSlide, { kind: 'blocks' }>; blocks: DeliveredBlock[] }>();

const shown = computed(() => {
    const byLineage = new Map(props.blocks.map((block) => [block.lineage_id, block]));

    return props.slide.block_lineage_ids
        .map((lineage) => byLineage.get(lineage))
        .filter((block): block is DeliveredBlock => block !== undefined && block.type !== 'audio');
});
</script>

<template>
    <div class="slide-blocks lesson-panel">
        <LessonBlock v-for="block in shown" :key="block.id" :block="block" />
    </div>
</template>
