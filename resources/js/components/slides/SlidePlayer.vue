<script setup lang="ts">
/**
 * The slide player (§10.8, D-190), used by the learner's run page and the
 * Studio preview: a start card (autoplay or manual), the current slide, its
 * transcript, the controls and an end card. It follows the WAI-ARIA carousel
 * pattern and never calls the API: the chosen mode goes to the parent
 * (`update:mode`) and the end of the deck is reported (`ended`). The parent
 * pauses it before a request through the exposed `pause()` (rule 8).
 *
 * A deck of an interactive scene (O-16) has no start card and no mode choice:
 * it plays itself, never advances by a timer or narration, and its controls
 * are inside the game, so that they are there in full screen too: Continue (the
 * next step of the lesson, like Next at the last slide; it asks once before the
 * last slide), "Pause animations" and full screen; the page adds "I didn't
 * understand". Replay is on the end card. The end card that follows a game
 * ignores a finger for a moment (`SCENE_END_HOLD_MS`, `endHeld`), so the second
 * tap of a double tap on the last slide cannot press a button of the card.
 */
import '@css/panel/slides.css';
import './scene/scene.css';

import { computed, nextTick, onBeforeUnmount, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

import type { Locale } from '@/api/contentTypes';
import type { DeliveredBlock, DeliveredMedia, DeliveredSlide, LessonDelivery } from '@/api/library';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

import { loadLottie } from './lottie';
import { prefetchLottie } from './lottieData';
import { SCENE_END_HOLD_MS } from './scene/useSceneRuntime';
import SlideCaption from './SlideCaption.vue';
import SlideControls from './SlideControls.vue';
import SlideStage from './SlideStage.vue';
import { type NarrationAdapter, type PlayMode, useSlidePlayback } from './useSlidePlayback';

export interface SlidePlayerLabels {
    startTitle?: string;
    startAutoplay?: string;
    startManual?: string;
    endTitle?: string;
}

const props = withDefaults(
    defineProps<{
        variant: LessonDelivery['variants'][number];
        lang: Locale;
        mode: PlayMode | null;
        labels?: SlidePlayerLabels;
    }>(),
    { labels: () => ({}) },
);
const emit = defineEmits<{ 'update:mode': [mode: PlayMode]; ended: [] }>();

const { t, locale } = useI18n();
const { formatInteger } = useLocaleFormat();

const root = ref<HTMLElement | null>(null);
const group = ref<HTMLElement | null>(null);
const endHeading = ref<HTMLElement | null>(null);
const audio = ref<HTMLAudioElement | null>(null);

const slides = computed<DeliveredSlide[]>(() => props.variant.deck?.slides ?? []);

/** The narration of a slide: an audio block of a generated slide, or a pre-made slide's narration. */
function narrationFor(slide: DeliveredSlide | undefined): { media: DeliveredMedia; transcript: string } | null {
    if (slide === undefined || slide.kind === 'scene') {
        return null;
    }

    if (slide.kind === 'blocks') {
        const block = props.variant.blocks.find(
            (candidate): candidate is Extract<DeliveredBlock, { type: 'audio' }> =>
                candidate.type === 'audio' && candidate.lineage_id === slide.narration_lineage_id,
        );

        return block ? { media: block.media, transcript: block.transcript } : null;
    }

    return slide.narration ? { media: slide.narration, transcript: slide.transcript ?? '' } : null;
}

const narrationAdapter: NarrationAdapter = {
    play() {
        void nextTick(async () => {
            const element = audio.value;

            // The child may have paused, or moved on, before the element had its new source.
            if (element === null || current.value === null || playback.narration.value !== 'loading') {
                return;
            }

            try {
                await element.play();
            } catch (error) {
                if (!(error instanceof DOMException && error.name === 'AbortError')) {
                    playback.onNarrationError();
                }
            }
        });
    },
    pause() {
        audio.value?.pause();
    },
    rewind() {
        if (audio.value !== null) {
            audio.value.currentTime = 0;
        }
    },
};

const playback = useSlidePlayback({
    slides: () => slides.value,
    narration: narrationAdapter,
    onModeChange: (mode) => emit('update:mode', mode),
    onEnded: () => emit('ended'),
});

const current = computed(() => narrationFor(playback.slide.value));
const next = computed(() => (playback.lookAhead.value === null ? undefined : slides.value[playback.lookAhead.value]));
const nextNarration = computed(() => narrationFor(next.value));
const nextPictures = computed<string[]>(() => {
    const slide = next.value;

    if (slide === undefined) {
        return [];
    }

    if (slide.kind === 'image') {
        return [slide.visual.url];
    }

    if (slide.kind === 'blocks') {
        return props.variant.blocks
            .filter((block) => block.type === 'image' && slide.block_lineage_ids.includes(block.lineage_id))
            .map((block) => (block as Extract<DeliveredBlock, { type: 'image' }>).media.url);
    }

    return [];
});

// The next Lottie's data and the player code are fetched ahead in autoplay only (D-171).
watch(next, (slide) => {
    if (slide?.kind === 'lottie') {
        prefetchLottie(slide.visual.url).catch(() => undefined);
        loadLottie().catch(() => undefined);
    }
});

const deckKey = computed(() => `${props.variant.variant}|${slides.value.map((slide) => slide.key).join(',')}`);

/** Moves focus to slide 1's group, or the end card's heading, after the DOM has changed. */
function focusLater(target: 'group' | 'end'): void {
    void nextTick(() => (target === 'group' ? group.value : endHeading.value)?.focus());
}

// A later deck of the run starts at slide 1 in the chosen mode; the first one waits on the start card (rule 1).
watch(deckKey, () => playback.reset(props.mode));
playback.reset(props.mode);

watch(
    () => props.mode,
    (mode) => {
        if (mode !== null && mode !== playback.mode.value) {
            playback.setMode(mode, false);
        }
    },
);

function choose(mode: PlayMode): void {
    playback.start(mode);
    focusLater('group');
}

/** A child's Next onto the end card focuses its heading; Replay focuses slide 1 (rules 3 and 4). */
function keepFocus(
    action: () => 'end' | 'slide' | 'replay' | 'resume' | null,
): 'end' | 'slide' | 'replay' | 'resume' | null {
    const result = action();

    if (result === 'end') {
        focusLater('end');
    } else if (result === 'replay') {
        focusLater('group');
    }

    return result;
}

/*
 * The end card right after a game (O-16). The last slide's closing tap (a button that ends the scene, or the
 * whole-slide "next" of the converter) hands over at once, and the second tap of a double tap, 100 to 250 ms later,
 * would land on whatever the new layout puts under the finger: "I didn't understand" (a server write that switches the
 * explanation) or "Show me" (opens the questions). The settle time of the game cannot hold it: the game is gone. So the
 * card, its Replay and, through `endHeld`, the page's own bar below the player ignore a finger or a mouse for
 * `SCENE_END_HOLD_MS` (`pointer-events: none`: the tap falls on the card's background, harmless). Keyboard and
 * assistive technology are never held, because their activation is not a hit test. Only an end that follows a scene
 * slide is held; every other deck is as it was.
 */
const endHeld = ref(false);
let endHoldTimer: ReturnType<typeof setTimeout> | null = null;

function releaseEnd(): void {
    if (endHoldTimer !== null) {
        clearTimeout(endHoldTimer);
        endHoldTimer = null;
    }

    endHeld.value = false;
}

function holdEnd(): void {
    releaseEnd();
    endHeld.value = true;
    endHoldTimer = setTimeout(releaseEnd, SCENE_END_HOLD_MS);
}

/** The scene hands over (a button that ends it, or Continue): on the last slide that is the end card, held. */
function leaveScene(): void {
    if (keepFocus(playback.next) === 'end') {
        holdEnd();
    }
}

// Replay (or a new deck) takes the card away: nothing is held any more.
watch(
    () => playback.ended.value,
    (ended) => {
        if (!ended) {
            releaseEnd();
        }
    },
);
onBeforeUnmount(releaseEnd);

/*
 * When a slide or the end card replaces the element that had focus (a picture's toggle, the end card's
 * heading), focus stays in the player instead of falling to the page (2.4.3). An element that stays, such as
 * a control, keeps it: autoplay itself never moves focus.
 */
watch(
    [() => playback.index.value, () => playback.ended.value, deckKey],
    () => {
        if (!(root.value?.contains(document.activeElement) ?? false)) {
            return;
        }

        void nextTick(() => {
            if (!(root.value?.contains(document.activeElement) ?? false)) {
                (playback.ended.value ? endHeading.value : group.value)?.focus();
            }
        });
    },
    { flush: 'pre' },
);

function onKeydown(event: KeyboardEvent): void {
    // The arrow keys belong to the scene's buttons: they must not carry a child out of the game.
    if (
        playback.state.value === 'choosing' ||
        playback.isScene.value ||
        event.altKey ||
        event.ctrlKey ||
        event.metaKey ||
        event.shiftKey
    ) {
        return;
    }

    const target = event.target as HTMLElement | null;

    if (target !== null && (target.isContentEditable || ['INPUT', 'TEXTAREA', 'SELECT'].includes(target.tagName))) {
        return;
    }

    if (event.key === 'ArrowRight') {
        event.preventDefault();
        keepFocus(playback.next);
    } else if (event.key === 'ArrowLeft') {
        event.preventDefault();
        keepFocus(playback.previous);
    }
}

function onTimeUpdate(): void {
    const element = audio.value;

    if (element !== null && Number.isFinite(element.duration)) {
        playback.onNarrationTime((element.duration - element.currentTime) * 1000);
    }
}

function onAudioError(): void {
    if (current.value !== null) {
        playback.onNarrationError();
    }
}

// A scene counts its own slides; the deck around it is one step.
const slideLabel = computed(() =>
    playback.isScene.value
        ? t('slides.deck.label')
        : t('slides.controls.slideOf', {
              current: formatInteger(playback.index.value + 1),
              total: formatInteger(playback.total.value),
          }),
);
const noticeText = computed(() => (playback.notice.value ? t(`slides.status.${playback.notice.value}`) : ''));

defineExpose({
    /** Stops playback before a request ("I didn't understand", "show me"; rule 8). */
    pause: () => playback.pause(),
    /**
     * Whether the end card has only just followed a game and still ignores a finger (`SCENE_END_HOLD_MS`). The page
     * gives the same hold to the buttons it keeps below the player (`slide-end-hold`).
     */
    endHeld,
});
</script>

<template>
    <section
        ref="root"
        class="slide-player"
        data-testid="slide-player"
        :data-mode="playback.mode.value ?? undefined"
        :data-state="playback.state.value"
        :data-slide="playback.state.value === 'choosing' ? undefined : playback.index.value + 1"
        :data-source="variant.deck?.source"
        :aria-roledescription="t('slides.deck.roleDescription')"
        :aria-label="t('slides.deck.label')"
        @keydown="onKeydown"
    >
        <div v-if="playback.state.value === 'choosing'" class="slide-start">
            <p v-if="labels.startTitle" class="slide-start__title">{{ labels.startTitle }}</p>
            <div class="slide-start__choices">
                <button
                    type="button"
                    class="btn btn--brand slide-start__choice"
                    data-testid="slide-start-autoplay"
                    @click="choose('autoplay')"
                >
                    {{ labels.startAutoplay ?? t('slides.controls.autoplay') }}
                </button>
                <button
                    type="button"
                    class="btn btn--ghost slide-start__choice"
                    data-testid="slide-start-manual"
                    @click="choose('manual')"
                >
                    {{ labels.startManual ?? t('slides.controls.manual') }}
                </button>
            </div>
        </div>

        <template v-else>
            <div
                v-if="playback.ended.value"
                class="slide-end"
                :class="{ 'slide-end-hold': endHeld }"
                :data-held="endHeld ? 'true' : undefined"
                data-testid="slide-end"
            >
                <h3 ref="endHeading" class="slide-end__title" tabindex="-1">
                    {{ labels.endTitle ?? t('slides.status.ended') }}
                </h3>
                <slot name="end" />
            </div>
            <div v-else ref="group" class="slide-group" role="group" :aria-label="slideLabel" tabindex="-1">
                <SlideStage
                    v-if="playback.slide.value"
                    :key="playback.slide.value.key"
                    :slide="playback.slide.value"
                    :blocks="variant.blocks"
                    :lang="lang"
                    :animation-play="playback.animationWanted.value"
                    :scene-pause="playback.scenePause.value"
                    @update:animation-play="playback.setAnimation"
                    @animation-state="playback.onAnimationState"
                    @continue="leaveScene"
                />
            </div>

            <SlideCaption
                v-if="!playback.ended.value && current && current.transcript && !playback.captionsHidden.value"
                :text="current.transcript"
                :lang="lang"
            />

            <SlideControls
                :state="playback.state.value"
                :mode="playback.mode.value ?? 'manual'"
                :index="playback.index.value"
                :total="playback.total.value"
                :scene="playback.isScene.value"
                :held="endHeld"
                :captions-shown="
                    !playback.ended.value && current && current.transcript ? !playback.captionsHidden.value : null
                "
                @previous="keepFocus(playback.previous)"
                @next="keepFocus(playback.next)"
                @toggle-play="keepFocus(playback.togglePlay)"
                @toggle-autoplay="playback.setMode(playback.mode.value === 'autoplay' ? 'manual' : 'autoplay')"
                @toggle-captions="playback.captionsHidden.value ? playback.showCaptions() : playback.hideCaptions()"
            />
        </template>

        <p class="slide-status" role="status" :lang="locale">{{ noticeText }}</p>

        <audio
            ref="audio"
            data-testid="slide-narration"
            :data-narration="playback.narration.value"
            :src="current?.media.url"
            preload="none"
            hidden
            :aria-label="t('slides.controls.listen')"
            @playing="playback.onNarrationPlaying"
            @ended="playback.onNarrationEnded"
            @error="onAudioError"
            @timeupdate="onTimeUpdate"
        ></audio>
        <template v-if="next">
            <audio
                v-if="nextNarration"
                class="slide-lookahead"
                :src="nextNarration.media.url"
                :preload="playback.preloadNextNarration.value ? 'auto' : 'none'"
                hidden
                aria-hidden="true"
            ></audio>
            <img
                v-for="url in nextPictures"
                :key="url"
                class="slide-lookahead"
                :src="url"
                alt=""
                loading="eager"
                hidden
                aria-hidden="true"
            />
        </template>
    </section>
</template>
