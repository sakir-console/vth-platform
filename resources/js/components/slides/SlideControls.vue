<script setup lang="ts">
/**
 * The player's controls (§10.8): previous, play/pause (replay on the end
 * card), next, the autoplay switch and the captions switch, then the slide
 * counter. A control that cannot act is `aria-disabled="true"`, never
 * `disabled`, so it keeps focus and does nothing. The labels are
 * tone-neutral nouns shared by learners and the Studio (D-172). The deck of an
 * interactive scene (O-16) plays itself and brings its own Continue inside the
 * game (so it is there in full screen too), so here it offers only Replay on
 * the end card.
 */
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

import { useLocaleFormat } from '@/composables/useLocaleFormat';

import type { PlayerState, PlayMode } from './useSlidePlayback';

const props = defineProps<{
    state: PlayerState;
    mode: PlayMode;
    index: number;
    total: number;
    /** `null` when the slide has no transcript, so there is nothing to show or hide. */
    captionsShown: boolean | null;
    /** The deck is an interactive scene: no slide and play controls (its Continue is in the game). */
    scene?: boolean;
    /** The end card has only just followed the game: Replay ignores a finger for a moment (`slide-end-hold`). */
    held?: boolean;
}>();
const emit = defineEmits<{
    previous: [];
    next: [];
    togglePlay: [];
    toggleAutoplay: [];
    toggleCaptions: [];
}>();

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();

const ended = computed(() => props.state === 'ended');
const canPrevious = computed(() => ended.value || props.index > 0);
const canNext = computed(() => !ended.value);
const playLabel = computed(() => {
    if (ended.value) {
        return t('slides.controls.replay');
    }

    return props.state === 'playing' ? t('slides.controls.pause') : t('slides.controls.play');
});
const counter = computed(() =>
    t('slides.controls.slideOf', {
        current: formatInteger(ended.value ? props.total : props.index + 1),
        total: formatInteger(props.total),
    }),
);

function act(available: boolean, action: 'previous' | 'next'): void {
    if (!available) {
        return;
    }

    if (action === 'previous') {
        emit('previous');
    } else {
        emit('next');
    }
}
</script>

<template>
    <div
        v-if="scene && ended"
        class="slide-controls"
        :class="{ 'slide-end-hold': held }"
        data-testid="slide-controls-scene"
    >
        <div class="slide-controls__row">
            <button
                type="button"
                class="slide-button slide-button--main"
                data-testid="slide-play-pause"
                @click="emit('togglePlay')"
            >
                <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24"><path d="M8 5v14l11-7z" /></svg>
                <span>{{ t('slides.controls.replay') }}</span>
            </button>
        </div>
    </div>
    <div v-else-if="!scene" class="slide-controls">
        <div class="slide-controls__row">
            <button
                type="button"
                class="slide-button"
                data-testid="slide-previous"
                :aria-disabled="canPrevious ? undefined : 'true'"
                @click="act(canPrevious, 'previous')"
            >
                <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24"><path d="M15 5 8 12l7 7" /></svg>
                <span>{{ t('slides.controls.previous') }}</span>
            </button>
            <button
                type="button"
                class="slide-button slide-button--main"
                data-testid="slide-play-pause"
                @click="emit('togglePlay')"
            >
                <svg v-if="state === 'playing'" aria-hidden="true" focusable="false" viewBox="0 0 24 24">
                    <path d="M8 5v14M16 5v14" />
                </svg>
                <svg v-else aria-hidden="true" focusable="false" viewBox="0 0 24 24"><path d="M8 5v14l11-7z" /></svg>
                <span>{{ playLabel }}</span>
            </button>
            <button
                type="button"
                class="slide-button"
                data-testid="slide-next"
                :aria-disabled="canNext ? undefined : 'true'"
                @click="act(canNext, 'next')"
            >
                <span>{{ t('slides.controls.next') }}</span>
                <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24"><path d="m9 5 7 7-7 7" /></svg>
            </button>
        </div>
        <div class="slide-controls__row">
            <button
                type="button"
                class="slide-button slide-button--switch"
                data-testid="slide-autoplay-toggle"
                :aria-pressed="mode === 'autoplay' ? 'true' : 'false'"
                @click="emit('toggleAutoplay')"
            >
                {{ t('slides.controls.autoplay') }}
            </button>
            <button
                v-if="captionsShown !== null"
                type="button"
                class="slide-button slide-button--switch"
                @click="emit('toggleCaptions')"
            >
                {{ captionsShown ? t('slides.controls.captionsHide') : t('slides.controls.captionsShow') }}
            </button>
            <p class="slide-counter" :aria-live="mode === 'autoplay' ? 'off' : 'polite'">{{ counter }}</p>
        </div>
    </div>
</template>
