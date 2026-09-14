<script setup lang="ts">
import '@css/home/impact.css';

import { useI18n } from 'vue-i18n';

import AppIcon from '@/components/ui/AppIcon.vue';
import ResponsiveImage from '@/components/ui/ResponsiveImage.vue';
import SectionHeading from '@/components/ui/SectionHeading.vue';
import { IMPACT_CARDS } from '@/content/home';
import { vReveal } from '@/directives/reveal';

const { t } = useI18n();
</script>

<template>
    <section id="mentors" class="section">
        <div class="container">
            <SectionHeading
                eyebrow="home.impact.eyebrow"
                title="home.impact.title"
                highlight="home.impact.titleHighlight"
                lede="home.impact.lede"
            />

            <div class="mentors">
                <article
                    v-for="(card, index) in IMPACT_CARDS"
                    :key="card.key"
                    v-reveal="index * 90"
                    class="mentor reveal"
                >
                    <div class="mentor__photo">
                        <ResponsiveImage
                            :image="card.image"
                            :alt="t(`home.impact.cards.${card.key}.imageAlt`)"
                            sizes="(max-width: 1024px) 50vw, 25vw"
                        />
                    </div>
                    <h4 class="mentor__name">{{ t(`home.impact.cards.${card.key}.title`) }}</h4>
                    <p class="mentor__role">{{ t(`home.impact.cards.${card.key}.text`) }}</p>
                    <span class="mentor__tag">{{ t(`home.impact.cards.${card.key}.tag`) }}</span>
                </article>
            </div>

            <div v-reveal class="sec-foot reveal">
                <a class="btn btn--ghost" href="#download">{{ t('home.impact.cta') }} <AppIcon name="arrow-right" /></a>
            </div>
        </div>
    </section>
</template>
