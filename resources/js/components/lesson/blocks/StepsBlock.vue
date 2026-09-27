<script setup lang="ts">
import type { DeliveredBlock } from '@/api/library';

defineProps<{ block: Extract<DeliveredBlock, { type: 'steps' }> }>();
</script>

<template>
    <ol class="lesson-steps">
        <li v-for="(item, index) in block.items" :key="index" class="lesson-text">{{ item }}</li>
    </ol>
</template>
