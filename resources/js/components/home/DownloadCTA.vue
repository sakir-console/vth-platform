<script setup lang="ts">
import '@css/home/download.css';

import { useI18n } from 'vue-i18n';

import AppIcon from '@/components/ui/AppIcon.vue';
import StoreBadge from '@/components/ui/StoreBadge.vue';
import { PHONE_ROWS, STORE_BADGES } from '@/content/home';
import { vReveal } from '@/directives/reveal';

const { t } = useI18n();
</script>

<template>
    <section id="download" class="section section--alt">
        <div class="container">
            <div v-reveal class="dlwrap reveal">
                <div>
                    <span class="eyebrow eyebrow--onink">{{ t('home.download.eyebrow') }}</span>
                    <i18n-t keypath="home.download.title" tag="h2" scope="global">
                        <template #line2>
                            <span class="line2">{{ t('home.download.titleLine2') }}</span>
                        </template>
                    </i18n-t>
                    <p>{{ t('home.download.text') }}</p>

                    <div class="store-grid">
                        <StoreBadge v-for="badge in STORE_BADGES" :key="badge.key" :store="badge.key" />
                    </div>

                    <p class="dl-rating">
                        <AppIcon name="download" class="dl-rating__icon" /> {{ t('home.download.rating') }}
                    </p>
                </div>

                <div class="phone" aria-hidden="true">
                    <div class="phone__screen">
                        <div class="phone__notch"><i></i></div>
                        <div class="phone__body">
                            <div
                                v-for="row in PHONE_ROWS"
                                :key="row.key"
                                class="phone__row"
                                :class="{ accent: row.accent }"
                            >
                                <span class="icon-tile"><AppIcon :name="row.icon" /></span>
                                <div>
                                    <b>{{ t(`home.download.phone.${row.key}.title`) }}</b>
                                    <small>{{ t(`home.download.phone.${row.key}.text`) }}</small>
                                </div>
                            </div>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </section>
</template>
