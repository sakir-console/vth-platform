<script setup lang="ts">
/** A sprite icon. Decorative by default; give its parent an accessible name. */
defineProps<{ name: string }>();
</script>

<template>
    <svg aria-hidden="true" focusable="false"><use :href="`#i-${name}`" /></svg>
</template>
