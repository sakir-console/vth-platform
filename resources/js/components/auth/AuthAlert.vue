<script setup lang="ts">
/** Form-level message. Errors are announced immediately; notices politely. */
withDefaults(defineProps<{ tone?: 'error' | 'info' | 'success'; title?: string; message: string }>(), {
    tone: 'error',
    title: '',
});
</script>

<template>
    <div
        class="auth-alert"
        :class="`auth-alert--${tone}`"
        :role="tone === 'error' ? 'alert' : 'status'"
        :aria-live="tone === 'error' ? 'assertive' : 'polite'"
    >
        <p v-if="title" class="auth-alert__title">{{ title }}</p>
        <p class="auth-alert__text">{{ message }}</p>
    </div>
</template>
