<script setup lang="ts">
/**
 * A link whose destination does not exist yet. Keeps the design's appearance
 * but never navigates or jumps to the top of the page; it stays focusable and
 * announces itself as unavailable ("Coming soon").
 */
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

const props = defineProps<{
    /** Accessible name for icon-only links. */
    label?: string;
}>();

const { t } = useI18n();

const accessibleName = computed(() =>
    props.label === undefined ? undefined : `${props.label} (${t('a11y.comingSoon')})`,
);

function prevent(event: Event): void {
    event.preventDefault();
}
</script>

<template>
    <a
        role="link"
        tabindex="0"
        aria-disabled="true"
        :aria-label="accessibleName"
        :title="t('a11y.comingSoon')"
        data-coming-soon
        @click="prevent"
        @keydown.enter="prevent"
        ><slot /><span v-if="label === undefined" class="sr-only"> ({{ t('a11y.comingSoon') }})</span></a
    >
</template>
