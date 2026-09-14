<script setup lang="ts">
import '@css/home/hero.css';

import { onBeforeUnmount, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';

import AppIcon from '@/components/ui/AppIcon.vue';
import ResponsiveImage from '@/components/ui/ResponsiveImage.vue';
import { prefersReducedMotion } from '@/composables/useReducedMotion';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { HERO_CHIPS, HERO_KICKER, STATS } from '@/content/home';

const { t } = useI18n();
const { formatNumber } = useLocaleFormat();

const COUNT_DURATION = 1500;

const statsElement = ref<HTMLElement | null>(null);
const values = reactive<Record<string, number>>(Object.fromEntries(STATS.map((stat) => [stat.key, 0])));

let observer: IntersectionObserver | null = null;
let frame = 0;

function showFinalValues(): void {
    for (const stat of STATS) {
        values[stat.key] = stat.target;
    }
}

/** Count up once, with easeOutCubic, like the approved design. */
function runCounters(): void {
    if (prefersReducedMotion()) {
        showFinalValues();

        return;
    }

    let start: number | null = null;

    const step = (now: number) => {
        start ??= now;
        const progress = Math.min((now - start) / COUNT_DURATION, 1);
        const eased = 1 - Math.pow(1 - progress, 3);

        for (const stat of STATS) {
            values[stat.key] = Number((stat.target * eased).toFixed(0));
        }

        frame = progress < 1 ? window.requestAnimationFrame(step) : 0;
    };

    frame = window.requestAnimationFrame(step);
}

onMounted(() => {
    if (!('IntersectionObserver' in window) || statsElement.value === null) {
        runCounters();

        return;
    }

    observer = new IntersectionObserver(
        (entries) => {
            if (entries.some((entry) => entry.isIntersecting)) {
                runCounters();
                observer?.disconnect();
                observer = null;
            }
        },
        { threshold: 0.4 },
    );

    observer.observe(statsElement.value);
});

onBeforeUnmount(() => {
    observer?.disconnect();

    if (frame !== 0) {
        window.cancelAnimationFrame(frame);
    }
});
</script>

<template>
    <section class="hero">
        <div class="hero__bg">
            <ResponsiveImage image="hero-student-app" :alt="t('home.hero.imageAlt')" sizes="100vw" priority />
        </div>

        <div class="container hero__inner">
            <div class="hero__copy">
                <p class="hero__kicker">
                    <span v-for="(item, index) in HERO_KICKER" :key="item"
                        ><i :class="`k${index + 1}`"></i>{{ t(`home.hero.kicker.${item}`) }}</span
                    >
                </p>

                <h1>
                    <span class="line1">{{ t('home.hero.titleLine1') }}</span>
                    <span class="line2">{{ t('home.hero.titleLine2') }}</span>
                </h1>

                <i18n-t keypath="home.hero.lede" tag="p" class="hero__lede" scope="global">
                    <template #cost>
                        <span class="mark">{{ t('home.hero.ledeCost') }}</span>
                    </template>
                </i18n-t>

                <div class="hero__cta">
                    <a class="btn btn--brand btn--lg" href="#demo"
                        ><AppIcon name="book" /> {{ t('home.hero.seeHow') }}</a
                    >
                    <a class="btn btn--accent btn--lg" href="#download"
                        ><AppIcon name="download" /> {{ t('home.hero.download') }}</a
                    >
                </div>

                <ul class="hero__chips">
                    <li v-for="chip in HERO_CHIPS" :key="chip"><i></i>{{ t(`home.hero.chips.${chip}`) }}</li>
                </ul>
            </div>

            <div id="stats" ref="statsElement" class="stats">
                <div v-for="stat in STATS" :key="stat.key" class="stat">
                    <span class="stat__icon"><AppIcon :name="stat.icon" /></span>
                    <!-- The animated number is hidden from assistive technology; the final value is announced instead. -->
                    <div class="stat__num" aria-hidden="true">
                        {{ t(`home.stats.${stat.key}.value`, { count: formatNumber(values[stat.key] ?? 0) }) }}
                    </div>
                    <span class="sr-only">{{
                        t(`home.stats.${stat.key}.value`, { count: formatNumber(stat.target) })
                    }}</span>
                    <div class="stat__label">{{ t(`home.stats.${stat.key}.label`) }}</div>
                </div>
            </div>
        </div>
    </section>
</template>
