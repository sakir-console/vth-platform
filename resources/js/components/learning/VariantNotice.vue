<script setup lang="ts">
/** Announces a new explanation politely; the region stays in the page so every change is read. */
import '@css/panel/learning.css';

defineProps<{ text: string }>();
</script>

<template>
    <p class="variant-notice" :class="{ 'is-empty': text === '' }" role="status" aria-live="polite">{{ text }}</p>
</template>
