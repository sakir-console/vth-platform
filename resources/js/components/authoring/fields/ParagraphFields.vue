<script setup lang="ts">
/** The text of a paragraph block in one language, as plain or bold parts. */
import type { Locale } from '@/api/contentTypes';

import type { DraftBody } from '../draft';
import SpanEditor from '../SpanEditor.vue';

defineProps<{ body: DraftBody; path: string; locale: Locale; errors: Record<string, string> }>();
</script>

<template>
    <SpanEditor :spans="body.spans" :path="`${path}.spans`" :errors="errors" :lang="locale" />
</template>
