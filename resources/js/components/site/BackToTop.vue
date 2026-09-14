<script setup lang="ts">
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';

import AppIcon from '@/components/ui/AppIcon.vue';
import { prefersReducedMotion } from '@/composables/useReducedMotion';

const { t } = useI18n();

const visible = ref(false);
let frame = 0;

function update(): void {
    visible.value = window.scrollY > 600;
    frame = 0;
}

function onScroll(): void {
    if (frame === 0) {
        frame = window.requestAnimationFrame(update);
    }
}

function scrollToTop(): void {
    window.scrollTo({ top: 0, behavior: prefersReducedMotion() ? 'auto' : 'smooth' });
}

onMounted(() => {
    update();
    window.addEventListener('scroll', onScroll, { passive: true });
});

onBeforeUnmount(() => {
    window.removeEventListener('scroll', onScroll);

    if (frame !== 0) {
        window.cancelAnimationFrame(frame);
    }
});
</script>

<template>
    <button
        id="toTop"
        type="button"
        class="to-top"
        :class="{ 'is-on': visible }"
        :aria-label="t('home.backToTop')"
        @click="scrollToTop"
    >
        <AppIcon name="arrow-up" />
    </button>
</template>
