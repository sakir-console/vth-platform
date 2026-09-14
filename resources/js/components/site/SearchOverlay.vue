<script setup lang="ts">
/**
 * Search dialog from the approved design. Opens from the header button or the
 * "/" key, closes with Escape or a backdrop click, traps focus while open,
 * restores focus afterwards, and is inert while closed.
 */
import { onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';

import AppIcon from '@/components/ui/AppIcon.vue';
import { useFocusTrap } from '@/composables/useFocusTrap';
import { useScrollLock } from '@/composables/useScrollLock';

const open = defineModel<boolean>('open', { required: true });

const { t } = useI18n();

const TAGS = ['conjuncts', 'tables', 'fractions', 'multiplyDivide', 'wordBuilding', 'plantsAnimals'] as const;

const panel = ref<HTMLElement | null>(null);
const input = ref<HTMLInputElement | null>(null);
const query = ref('');

useScrollLock(open);
// The panel fades in through a visibility transition; focus after 60 ms, as the approved design does.
useFocusTrap(panel, open, { initialFocus: () => input.value, initialFocusDelay: 60 });

function isTyping(element: Element | null): boolean {
    return (
        element instanceof HTMLElement &&
        (['INPUT', 'TEXTAREA', 'SELECT'].includes(element.tagName) || element.isContentEditable)
    );
}

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape' && open.value) {
        open.value = false;

        return;
    }

    if (event.key === '/' && !open.value && !isTyping(document.activeElement)) {
        event.preventDefault();
        open.value = true;
    }
}

function onBackdropClick(event: MouseEvent): void {
    if (event.target === panel.value) {
        open.value = false;
    }
}

function useTag(tag: (typeof TAGS)[number]): void {
    query.value = t(`home.search.tags.${tag}`);
    input.value?.focus();
}

onMounted(() => document.addEventListener('keydown', onKeydown));
onBeforeUnmount(() => document.removeEventListener('keydown', onKeydown));
</script>

<template>
    <div
        id="searchPanel"
        ref="panel"
        class="search-panel"
        :class="{ 'is-open': open }"
        role="dialog"
        :aria-modal="open ? 'true' : undefined"
        :aria-label="t('home.search.dialogLabel')"
        :inert="open ? undefined : true"
        @click="onBackdropClick"
    >
        <div class="search-panel__box">
            <label class="search-field">
                <AppIcon name="search" />
                <input
                    ref="input"
                    v-model="query"
                    type="search"
                    :placeholder="t('home.search.placeholder')"
                    :aria-label="t('home.search.inputLabel')"
                    autocomplete="off"
                />
                <kbd class="chip">{{ t('home.search.escapeKey') }}</kbd>
            </label>
            <p class="search-hint">{{ t('home.search.popular') }}</p>
            <div class="search-tags">
                <button v-for="tag in TAGS" :key="tag" type="button" @click="useTag(tag)">
                    {{ t(`home.search.tags.${tag}`) }}
                </button>
            </div>
        </div>
    </div>
</template>
