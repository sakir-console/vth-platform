<script setup lang="ts">
/** Narration with its transcript, which is always available as text (§9.6). */
import { useI18n } from 'vue-i18n';

import type { DeliveredBlock } from '@/api/library';

defineProps<{ block: Extract<DeliveredBlock, { type: 'audio' }> }>();

const { t, locale } = useI18n();
</script>

<template>
    <div class="lesson-audio">
        <audio
            class="lesson-audio__player"
            controls
            preload="none"
            :src="block.media.url"
            :aria-label="t('lessons.blocks.audio')"
            :lang="locale"
        ></audio>
        <details class="lesson-audio__transcript">
            <summary :lang="locale">{{ t('lessons.blocks.transcript') }}</summary>
            <p class="lesson-text">{{ block.transcript }}</p>
        </details>
    </div>
</template>
