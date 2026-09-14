<script setup lang="ts">
import '@css/home/demo.css';

import { computed, onBeforeUnmount, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';

import AppIcon from '@/components/ui/AppIcon.vue';
import { prefersReducedMotion } from '@/composables/useReducedMotion';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { DEMO_FACTS, DEMO_QUESTIONS, DEMO_TIMER, DEMO_TIMINGS, OPTION_KEYS, type OptionKey } from '@/content/home';
import { vReveal } from '@/directives/reveal';

const { t } = useI18n();
const { formatNumber, formatInteger, formatDigits } = useLocaleFormat();

const index = ref(0);
const chosen = ref<OptionKey | null>(null);
const answerShown = ref(false);
const explanationShown = ref(false);
const seconds = ref<number>(DEMO_TIMER.start);

let cycleTimer: number | undefined;
let countdown: number | undefined;
let reducedMotion = false;

const question = computed(() => DEMO_QUESTIONS[index.value] ?? DEMO_QUESTIONS[0]!);
const progress = computed(() => `${((index.value + 1) / DEMO_QUESTIONS.length) * 100}%`);

const timerText = computed(() => {
    const pad = (value: number) => String(value).padStart(2, '0');

    return formatDigits(`${pad(Math.floor(seconds.value / 60))}:${pad(seconds.value % 60)}`);
});

function schedule(callback: () => void, delay: number): void {
    window.clearTimeout(cycleTimer);
    cycleTimer = window.setTimeout(callback, delay);
}

/** Show a question; unless motion is reduced, autoplay reveals the answer and advances. */
function present(): void {
    chosen.value = null;
    answerShown.value = false;
    explanationShown.value = false;

    if (reducedMotion) {
        explanationShown.value = true;

        return;
    }

    schedule(() => {
        answerShown.value = true;
        explanationShown.value = true;
        schedule(advance, DEMO_TIMINGS.advance);
    }, DEMO_TIMINGS.reveal);
}

function advance(): void {
    index.value = (index.value + 1) % DEMO_QUESTIONS.length;
    present();
}

/** Clicking an option stops autoplay, grades it and explains. */
function choose(option: OptionKey): void {
    window.clearTimeout(cycleTimer);
    chosen.value = option;
    answerShown.value = true;
    explanationShown.value = true;

    if (!reducedMotion) {
        schedule(advance, DEMO_TIMINGS.afterAnswer);
    }
}

function optionClass(option: OptionKey): Record<string, boolean> {
    if (!answerShown.value) {
        return {};
    }

    return {
        'is-correct': option === question.value.answer,
        'is-wrong': chosen.value === option && option !== question.value.answer,
    };
}

onMounted(() => {
    reducedMotion = prefersReducedMotion();
    present();

    if (!reducedMotion) {
        countdown = window.setInterval(() => {
            seconds.value = seconds.value > 0 ? seconds.value - 1 : DEMO_TIMER.loop;
        }, 1000);
    }
});

onBeforeUnmount(() => {
    window.clearTimeout(cycleTimer);
    window.clearInterval(countdown);
});

defineExpose({ choose, index });
</script>

<template>
    <section id="demo" class="section section--ink demo">
        <div class="container demo__grid">
            <div v-reveal class="demo__copy reveal">
                <span class="eyebrow eyebrow--onink">{{ t('home.demo.eyebrow') }}</span>
                <i18n-t keypath="home.demo.title" tag="h2" scope="global">
                    <template #line2>
                        <span class="line2">{{ t('home.demo.titleLine2') }}</span>
                    </template>
                </i18n-t>
                <p>{{ t('home.demo.text') }}</p>

                <div class="demo__facts">
                    <div v-for="fact in DEMO_FACTS" :key="fact.key" class="demo__fact">
                        <b>{{ formatNumber(fact.value) }}</b
                        ><span>{{ t(`home.demo.facts.${fact.key}`) }}</span>
                    </div>
                </div>

                <div class="demo__actions">
                    <a class="btn btn--accent btn--lg" href="#download"
                        ><AppIcon name="download" /> {{ t('home.demo.download') }}</a
                    >
                    <a class="link-arrow" href="#how">{{ t('home.demo.howItWorks') }} <AppIcon name="arrow-right" /></a>
                </div>
            </div>

            <div v-reveal="120" class="exam reveal" role="group" :aria-label="t('home.demo.exam.label')">
                <div class="exam__bar">
                    <span class="exam__timer"
                        ><AppIcon name="clock" /> <span data-testid="exam-timer">{{ timerText }}</span></span
                    >
                    <span class="exam__count">{{
                        t('home.demo.exam.count', {
                            current: formatInteger(index + 1, 2),
                            total: formatInteger(DEMO_QUESTIONS.length, 2),
                        })
                    }}</span>
                </div>
                <div class="exam__progress"><i :style="{ width: progress }"></i></div>
                <div class="exam__body">
                    <p class="exam__subject">{{ t(`home.demo.questions.${question.key}.subject`) }}</p>
                    <p class="exam__q">{{ t(`home.demo.questions.${question.key}.question`) }}</p>
                    <div class="exam__opts">
                        <button
                            v-for="option in OPTION_KEYS"
                            :key="`${question.key}-${option}`"
                            class="opt"
                            :class="optionClass(option)"
                            type="button"
                            :data-option="option"
                            @click="choose(option)"
                        >
                            <span class="opt__key">{{ t(`home.demo.exam.optionKeys.${option}`) }}</span
                            ><span>{{ t(`home.demo.questions.${question.key}.options.${option}`) }}</span>
                        </button>
                    </div>
                    <p v-if="explanationShown" :key="question.key" class="exam__why">
                        <b class="exam__why-label">{{ t('home.demo.exam.why') }}</b>
                        {{ t(`home.demo.questions.${question.key}.why`) }}
                    </p>
                </div>
                <div class="exam__foot">
                    <span>{{ t('home.demo.exam.footer') }}</span>
                    <span class="exam__dots">
                        <i v-for="(item, dot) in DEMO_QUESTIONS" :key="item.key" :class="{ on: dot <= index }"></i>
                    </span>
                </div>
            </div>
        </div>
    </section>
</template>
