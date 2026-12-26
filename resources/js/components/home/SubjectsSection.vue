<script setup lang="ts">
import '@css/home/subjects.css';

import { useI18n } from 'vue-i18n';

import AppIcon from '@/components/ui/AppIcon.vue';
import ComingSoonLink from '@/components/ui/ComingSoonLink.vue';
import SectionHeading from '@/components/ui/SectionHeading.vue';
import { SUBJECT_CARDS } from '@/content/home';
import { vReveal } from '@/directives/reveal';

const { t } = useI18n();
</script>

<template>
    <section id="categories" class="section section--alt">
        <div class="container">
            <SectionHeading
                eyebrow="home.subjects.eyebrow"
                eyebrow-class="eyebrow--accent eyebrow--emoji"
                title="home.subjects.title"
                highlight="home.subjects.titleHighlight"
                lede="home.subjects.lede"
            />

            <div class="cats" style="display: flex; justify-content: center; flex-wrap: wrap; gap: 20px;">
                <!-- Subject pages do not exist yet. -->
                <ComingSoonLink
                    v-for="(card, index) in SUBJECT_CARDS"
                    :key="card.key"
                    v-reveal="index * 60"
                    class="cat reveal"
                    :class="`cat--${card.variant}`"
                    :style="{ width: '240px', minWidth: '240px' }"
                >
                    <span class="cat__icon"><AppIcon :name="card.icon" /></span>
                    <span class="cat__name">{{ t(`home.subjects.cards.${card.key}.name`) }}</span>
                    <span class="cat__sub">{{ t(`home.subjects.cards.${card.key}.book`) }}</span>
                    <span class="cat__badge"
                        ><AppIcon name="target" /> {{ t(`home.subjects.cards.${card.key}.focus`) }}</span
                    >
                </ComingSoonLink>
            </div>
        </div>
    </section>
</template>
