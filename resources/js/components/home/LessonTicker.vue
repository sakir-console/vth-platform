<script setup lang="ts">
import '@css/home/ticker.css';

import { ref } from 'vue';
import { useI18n } from 'vue-i18n';

import AppIcon from '@/components/ui/AppIcon.vue';
import ComingSoonLink from '@/components/ui/ComingSoonLink.vue';
import { TICKER_ITEMS } from '@/content/home';

const { t } = useI18n();

const paused = ref(false);

/** The CSS loop translates the track by -50%, so the list is rendered twice. */
const COPIES = [0, 1] as const;
</script>

<template>
    <div id="circulars" class="ticker" :class="{ 'is-paused': paused }">
        <span class="ticker__label">
            <span class="dot-live"></span><AppIcon name="book" /> {{ t('home.ticker.label') }}
        </span>
        <div class="ticker__viewport">
            <div class="ticker__track">
                <template v-for="copy in COPIES" :key="copy">
                    <!-- The duplicate copy is hidden from assistive technology and the tab order. -->
                    <ComingSoonLink
                        v-for="item in TICKER_ITEMS"
                        :key="`${copy}-${item.key}`"
                        class="ticker__item"
                        :aria-hidden="copy === 1 ? 'true' : undefined"
                        :tabindex="copy === 1 ? -1 : 0"
                        ><span v-if="item.chip" class="chip">{{ t(`home.ticker.items.${item.key}.chip`) }}</span>
                        {{ t(`home.ticker.items.${item.key}.text`) }}</ComingSoonLink
                    >
                </template>
            </div>
        </div>
        <button
            id="tickerPause"
            type="button"
            class="ticker__pause"
            :aria-label="t('home.ticker.pause')"
            :aria-pressed="paused"
            @click="paused = !paused"
        >
            <AppIcon name="pause" class="ic-pause" />
            <AppIcon name="play" class="ic-play" />
        </button>
        <ComingSoonLink class="ticker__all">{{ t('home.ticker.all') }} <AppIcon name="arrow-right" /></ComingSoonLink>
    </div>
</template>
