<script setup lang="ts">
/** A paragraph of plain-text spans; `strong` is the only inline style (§5.6). */
import type { DeliveredBlock } from '@/api/library';

defineProps<{ block: Extract<DeliveredBlock, { type: 'paragraph' }> }>();
</script>

<template>
    <p class="lesson-text">
        <template v-for="(span, index) in block.spans" :key="index"
            ><strong v-if="span.strong">{{ span.text }}</strong
            ><template v-else>{{ span.text }}</template></template
        >
    </p>
</template>
