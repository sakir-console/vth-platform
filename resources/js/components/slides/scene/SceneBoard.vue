<script setup lang="ts">
/**
 * The playable part of an interactive slide (O-16): the current scene slide's pictures, its tap areas as real
 * buttons, a polite live region, and the toolbar ("Pause animations", full screen and, in the player, Continue).
 * It draws what `useSceneRuntime` reports and follows only the plain data of a parsed scene: pictures by URL from the
 * delivered media map, no HTML, nothing evaluated. Nothing about playback is sent anywhere.
 *
 * - A hotspot that sits on a hidden layer is not drawn at all (inert: not tappable, focusable or announced).
 * - A tap that lands beside a small hotspot goes to the nearest one, never to a neighbour's drawn box (`hitTest`).
 * - The converter's whole-slide "next slide" hotspot (`hnext`) is background: first in the document, reachable by the
 *   keyboard, but it takes no tap of its own (`pointer-events: none`). A tap on the empty stage goes to the nearest
 *   real button in reach and only when there is none to that background button.
 * - Until the slide's base picture has arrived a calm placeholder says so (and goes when the picture loaded or failed).
 *   While it is on its way, and while it is lost, a finger or a mouse does nothing on the slide (the child cannot see
 *   what a tap would do); the keyboard and assistive technology are not held back, with ONE exception: while the
 *   picture is lost the tap areas are inert (see below), so the keyboard never lands on a button hidden under the
 *   lost-picture note. When it arrives, the settle time after a jump starts again (`runtime.markShown`), unless the
 *   browser already held the picture.
 * - A lost picture says so in a calm sentence with a "Try again" button that asks for it again. "Lost" is an `error`
 *   event, or no answer at all for `SCENE_PICTURE_STALL_MS` (the request is then left running: if the picture still
 *   arrives, the note goes and the slide plays on; only "Try again" asks again). While it is lost the tap areas are
 *   `inert`, so Tab goes from "Try again" to the player's controls and never onto a button under the opaque note;
 *   they are reachable again when the picture arrives or a new try succeeds. Pause, full screen, Continue and, while
 *   the picture is only on its way, the answer buttons are not affected.
 * - Continue (only where `canContinue`, the player) leaves the game; before the last slide it asks once.
 *   A hotspot that leaves the scene by itself needs no question. Where the scene cannot hand over to a lesson
 *   (the library and the read-only views) it starts again from its first slide and says so.
 */
import '@css/panel/slides.css';
import './scene.css';

