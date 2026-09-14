<script setup lang="ts">
import '@css/home/testimonials.css';

import { useI18n } from 'vue-i18n';

import AppIcon from '@/components/ui/AppIcon.vue';
import { STORIES } from '@/content/home';
import { vReveal } from '@/directives/reveal';

const { t } = useI18n();
</script>

<template>
    <section id="stories" class="section section--muted">
        <div class="container">
            <div v-reveal class="stories-head reveal">
                <i18n-t keypath="home.stories.title" tag="h2" scope="global">
                    <template #highlight>
                        <span>{{ t('home.stories.titleHighlight') }}</span>
                    </template>
                </i18n-t>
                <p class="stories-head__lede">{{ t('home.stories.lede') }}</p>
            </div>

            <div class="stories">
                <article v-for="(story, index) in STORIES" :key="story" v-reveal="index * 90" class="story reveal">
                    <span class="story__badge">{{ t(`home.stories.items.${story}.badge`) }}</span>
                    <span class="story__quote" aria-hidden="true">&rdquo;</span>
                    <span class="story__name">{{ t(`home.stories.items.${story}.quote`) }}</span>
                    <span class="story__meta">{{ t(`home.stories.items.${story}.meta`) }}</span>
                </article>
            </div>

            <div v-reveal class="sec-foot reveal">
                <a class="btn btn--ghost" href="#download"
                    >{{ t('home.stories.cta') }} <AppIcon name="arrow-right"
                /></a>
            </div>
        </div>
    </section>
</template>
