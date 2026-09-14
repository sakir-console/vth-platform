<script setup lang="ts">
import { RouterView } from 'vue-router';

import IconSprite from '@/components/ui/IconSprite.vue';
import { useDocumentMeta } from '@/composables/useDocumentMeta';

useDocumentMeta();
</script>

<template>
    <IconSprite />
    <RouterView />
</template>
