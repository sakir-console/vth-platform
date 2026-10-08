<script setup lang="ts">
/**
 * One screenshot of the guide: the phone capture at narrow widths when
 * there is one, otherwise the desktop capture, with its caption. A capture
 * narrower than the column keeps its own width instead of being enlarged. A
 * screenshot missing from the manifest renders nothing (the content spec
 * catches it).
 */
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

import { helpShot } from '@/help/shots';
import type { HelpShotBlock } from '@/help/types';
import type { AppLocale } from '@/i18n';

const props = defineProps<{
    block: HelpShotBlock;
    /** The language of the guide text and of the screenshot. */
    lang: AppLocale;
}>();

const { t, locale } = useI18n();

const shot = computed(() => helpShot(props.lang, props.block.id));

/** Interface words keep the interface language when the guide fell back to Bangla. */
const uiLang = computed(() => (locale.value === props.lang ? undefined : locale.value));
</script>

<template>
    <figure
        v-if="shot"
        class="help-shot"
        :class="{ 'help-shot--phone': shot.phone }"
        :style="{ '--help-shot-width': `${shot.width}px` }"
        :data-shot="block.id"
    >
        <picture class="help-shot__frame">
            <source
                v-if="shot.phone"
                media="(max-width: 600px)"
                :srcset="shot.phone.src"
                :width="shot.phone.width"
                :height="shot.phone.height"
            />
            <img
                :src="shot.src"
                :width="shot.width"
                :height="shot.height"
                :alt="block.alt"
                loading="lazy"
                decoding="async"
            />
        </picture>
        <figcaption class="help-shot__caption">
            <span
                ><span class="help-shot__label" :lang="uiLang">{{ t('help.shot.label') }}</span>
                {{ block.caption }}</span
            >
            <a class="help-shot__open" :href="shot.src" target="_blank" rel="noopener" :lang="uiLang"
                >{{ t('help.shot.open') }} <span class="sr-only">{{ t('help.shot.newTab') }}</span></a
            >
        </figcaption>
    </figure>
</template>
