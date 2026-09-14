<script setup lang="ts">
/** Single-open FAQ accordion. Collapsed answers are inert, so they are not read or focusable. */
import '@css/home/faq.css';

import { ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';

import AppIcon from '@/components/ui/AppIcon.vue';
import { FAQ_ITEMS } from '@/content/home';
import { vReveal } from '@/directives/reveal';

const { t } = useI18n();

const baseId = useId();
const openItem = ref<string | null>(FAQ_ITEMS[0]);

function toggle(item: string): void {
    openItem.value = openItem.value === item ? null : item;
}
</script>

<template>
    <section id="faq" class="section">
        <div class="container faq__grid">
            <div v-reveal class="faq__aside reveal">
                <span class="eyebrow">{{ t('home.faq.eyebrow') }}</span>
                <i18n-t keypath="home.faq.title" tag="h2" scope="global">
                    <template #highlight>
                        <span>{{ t('home.faq.titleHighlight') }}</span>
                    </template>
                    <template #lineBreak><br /></template>
                </i18n-t>
                <p>{{ t('home.faq.lede') }}</p>
                <div class="faq__call">
                    <span class="icon-tile tone-brand"><AppIcon name="headset" /></span>
                    <div>
                        <b>{{ t('home.faq.call') }}</b>
                        <span>{{ t('home.faq.hours') }}</span>
                    </div>
                </div>
            </div>

            <div v-reveal="120" class="acc reveal">
                <div v-for="item in FAQ_ITEMS" :key="item" class="acc__item" :class="{ 'is-open': openItem === item }">
                    <button
                        :id="`${baseId}-q-${item}`"
                        type="button"
                        class="acc__btn"
                        :aria-expanded="openItem === item"
                        :aria-controls="`${baseId}-a-${item}`"
                        @click="toggle(item)"
                    >
                        {{ t(`home.faq.items.${item}.question`) }}
                        <span class="acc__icon"><AppIcon name="plus" /></span>
                    </button>
                    <div
                        :id="`${baseId}-a-${item}`"
                        class="acc__panel"
                        role="region"
                        :aria-labelledby="`${baseId}-q-${item}`"
                    >
                        <div class="acc__inner" :inert="openItem === item ? undefined : true">
                            <p>{{ t(`home.faq.items.${item}.answer`) }}</p>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <div v-reveal class="container sec-foot reveal">
            <a class="link-arrow" href="#download">{{ t('home.faq.cta') }} <AppIcon name="arrow-right" /></a>
        </div>
    </section>
</template>
