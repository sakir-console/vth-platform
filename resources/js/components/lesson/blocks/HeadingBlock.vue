<script setup lang="ts">
import type { DeliveredBlock } from '@/api/library';

defineProps<{ block: Extract<DeliveredBlock, { type: 'heading' }> }>();
</script>

<template>
    <h3 class="lesson-heading">{{ block.text }}</h3>
</template>
