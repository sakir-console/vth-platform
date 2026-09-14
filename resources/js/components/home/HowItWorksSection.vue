<script setup lang="ts">
import '@css/home/how.css';

import { useI18n } from 'vue-i18n';

import AppIcon from '@/components/ui/AppIcon.vue';
import SectionHeading from '@/components/ui/SectionHeading.vue';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { HOW_STEPS } from '@/content/home';
import { vReveal } from '@/directives/reveal';

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();

const ARROWS = [1, 2, 3] as const;
</script>

<template>
    <section id="how" class="section">
        <div class="container">
            <SectionHeading
                eyebrow="home.how.eyebrow"
                eyebrow-class="eyebrow--emoji"
                title="home.how.title"
                highlight="home.how.titleHighlight"
                lede="home.how.lede"
            />

            <div class="steps">
                <article
                    v-for="(step, index) in HOW_STEPS"
                    :key="step.key"
                    v-reveal="index * 90"
                    class="step reveal"
                    :class="`step--${index + 1}`"
                >
                    <span class="step__num">{{ formatInteger(index + 1, 2) }}</span>
                    <span class="icon-tile icon-tile--xl" :class="`tone-${step.tone}`"
                        ><AppIcon :name="step.icon"
                    /></span>
                    <h4>{{ t(`home.how.steps.${step.key}.title`) }}</h4>
                    <p>{{ t(`home.how.steps.${step.key}.text`) }}</p>
                </article>

                <!-- Decorative dashed connectors, sitting in the gaps above the cards -->
                <svg
                    v-for="arrow in ARROWS"
                    :key="arrow"
                    class="step-arrow"
                    :class="`step-arrow--${arrow}`"
                    viewBox="0 0 160 46"
                    fill="none"
                    aria-hidden="true"
                >
                    <path
                        d="M6 36C36 10 96 4 140 19"
                        stroke="currentColor"
                        stroke-width="2.6"
                        stroke-linecap="round"
                        stroke-dasharray="6 7"
                    />
                    <path
                        d="M128 22.5 142.5 19 133 8.5"
                        stroke="currentColor"
                        stroke-width="2.6"
                        stroke-linecap="round"
                        stroke-linejoin="round"
                    />
                </svg>
            </div>
        </div>
    </section>
</template>
