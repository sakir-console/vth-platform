<script setup lang="ts">
import '@css/home/packages.css';

import { useI18n } from 'vue-i18n';

import AppIcon from '@/components/ui/AppIcon.vue';
import ComingSoonLink from '@/components/ui/ComingSoonLink.vue';
import SectionHeading from '@/components/ui/SectionHeading.vue';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { PACKAGES } from '@/content/home';
import { vReveal } from '@/directives/reveal';

const { t } = useI18n();
const { formatNumber } = useLocaleFormat();

function price(amount: number): string {
    return t('home.packages.price', { amount: formatNumber(amount) });
}
</script>

<template>
    <section id="packages" class="section section--muted">
        <div class="container">
            <SectionHeading
                eyebrow="home.packages.eyebrow"
                eyebrow-class="eyebrow--accent"
                title="home.packages.title"
                highlight="home.packages.titleHighlight"
                highlight-class="grad-text--brand grad-text"
                lede="home.packages.lede"
            />

            <div class="packs scroll-rail">
                <article
                    v-for="(plan, index) in PACKAGES"
                    :key="plan.key"
                    v-reveal="index * 70"
                    class="pack reveal"
                    :class="{ 'pack--featured': plan.featured }"
                >
                    <span v-if="plan.featured" class="pack__ribbon">{{
                        t(`home.packages.plans.${plan.key}.ribbon`)
                    }}</span>
                    <div class="pack__top">
                        <span class="icon-tile" :class="`tone-${plan.tone}`"><AppIcon :name="plan.icon" /></span>
                        <span class="chip" :class="plan.chip ? `chip--${plan.chip}` : undefined">{{
                            t(`home.packages.plans.${plan.key}.chip`)
                        }}</span>
                    </div>
                    <h4>{{ t(`home.packages.plans.${plan.key}.title`) }}</h4>
                    <p class="pack__desc">{{ t(`home.packages.plans.${plan.key}.description`) }}</p>
                    <div class="pack__price">
                        <span v-if="plan.price.was !== undefined" class="pack__was"
                            ><span class="sr-only">{{ t('home.packages.previousPrice') }} </span
                            >{{ price(plan.price.was) }}</span
                        ><span class="pack__now" :class="{ 'pack__now--free': plan.price.now === 0 }"
                            ><span v-if="plan.price.was !== undefined" class="sr-only"
                                >{{ t('home.packages.currentPrice') }} </span
                            >{{
                                plan.price.onRequest
                                    ? t(`home.packages.plans.${plan.key}.price`)
                                    : price(plan.price.now ?? 0)
                            }}</span
                        >
                    </div>
                    <p class="pack__term">{{ t(`home.packages.plans.${plan.key}.term`) }}</p>
                    <ul class="pack__list">
                        <li v-for="feature in plan.features" :key="feature.key" :class="{ off: !feature.included }">
                            <AppIcon :name="feature.included ? 'check' : 'minus'" />
                            {{ t(`home.packages.plans.${plan.key}.features.${feature.key}`)
                            }}<span v-if="!feature.included" class="sr-only">
                                ({{ t('home.packages.notIncluded') }})</span
                            >
                        </li>
                    </ul>
                    <a
                        class="btn btn--block"
                        :class="plan.cta === 'accent' ? 'btn--accent' : 'btn--brand'"
                        :href="plan.href"
                        >{{ t(`home.packages.plans.${plan.key}.cta`) }}</a
                    >
                    <div class="pack__more">
                        <ComingSoonLink class="link-arrow"
                            >{{ t('home.packages.details') }} <AppIcon name="arrow-right"
                        /></ComingSoonLink>
                    </div>
                </article>
            </div>

            <div v-reveal class="sec-foot reveal">
                <a class="btn btn--ghost" href="#faq"
                    >{{ t('home.packages.pricingQuestion') }} <AppIcon name="arrow-right"
                /></a>
            </div>
        </div>
    </section>
</template>
