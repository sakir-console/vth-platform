<script setup lang="ts">
/** One delivered block, rendered by its type. All author text is plain text; nothing is parsed as HTML. */
import type { DeliveredBlock } from '@/api/library';

import AudioBlock from './blocks/AudioBlock.vue';
import CalloutBlock from './blocks/CalloutBlock.vue';
import ExampleBlock from './blocks/ExampleBlock.vue';
import HeadingBlock from './blocks/HeadingBlock.vue';
import ImageBlock from './blocks/ImageBlock.vue';
import ParagraphBlock from './blocks/ParagraphBlock.vue';
import StepsBlock from './blocks/StepsBlock.vue';

defineProps<{ block: DeliveredBlock }>();
</script>

<template>
    <HeadingBlock v-if="block.type === 'heading'" :block="block" />
    <ParagraphBlock v-else-if="block.type === 'paragraph'" :block="block" />
    <StepsBlock v-else-if="block.type === 'steps'" :block="block" />
    <ExampleBlock v-else-if="block.type === 'example'" :block="block" />
    <ImageBlock v-else-if="block.type === 'image'" :block="block" />
    <AudioBlock v-else-if="block.type === 'audio'" :block="block" />
    <CalloutBlock v-else-if="block.type === 'callout'" :block="block" />
</template>
