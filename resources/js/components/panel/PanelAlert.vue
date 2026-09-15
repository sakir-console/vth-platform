<script setup lang="ts">
/** Page-level message. Errors are announced immediately; notices politely. */
withDefaults(defineProps<{ tone?: 'error' | 'info' | 'success' | 'warning'; title?: string; message: string }>(), {
    tone: 'error',
    title: '',
});
</script>

<template>
    <div
        class="panel-alert"
        :class="`panel-alert--${tone}`"
        :role="tone === 'error' ? 'alert' : 'status'"
        :aria-live="tone === 'error' ? 'assertive' : 'polite'"
    >
        <p v-if="title" class="panel-alert__title">{{ title }}</p>
        <p class="panel-alert__text">{{ message }}</p>
        <slot />
    </div>
</template>
