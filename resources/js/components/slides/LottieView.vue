<script setup lang="ts">
/**
 * One Lottie animation (D-188, D-197, §10.5). Its JSON is fetched through
 * `lottieData.ts` (200, application/json, at most 1 MiB, then parsed) and
 * drawn by lottie-web's light player with the SVG renderer from
 * `animationData` only, so lottie-web makes no request of its own. It never
 * plays by itself: the parent decides through `play`, and the optional toggle
 * ("ছবি চালু" / "বিরতি") asks the parent to change it. Starting one animation
 * stops every other on the page. The picture is labelled by its alt text;
 * when it cannot be shown, the alt text is shown as text instead.
 * `data-animation` is `loading` until lottie-web has drawn the still (or the
 * start) frame, then `still`, `playing`, `paused`, `ended` or `failed`.
 */
import '@css/panel/slides.css';

import { onBeforeUnmount, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';

import type { Locale } from '@/api/contentTypes';

import { type LottieAnimation, loadLottie } from './lottie';
import { claimLiveAnimation, fetchLottieData, releaseLiveAnimation } from './lottieData';
import { onReducedMotionChange } from './motion';

export type AnimationState = 'loading' | 'still' | 'playing' | 'paused' | 'ended' | 'failed';

const props = withDefaults(
    defineProps<{
        url: string;
        alt: string;
        lang?: Locale;
        loop?: boolean;
        stillFrame?: 'first' | 'last';
        play?: boolean;
        /** Shows the play/pause toggle (static deck, Studio, and the player's "ছবি চালু"). */
        controls?: boolean;
    }>(),
    { lang: undefined, loop: false, stillFrame: 'first', play: false, controls: false },
);
const emit = defineEmits<{ 'update:play': [play: boolean]; state: [state: AnimationState] }>();

const { t, locale } = useI18n();
const container = ref<HTMLElement | null>(null);
const state = ref<AnimationState>('loading');
let animation: LottieAnimation | null = null;
let disposed = false;
const cleanups: (() => void)[] = [];

watch(state, (value) => emit('state', value));

function stopByOther(): void {
    if (animation !== null && state.value === 'playing') {
        animation.pause();
        state.value = 'paused';
    }

    emit('update:play', false);
}

function stillFrameIndex(): number {
    return props.stillFrame === 'last' && animation !== null ? Math.max(0, animation.totalFrames - 1) : 0;
}

function fail(): void {
    releaseLiveAnimation(stopByOther);
    state.value = 'failed';

    if (props.play) {
        emit('update:play', false);
    }
}

function start(): void {
    if (animation === null) {
        return;
    }

    if (state.value === 'paused') {
        animation.play();
    } else {
        animation.goToAndPlay(0, true);
    }

    state.value = 'playing';
    claimLiveAnimation(stopByOther);
}

/** Brings the animation to what `play` asks for, once it is drawn. */
function apply(): void {
    if (animation === null || state.value === 'loading' || state.value === 'failed') {
        return;
    }

    if (props.play && state.value !== 'playing') {
        start();
    } else if (!props.play && state.value === 'playing') {
        animation.pause();
        state.value = 'paused';
        releaseLiveAnimation(stopByOther);
    }
}

function onLoaded(): void {
    if (animation === null || disposed) {
        return;
    }

    const svg = container.value?.querySelector('svg');
    svg?.setAttribute('aria-hidden', 'true');
    svg?.setAttribute('focusable', 'false');
    animation.goToAndStop(props.play ? 0 : stillFrameIndex(), true);
    state.value = 'still';
    apply();
}

function onComplete(): void {
    if (props.loop) {
        return;
    }

    state.value = 'ended';
    releaseLiveAnimation(stopByOther);
    emit('update:play', false);
}

async function load(): Promise<void> {
    try {
        const [data, player] = await Promise.all([fetchLottieData(props.url), loadLottie()]);

        if (disposed || container.value === null) {
            return;
        }

        animation = player.loadAnimation({
            container: container.value,
            renderer: 'svg',
            loop: props.loop,
            autoplay: false,
            animationData: data,
            rendererSettings: { progressiveLoad: false, hideOnTransparent: true },
        });
        animation.setSubframe(false);
        cleanups.push(
            animation.addEventListener('DOMLoaded', onLoaded),
            animation.addEventListener('data_failed', fail),
            animation.addEventListener('error', fail),
            animation.addEventListener('complete', onComplete),
        );
    } catch {
        if (!disposed) {
            fail();
        }
    }
}

watch(() => props.play, apply);

onMounted(() => {
    cleanups.push(
        onReducedMotionChange((reduce) => {
            // A playing animation goes to its still frame and waits for the child to press play (§10.8 rule 10).
            if (reduce && animation !== null && state.value === 'playing') {
                animation.goToAndStop(stillFrameIndex(), true);
                state.value = 'still';
                releaseLiveAnimation(stopByOther);
                emit('update:play', false);
            }
        }),
    );
    void load();
});

onBeforeUnmount(() => {
    disposed = true;
    releaseLiveAnimation(stopByOther);
    cleanups.splice(0).forEach((cleanup) => {
        cleanup();
    });
    animation?.destroy();
    animation = null;
});

function toggle(): void {
    emit('update:play', state.value !== 'playing');
}
</script>

<template>
    <div class="slide-anim" data-testid="slide-lottie" :data-animation="state">
        <div
            v-show="state !== 'failed'"
            ref="container"
            class="slide-anim__canvas"
            role="img"
            :aria-label="alt"
            :lang="lang"
        ></div>
        <p v-if="state === 'loading'" class="slide-anim__status" :lang="locale">{{ t('slides.status.loading') }}</p>
        <div v-if="state === 'failed'" class="slide-anim__failed">
            <p class="slide-anim__status" :lang="locale">{{ t('slides.status.lottieFailed') }}</p>
            <p class="slide-text" :lang="lang">{{ alt }}</p>
        </div>
        <button
            v-if="controls && state !== 'loading' && state !== 'failed'"
            type="button"
            class="slide-button slide-anim__toggle"
            :aria-pressed="state === 'playing' ? 'true' : 'false'"
            :lang="locale"
            @click="toggle"
        >
            {{ state === 'playing' ? t('slides.controls.pause') : t('slides.controls.playAnimation') }}
        </button>
    </div>
</template>
