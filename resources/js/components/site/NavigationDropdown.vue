<script setup lang="ts">
/**
 * A header mega-dropdown (disclosure pattern). Opens on hover with a short
 * close delay, toggles on click, and supports the keyboard: ArrowDown opens
 * and focuses the first link, arrows/Home/End move between links, Escape
 * closes and returns focus to the trigger, and leaving with Tab closes it.
 */
import { nextTick, onBeforeUnmount, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';

import AppIcon from '@/components/ui/AppIcon.vue';
import type { NavGroup } from '@/content/home';
import { focusWhenReady } from '@/utils/focus';

const props = defineProps<{
    group: NavGroup;
    open: boolean;
}>();

const emit = defineEmits<{ 'update:open': [open: boolean] }>();

const { t } = useI18n();

const root = ref<HTMLElement | null>(null);
const trigger = ref<HTMLButtonElement | null>(null);
const panel = ref<HTMLElement | null>(null);
const panelId = useId();

let closeTimer: number | undefined;
let cancelFocus: (() => void) | undefined;

function setOpen(open: boolean): void {
    window.clearTimeout(closeTimer);
    cancelFocus?.();
    emit('update:open', open);
}

function onMouseEnter(): void {
    setOpen(true);
}

function onMouseLeave(): void {
    window.clearTimeout(closeTimer);
    closeTimer = window.setTimeout(() => emit('update:open', false), 160);
}

function links(): HTMLAnchorElement[] {
    return panel.value ? Array.from(panel.value.querySelectorAll('a')) : [];
}

async function onTriggerKeydown(event: KeyboardEvent): Promise<void> {
    if (event.key === 'ArrowDown') {
        event.preventDefault();
        setOpen(true);
        await nextTick();
        // The panel is still `visibility: hidden` until its transition starts.
        cancelFocus = focusWhenReady(() => links()[0]);
    } else if (event.key === 'Escape' && props.open) {
        event.preventDefault();
        setOpen(false);
    }
}

function onPanelKeydown(event: KeyboardEvent): void {
    const items = links();
    const index = items.indexOf(document.activeElement as HTMLAnchorElement);
    const move = (next: number) => {
        event.preventDefault();
        items[(next + items.length) % items.length]?.focus();
    };

    switch (event.key) {
        case 'ArrowDown':
            move(index + 1);
            break;
        case 'ArrowUp':
            move(index - 1);
            break;
        case 'Home':
            move(0);
            break;
        case 'End':
            move(items.length - 1);
            break;
        case 'Escape':
            event.preventDefault();
            setOpen(false);
            trigger.value?.focus();
            break;
    }
}

function onFocusOut(event: FocusEvent): void {
    const next = event.relatedTarget;

    if (props.open && next instanceof Node && !root.value?.contains(next)) {
        setOpen(false);
    }
}

onBeforeUnmount(() => {
    window.clearTimeout(closeTimer);
    cancelFocus?.();
});
</script>

<template>
    <div
        ref="root"
        class="nav__item"
        :class="{ 'is-open': open }"
        data-dropdown
        @mouseenter="onMouseEnter"
        @mouseleave="onMouseLeave"
        @focusout="onFocusOut"
    >
        <button
            ref="trigger"
            type="button"
            class="nav__link"
            :aria-expanded="open"
            :aria-controls="panelId"
            @click="setOpen(!open)"
            @keydown="onTriggerKeydown"
        >
            {{ t(`home.header.${group.id}.label`) }} <AppIcon name="chevron" class="caret" />
        </button>
        <div :id="panelId" ref="panel" class="mega" :class="{ 'mega--wide': group.wide }" @keydown="onPanelKeydown">
            <a v-for="link in group.links" :key="link.key" class="mega__link" :href="link.href">
                <span class="icon-tile" :class="`tone-${link.tone}`"><AppIcon :name="link.icon" /></span>
                <span>
                    <span class="mega__t"
                        >{{ t(`home.header.${group.id}.${link.key}.title`) }}
                        <em v-if="link.chip" class="chip chip--accent">{{
                            t(`home.header.${group.id}.${link.key}.chip`)
                        }}</em></span
                    >
                    <span class="mega__d">{{ t(`home.header.${group.id}.${link.key}.description`) }}</span>
                </span>
            </a>
        </div>
    </div>
</template>
