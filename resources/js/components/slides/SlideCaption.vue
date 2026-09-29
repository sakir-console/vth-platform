<script setup lang="ts">
/**
 * The caption area: a narrated slide's whole transcript, shown for as long as
 * the slide is, whether its narration has not started, plays, is paused, has
 * ended or failed (D-187, §10.7), until the child hides captions.
 */
import type { Locale } from '@/api/contentTypes';

defineProps<{ text: string; lang: Locale }>();
</script>

<template>
    <div class="slide-caption" data-testid="slide-caption">
        <p class="slide-text" :lang="lang">{{ text }}</p>
    </div>
</template>
