<script setup lang="ts">
import '@css/home/features.css';

import { nextTick, onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';

import AppIcon from '@/components/ui/AppIcon.vue';
import SectionHeading from '@/components/ui/SectionHeading.vue';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { FEATURE_CARDS } from '@/content/home';
import { vReveal } from '@/directives/reveal';

const { t } = useI18n();
const { formatNumber } = useLocaleFormat();

const track = ref<HTMLElement | null>(null);
const pageCount = ref(1);
const activeIndex = ref(0);
const atStart = ref(true);
const atEnd = ref(false);

let scrollTimer: number | undefined;
let resizeTimer: number | undefined;

function cards(): HTMLElement[] {
    return track.value ? Array.from(track.value.querySelectorAll<HTMLElement>('.fcard')) : [];
}

/** One card plus one gap, measured so the CSS stays the source of truth. */
function step(): number {
    const [first, second] = cards();

    if (first === undefined) {
        return 0;
    }

    return second === undefined ? first.offsetWidth : second.offsetLeft - first.offsetLeft;
}

function measurePages(): number {
    const size = step();

    if (!size || track.value === null) {
        return 1;
    }

    const perView = Math.max(1, Math.round(track.value.clientWidth / size));

    return Math.max(1, cards().length - perView + 1);
}

function sync(): void {
    const element = track.value;

    if (element === null) {
        return;
    }

    const size = step();

    pageCount.value = measurePages();
    activeIndex.value = Math.min(size ? Math.round(element.scrollLeft / size) : 0, pageCount.value - 1);
    atStart.value = element.scrollLeft <= 2;
    atEnd.value = element.scrollLeft >= element.scrollWidth - element.clientWidth - 2;
}

function scrollByCards(direction: 1 | -1): void {
    if (track.value) {
        track.value.scrollLeft += direction * step();
    }
}

function goTo(index: number): void {
    if (track.value) {
        track.value.scrollLeft = index * step();
    }
}

function onScroll(): void {
    window.clearTimeout(scrollTimer);
    scrollTimer = window.setTimeout(sync, 80);
}

function onResize(): void {
    window.clearTimeout(resizeTimer);
    resizeTimer = window.setTimeout(sync, 160);
}

onMounted(async () => {
    await nextTick();
    sync();
    window.addEventListener('resize', onResize);
});

onBeforeUnmount(() => {
    window.clearTimeout(scrollTimer);
    window.clearTimeout(resizeTimer);
    window.removeEventListener('resize', onResize);
});
</script>

<template>
    <section id="features" class="section">
        <div class="container">
            <SectionHeading
                eyebrow="home.features.eyebrow"
                eyebrow-class="eyebrow--emoji"
                title="home.features.title"
                highlight="home.features.titleHighlight"
                lede="home.features.lede"
            />

            <div v-reveal class="fcar reveal">
                <div
                    id="fcarTrack"
                    ref="track"
                    class="fcar__track"
                    role="region"
                    tabindex="0"
                    :aria-label="t('home.features.carouselLabel')"
                    @scroll.passive="onScroll"
                >
                    <article
                        v-for="card in FEATURE_CARDS"
                        :key="card.key"
                        class="fcard"
                        :class="{ 'fcard--dark': card.dark }"
                    >
                        <div class="fcard__top">
                            <span class="fcard__icon" :class="card.dark ? 'fcard__icon--light' : `tone-${card.tone}`"
                                ><AppIcon :name="card.icon"
                            /></span>
                            <span class="fpill" :class="`fpill--${card.pill}`">{{
                                t(`home.features.cards.${card.key}.pill`)
                            }}</span>
                        </div>
                        <h4>{{ t(`home.features.cards.${card.key}.title`) }}</h4>
                        <span v-if="card.dark" class="fcard__label">{{
                            t(`home.features.cards.${card.key}.label`)
                        }}</span>
                        <p>{{ t(`home.features.cards.${card.key}.text`) }}</p>
                    </article>
                </div>

                <button
                    type="button"
                    class="fcar__nav fcar__nav--prev"
                    :class="{ 'is-off': atStart }"
                    aria-controls="fcarTrack"
                    :aria-label="t('home.features.previous')"
                    @click="scrollByCards(-1)"
                >
                    <AppIcon name="arrow-right" />
                </button>
                <button
                    type="button"
                    class="fcar__nav fcar__nav--next"
                    :class="{ 'is-off': atEnd }"
                    aria-controls="fcarTrack"
                    :aria-label="t('home.features.next')"
                    @click="scrollByCards(1)"
                >
                    <AppIcon name="arrow-right" />
                </button>
            </div>

            <div class="fcar__dots">
                <button
                    v-for="index in pageCount"
                    :key="index"
                    type="button"
                    :class="{ 'is-active': activeIndex === index - 1 }"
                    :aria-current="activeIndex === index - 1 ? 'true' : undefined"
                    aria-controls="fcarTrack"
                    :aria-label="t('home.features.dot', { number: formatNumber(index) })"
                    @click="goTo(index - 1)"
                ></button>
            </div>

            <div v-reveal class="sec-foot reveal">
                <a class="btn btn--brand" href="#download"
                    >{{ t('home.features.cta') }} <AppIcon name="arrow-right"
                /></a>
            </div>
        </div>
    </section>
</template>