import { computed, nextTick, onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

import type { Locale } from '@/api/contentTypes';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

import { pickTarget } from './hitTest';
import { effectToAnimation } from './sceneEffects';
import { type ParsedScene, readingOrder } from './sceneGuard';
import { SCENE_NEXT_HOTSPOT_KEY, type SceneHotspot, type SceneRect } from './types';
import { browserSceneEnvironment, SCENE_PICTURE_STALL_MS, type SceneInput, useSceneRuntime } from './useSceneRuntime';
import { isNarrowPortrait, lockLandscape, onViewportChange, unlockOrientation } from './viewport';

/** How many reachable slides, and pictures, are loaded ahead (low data). */
const AHEAD_SLIDES = 6;
const AHEAD_PICTURES = 30;
/** A picture that arrives sooner than this shows no placeholder at all (a cached slide must not flash a note). */
const LOADING_DELAY_MS = 200;

const props = withDefaults(
    defineProps<{
        parsed: ParsedScene;
        pauseSignal?: number;
        /** The player: Continue is offered and a hotspot that ends the scene hands the lesson on. */
        canContinue?: boolean;
        /** The lesson's language, for the words that come from the lesson (a revealed layer's label). */
        lang?: Locale;
    }>(),
    { pauseSignal: 0, canContinue: false, lang: undefined },
);
const emit = defineEmits<{ continue: [] }>();

const { t, locale } = useI18n();
const { formatInteger } = useLocaleFormat();

/** The note shown in the library and the read-only views after a hotspot that ends the scene. */
const endedHere = ref(false);

/** A hotspot that ends the scene by itself: no question. Where there is no lesson to go on to, start again. */
function leaveByItself(): void {
    if (props.canContinue) {
        emit('continue');

        return;
    }

    runtime.restart();
    endedHere.value = true;
}

const runtime = useSceneRuntime({ scene: () => props.parsed.scene, onContinue: leaveByItself });
const scene = computed(() => props.parsed.scene);
const current = runtime.slide;

const frame = ref<HTMLElement | null>(null);
const stage = ref<HTMLElement | null>(null);
const continueButton = ref<HTMLElement | null>(null);
const refuseButton = ref<HTMLElement | null>(null);

const urlOf = (picture: string): string => props.parsed.urls.get(picture) ?? '';
/** The whole-slide "next slide" button of a slide with no jump: background, not a place on the page. */
const isBackground = (spot: SceneHotspot): boolean => spot.key === SCENE_NEXT_HOTSPOT_KEY;
/** In reading order (the tab order), the background button first; a hotspot on a hidden layer is left out. */
const hotspots = computed(() =>
    readingOrder(
        current.value.hotspots.filter((spot) => runtime.isActive(spot)),
        isBackground,
    ),
);
/** Whether a tap on the empty stage can still advance the slide (the mouse shows it with a pointer). */
const clickThrough = computed(() => hotspots.value.some(isBackground));
/** Smaller boxes are drawn above bigger ones, so the button meant is the one under the finger. */
const stacking = computed(() => {
    const bySize = [...hotspots.value].sort((a, b) => b.w * b.h - a.w * a.h);

    return new Map(bySize.map((spot, index) => [spot.key, index + 1]));
});
const stageStyle = computed(() => ({
    '--scene-w': String(scene.value.size.w),
    '--scene-h': String(scene.value.size.h),
}));

function percent(value: number, total: number): string {
    return `${Number(((value / total) * 100).toFixed(4))}%`;
}

function place(rect: SceneRect): Record<string, string> {
    const { w, h } = scene.value.size;

    return {
        left: percent(rect.x, w),
        top: percent(rect.y, h),
        width: percent(rect.w, w),
        height: percent(rect.h, h),
    };
}

function spotStyle(spot: SceneHotspot): Record<string, string> {
    return { ...place(spot), zIndex: String(stacking.value.get(spot.key) ?? 1) };
}

const position = computed(() =>
    t('slides.controls.slideOf', {
        current: formatInteger(runtime.index.value + 1),
        total: formatInteger(runtime.total.value),
    }),
);

// ----------------------------------------------------------------- taps --

/**
 * A click with no pointer (`detail` 0: Enter or Space, a screen reader, a switch) is deliberate and is not held back
 * by the settle time after a slide change; a finger or a mouse (`detail` 1 or more) is.
 */
function onSpotClick(event: MouseEvent, key: string): void {
    activate(key, event.detail === 0 ? 'keyboard' : 'pointer');
}

function activate(key: string, input: SceneInput = 'pointer'): void {
    // The child cannot see the slide yet (its picture is on its way, or did not come): a finger or a mouse cannot mean
    // anything here, so the tap is ignored, whatever the button does (an answer's feedback included). The keyboard and
    // assistive technology are deliberate and are not held back. The note below is left as it was.
    if (input === 'pointer' && picture.value !== 'loaded') {
        return;
    }

    const noted = endedHere.value;

    // A tap that does something withdraws the note (and a hotspot that ends the scene may set it again, inside
    // `runtime.activate`); a tap that was ignored (too soon after a slide change, steps still running) leaves it.
    endedHere.value = false;

    if (runtime.activate(key, input) !== 'ran') {
        endedHere.value = noted;
    }
}

/**
 * A tap on the empty stage (the stage itself got it, no button): the real button nearest to the finger, if the finger
 * is within a 44 px reach of it, else the slide's background "next" button, if it has one. A tap on a drawn box never
 * gets here: that button takes it.
 */
function onStageClick(event: MouseEvent): void {
    const element = stage.value;

    if (element === null || event.target !== element) {
        return;
    }

    const box = element.getBoundingClientRect();
    const bordered = element.clientWidth > 0;
    const width = bordered ? element.clientWidth : box.width;

    if (width <= 0) {
        return;
    }

    const scale = width / scene.value.size.w;
    const point = {
        x: (event.clientX - box.left - (bordered ? element.clientLeft : 0)) / scale,
        y: (event.clientY - box.top - (bordered ? element.clientTop : 0)) / scale,
    };
    const hit = pickTarget(hotspots.value, isBackground, point, scale);

    if (hit !== null) {
        activate(hit.key);
    }
}

// ------------------------------------------------------------- loading --

/**
 * The base picture of the slide on show: on its way, here, or lost. Only `loaded` lets a finger through (`activate`);
 * a lost one says so and offers "Try again" (`retryPicture`), and its tap areas are inert. Lost means an `error`
 * event, or no answer for `SCENE_PICTURE_STALL_MS` (`stall`); a lost picture that still arrives is `loaded` again.
 */
const picture = ref<'loading' | 'loaded' | 'failed'>('loading');
/** The picture has been on its way for a moment: only then is the placeholder drawn, so a cached slide never flashes. */
const waited = ref(false);
/** Counts the asks for a lost picture on this slide. It keys the image, so each one is a new `<img>` and a new request. */
const retry = ref(0);
const baseImage = ref<HTMLImageElement | null>(null);
/** The placeholder's delay and the stall limit: both run from the moment the slide's picture is asked for. */
let waitTimer: ReturnType<typeof setTimeout> | null = null;
let stallTimer: ReturnType<typeof setTimeout> | null = null;
const loading = computed(() => picture.value === 'loading' && waited.value);

/** The address the base picture is asked for: the scene's own, and after a "Try again" on this slide `?try=N` as well. */
const baseSource = computed(() => {
    const url = urlOf(current.value.base);

    return retry.value === 0 || url === '' ? url : `${url}?try=${retry.value}`;
});

/** Stops both timers: the picture settled (or is held), the slide changed, a new try starts, or the board is gone. */
function stopWaiting(): void {
    if (waitTimer !== null) {
        clearTimeout(waitTimer);
        waitTimer = null;
    }

    if (stallTimer !== null) {
        clearTimeout(stallTimer);
        stallTimer = null;
    }
}

/**
 * No `load` and no `error` for `SCENE_PICTURE_STALL_MS`: the picture is called lost, with the same sentence and
 * "Try again" as for an `error`, told once. The image element is not touched and its request is left running, so a
 * slow but working download is never cancelled: if it arrives, `settlePicture` takes it as any picture that arrives.
 */
function stall(): void {
    stallTimer = null;

    if (picture.value === 'loading') {
        picture.value = 'failed';
        say(t('slides.scene.failed'), locale.value);
    }
}

/** A slide has appeared (the first, or after a jump): its base picture is on its way. */
function startLoading(): void {
    stopWaiting();
    waited.value = false;
    picture.value = 'loading';
    waitTimer = setTimeout(() => {
        waitTimer = null;
        waited.value = true;
    }, LOADING_DELAY_MS);
    stallTimer = setTimeout(stall, SCENE_PICTURE_STALL_MS);
}

/**
 * The picture settled; `event.target` must be this slide's own image (a slide left behind can still finish loading).
 * A picture that arrives now is seen for the first time (also one that was called lost after a stall): the settle time
 * starts again, so a tap aimed at the slide before cannot hit this one the instant it appears. A picture
 * `checkCached` found already here never gets here with a change (its `load` event finds it `loaded`), so it is never
 * held. A lost picture is told once, politely (an `error` after a stall is the same loss, not a second one).
 */
function settlePicture(event: Event, state: 'loaded' | 'failed'): void {
    if (event.target !== baseImage.value || picture.value === state) {
        return;
    }

    picture.value = state;
    stopWaiting();

    if (state === 'loaded') {
        runtime.markShown();
    } else {
        say(t('slides.scene.failed'), locale.value);
    }
}

/**
 * "Try again": a new image element asks for the picture again, and the slide waits for it as for any other. It asks
 * under a new address (`?try=N`, `baseSource`): a browser joins a new image of the same address to a request that is
 * still pending, and the pending one is usually the look-ahead image of the slide before, which stays alive until the
 * browser collects it, so asking again under the same address did nothing for a picture that hangs (found in a real
 * browser, round 4). The media route takes no signature and ignores the query.
 */
function retryPicture(): void {
    retry.value += 1;
    startLoading();

    // The button that had focus goes with the note: the watch on `picture` below keeps focus on the slide.
    void nextTick(checkCached);
}

/** A picture the browser already holds may be complete before its load event arrives: no placeholder for it. */
function checkCached(): void {
    const image = baseImage.value;

    if (picture.value === 'loading' && image !== null && image.complete && image.naturalWidth > 0) {
        picture.value = 'loaded';
        stopWaiting();
    }
}

startLoading();
watch(
    () => runtime.visits.value,
    () => {
        retry.value = 0;
        startLoading();
    },
    { flush: 'pre' },
);
watch(() => runtime.visits.value, checkCached, { flush: 'post' });

/*
 * Focus and the lost-picture note. While the picture is lost its tap areas are inert (the template), so a focus that
 * sat on one when the note came (a stall can come at any moment) moves to the slide, and the next Tab reaches "Try
 * again"; and the note's own button goes away when the picture arrives or a new try starts, so a focus that sat on it
 * moves to the slide too, instead of falling to the page (2.4.3). Focus elsewhere (the player's controls) is left alone.
 */
watch(
    picture,
    () => {
        if (!(stage.value?.contains(document.activeElement) ?? false)) {
            return;
        }

        void nextTick(() => {
            const active = document.activeElement;
            const gone = !(stage.value?.contains(active) ?? false);
            // A browser leaves focus on an element that has just become inert until its next frame.
            const inert = active instanceof Element && active.closest('[inert]') !== null;

            if (gone || inert) {
                stage.value?.focus({ preventScroll: true });
            }
        });
    },
    { flush: 'pre' },
);

// ---------------------------------------------------------------- live --

interface LivePart {
    text: string;
    lang: string | undefined;
}

const live = ref<LivePart[]>([]);
let queue: LivePart[] = [];
let flushing = false;

async function flushLive(): Promise<void> {
    const parts = queue.map((part, index) => ({
        ...part,
        text: index < queue.length - 1 ? `${part.text}. ` : part.text,
    }));
    queue = [];
    flushing = false;
    // Cleared first, so that the same words said twice are announced twice.
    live.value = [];
    await nextTick();
    live.value = parts;
}

/** `language` is the language the words are in: the interface's for the position, the lesson's for a label. */
function say(message: string, language: string | undefined): void {
    queue.push({ text: message, lang: language });

    if (!flushing) {
        flushing = true;
        void Promise.resolve().then(flushLive);
    }
}

// A new slide is announced by its place in the scene, then what it reveals by itself.
watch(
    () => runtime.visits.value,
    () => {
        if (runtime.total.value > 1) {
            say(position.value, locale.value);
        }
    },
);
watch(
    () => runtime.announcement.value,
    (announcement) => {
        if (announcement !== null) {
            say(announcement.text, props.lang);
        }
    },
);

// --------------------------------------------------------------- focus --

/*
 * A tap on a hotspot that leads to another slide replaces the button that had focus, and so does a button whose
 * layer goes away. Focus then moves to the stage (named by the slide's text), so a keyboard or screen-reader user
 * stays inside the scene (2.4.3).
 */
watch(
    [() => runtime.visits.value, () => runtime.visible.value],
    () => {
        const held = stage.value?.contains(document.activeElement) ?? false;

        void nextTick(() => {
            if (held && !(stage.value?.contains(document.activeElement) ?? false)) {
                stage.value?.focus({ preventScroll: true });
            }
        });
    },
    { flush: 'pre' },
);

// ------------------------------------------------------------- leaving --

/** Continue was pressed before the last slide: the question "Finish the game?" is shown. */
const asking = ref(false);
const onLastSlide = computed(() => runtime.index.value >= runtime.total.value - 1);

function ask(): void {
    if (onLastSlide.value) {
        emit('continue');

        return;
    }

    asking.value = true;
    void nextTick(() => refuseButton.value?.focus());
}

function refuse(): void {
    asking.value = false;
    void nextTick(() => continueButton.value?.focus());
}

function leave(): void {
    asking.value = false;
    emit('continue');
}

// A tap that takes the game to another slide withdraws the question.
watch(
    () => runtime.visits.value,
    () => {
        asking.value = false;
    },
);

// ---------------------------------------------------------- animations --

const layerElements = new Map<string, HTMLElement>();
let animations: Animation[] = [];
let started = false;

function setLayer(key: string, element: unknown): void {
    if (element instanceof HTMLElement) {
        layerElements.set(key, element);
    } else {
        layerElements.delete(key);
    }
}

function cancelAnimations(): void {
    animations.forEach((animation) => animation.cancel());
    animations = [];
    started = false;
}

/** Starts the slide's effects the first time they are wanted; afterwards pauses and resumes the same ones. */
function syncAnimations(): void {
    if (!runtime.animationsRunning.value) {
        animations.forEach((animation) => {
            if (animation.playState === 'running') {
                animation.pause();
            }
        });

        return;
    }

    if (started) {
        animations.forEach((animation) => {
            if (animation.playState === 'paused') {
                animation.play();
            }
        });

        return;
    }

    started = true;

    for (const item of current.value.animations) {
        const element = layerElements.get(item.layer);

        if (element === undefined || typeof element.animate !== 'function') {
            continue;
        }

        const { keyframes, options } = effectToAnimation(item.effect);

        try {
            animations.push(element.animate(keyframes, options));
        } catch {
            // A browser that refuses these keyframes leaves the picture still.
        }
    }
}

watch(
    () => runtime.visits.value,
    () => {
        cancelAnimations();
        syncAnimations();
    },
    { flush: 'post' },
);
watch(() => runtime.animationsRunning.value, syncAnimations, { flush: 'post' });
watch(
    () => props.pauseSignal,
    () => runtime.setAnimationsPaused(true),
);

// --------------------------------------------------------- full screen --

/** `native`: the Fullscreen API holds the frame. `expanded`: the frame fills the page (no API, or it refused). */
const full = ref<'native' | 'expanded' | null>(null);
/** A phone held upright: the slide is small, so the tools say how to make it bigger. */
const narrowPortrait = ref(isNarrowPortrait());
let locked = false;

function releaseOrientation(): void {
    if (locked) {
        locked = false;
        unlockOrientation();
    }
}

function onFullscreenChange(): void {
    if (document.fullscreenElement === frame.value && frame.value !== null) {
        full.value = 'native';
    } else if (full.value === 'native') {
        full.value = null;
        releaseOrientation();
    }
}

async function toggleFull(): Promise<void> {
    const element = frame.value;

    if (full.value === 'native') {
        await document.exitFullscreen?.().catch(() => undefined);
        full.value = null;
        releaseOrientation();

        return;
    }

    if (full.value === 'expanded' || element === null) {
        full.value = null;

        return;
    }

    if (typeof element.requestFullscreen === 'function') {
        try {
            await element.requestFullscreen();
            full.value = 'native';
            // A slide is made for a wide screen: ask for one, and carry on whatever the answer.
            void lockLandscape().then((done) => {
                locked = done;

                if (done && full.value !== 'native') {
                    releaseOrientation();
                }
            });

            return;
        } catch {
            // The browser refused (an iframe without permission, for example): fill the page instead.
        }
    }

    full.value = 'expanded';
}

function onKeydown(event: KeyboardEvent): void {
    if (event.key !== 'Escape') {
        return;
    }

    if (asking.value) {
        event.stopPropagation();
        refuse();
    } else if (full.value === 'expanded') {
        event.stopPropagation();
        full.value = null;
    }
}

// --------------------------------------------------------- look-ahead --

const saveData = browserSceneEnvironment.saveData();

/** The pictures of the slides one tap away (never under Save-Data), except those already on this slide. */
const ahead = computed<string[]>(() => {
    if (saveData) {
        return [];
    }

    const shown = new Set<string>([urlOf(current.value.base), ...current.value.layers.map((l) => urlOf(l.media))]);
    const found = new Set<string>();

    for (const index of runtime.reachable.value.slice(0, AHEAD_SLIDES)) {
        const slide = scene.value.slides[index];

        if (slide !== undefined) {
            [slide.base, ...slide.layers.map((layer) => layer.media)].forEach((picture) => {
                const url = urlOf(picture);

                if (url !== '' && !shown.has(url)) {
                    found.add(url);
                }
            });
        }
    }

    return [...found].slice(0, AHEAD_PICTURES);
});

let stopViewport: (() => void) | null = null;

onMounted(() => {
    checkCached();
    document.addEventListener('fullscreenchange', onFullscreenChange);
    stopViewport = onViewportChange(() => {
        narrowPortrait.value = isNarrowPortrait();
    });
    syncAnimations();
});

onBeforeUnmount(() => {
    stopWaiting();
    document.removeEventListener('fullscreenchange', onFullscreenChange);
    stopViewport?.();
    cancelAnimations();
    releaseOrientation();

    if (frame.value !== null && document.fullscreenElement === frame.value) {
        void document.exitFullscreen?.().catch(() => undefined);
    }
});
</script>

<template>
    <figure
        ref="frame"
        class="scene"
        :class="{ 'scene--full': full !== null, 'scene--expanded': full === 'expanded' }"
        data-testid="scene-slide"
        :data-scene-slide="current.key"
        :data-full="full ?? undefined"
        @keydown="onKeydown"
    >
        <div
            :key="runtime.visits.value"
            ref="stage"
            class="scene__stage"
            :class="{ 'scene__stage--through': clickThrough }"
            role="group"
            tabindex="-1"
            :aria-label="current.alt || undefined"
            :style="stageStyle"
            :data-picture="picture"
            data-testid="scene-stage"
            @click="onStageClick"
        >
            <img
                :key="retry"
                ref="baseImage"
                class="scene__base"
                :src="baseSource"
                alt=""
                decoding="async"
                draggable="false"
                data-testid="scene-base"
                @load="settlePicture($event, 'loaded')"
                @error="settlePicture($event, 'failed')"
            />
            <img
                v-for="layer in current.layers"
                v-show="runtime.visible.value.has(layer.key)"
                :key="layer.key"
                :ref="(element) => setLayer(layer.key, element)"
                class="scene__layer"
                :src="urlOf(layer.media)"
                alt=""
                decoding="async"
                draggable="false"
                :style="place(layer)"
                :data-layer="layer.key"
            />
            <!-- A busy status region: seen by everyone, announced by no one (the slide's position is announced as before). -->
            <div
                v-if="loading"
                class="scene__loading"
                role="status"
                aria-busy="true"
                :lang="locale"
                data-testid="scene-loading"
            >
                <span class="scene__loading-bar" aria-hidden="true"></span>
                <p class="scene__loading-text">{{ t('slides.scene.loading') }}</p>
            </div>
            <!--
                A lost base picture (an error, or no answer for SCENE_PICTURE_STALL_MS): a calm sentence and a way to ask
                again. It covers the stage and sits above the tap areas, so a finger reaches the button (a finger does
                nothing on the areas meanwhile, see `activate`), and it comes before them in the document, so the keyboard
                reaches "Try again" first. The tap areas are inert meanwhile (below): the note is opaque, so a button
                under it would take focus with its ring hidden. The live region below says it once, politely.
            -->
            <div v-if="picture === 'failed'" class="scene__failed" :lang="locale" data-testid="scene-failed">
                <p class="scene__failed-text">{{ t('slides.scene.failed') }}</p>
                <button
                    type="button"
                    class="slide-button slide-button--main"
                    data-testid="scene-retry"
                    @click="retryPicture"
                >
                    {{ t('slides.scene.retry') }}
                </button>
            </div>
            <button
                v-for="spot in hotspots"
                :key="spot.key"
                type="button"
                class="scene__hotspot"
                :class="{ 'scene__hotspot--background': isBackground(spot) }"
                :style="spotStyle(spot)"
                :aria-label="spot.label || t('slides.scene.hotspotFallback')"
                :inert="picture === 'failed' ? true : undefined"
                :data-hotspot="spot.key"
                @click="onSpotClick($event, spot.key)"
            ></button>
        </div>

        <p class="sr-only" role="status" aria-live="polite" aria-atomic="true" :lang="locale" data-testid="scene-live">
            <span v-for="(part, index) in live" :key="index" :lang="part.lang">{{ part.text }}</span>
        </p>

        <div
            class="scene__tools"
            role="group"
            :aria-label="t('slides.scene.controls')"
            :lang="locale"
            data-testid="scene-tools"
        >
            <button
                type="button"
                class="slide-button slide-button--switch"
                :aria-pressed="runtime.animationsPaused.value ? 'true' : 'false'"
                data-testid="scene-animations-toggle"
                @click="runtime.toggleAnimations()"
            >
                {{ t('slides.scene.animationsPause') }}
            </button>
            <button type="button" class="slide-button" data-testid="scene-fullscreen" @click="toggleFull">
                {{ full === null ? t('slides.scene.fullscreenEnter') : t('slides.scene.fullscreenExit') }}
            </button>
            <template v-if="canContinue">
                <button
                    v-if="!asking"
                    ref="continueButton"
                    type="button"
                    class="slide-button slide-button--main"
                    data-testid="slide-continue"
                    @click="ask"
                >
                    <span>{{ t('slides.controls.continue') }}</span>
                    <svg aria-hidden="true" focusable="false" viewBox="0 0 24 24"><path d="m9 5 7 7-7 7" /></svg>
                </button>
                <div
                    v-else
                    class="scene__leave"
                    role="group"
                    :aria-label="t('slides.scene.leave.question')"
                    data-testid="scene-leave"
                >
                    <p class="scene__leave-question">{{ t('slides.scene.leave.question') }}</p>
                    <button
                        ref="refuseButton"
                        type="button"
                        class="slide-button"
                        data-testid="scene-leave-no"
                        @click="refuse"
                    >
                        {{ t('slides.scene.leave.no') }}
                    </button>
                    <button
                        type="button"
                        class="slide-button slide-button--main"
                        data-testid="scene-leave-yes"
                        @click="leave"
                    >
                        {{ t('slides.scene.leave.yes') }}
                    </button>
                </div>
            </template>
            <p v-if="runtime.total.value > 1" class="slide-counter" data-testid="scene-position">{{ position }}</p>
            <p v-if="narrowPortrait" class="scene__hint" data-testid="scene-rotate-hint">
                {{ t('slides.scene.rotateHint') }}
            </p>
        </div>

        <p v-if="endedHere" class="scene__notice" role="status" :lang="locale" data-testid="scene-ended-here">
            {{ t('slides.scene.endedHere') }}
        </p>

        <details v-if="current.alt" class="slide-description">
            <summary :lang="locale">{{ t('slides.controls.description') }}</summary>
            <p class="slide-text">{{ current.alt }}</p>
        </details>

        <img
            v-for="url in ahead"
            :key="url"
            class="slide-lookahead"
            :src="url"
            alt=""
            loading="eager"
            hidden
            aria-hidden="true"
        />
    </figure>
</template>
