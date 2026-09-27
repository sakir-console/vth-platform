<script setup lang="ts">
/**
 * An audio block in one language: its recording and a transcript of
 * everything it says (§9.6). The recording belongs to the language, so an
 * English version has its own audio.
 */
import { useI18n } from 'vue-i18n';

import type { Locale } from '@/api/contentTypes';

import type { DraftBody } from '../draft';
import MediaChoice from './MediaChoice.vue';
import TextField from './TextField.vue';

defineProps<{ body: DraftBody; path: string; locale: Locale; errors: Record<string, string> }>();

const { t } = useI18n();
</script>

<template>
    <MediaChoice
        v-model="body.audio_media_id"
        kind="audio"
        :label="t('authoring.fields.audio')"
        :path="`${path}.audio_media_id`"
        :errors="errors"
    />
    <TextField
        v-model="body.transcript"
        :label="t('authoring.fields.transcript')"
        :hint="t('authoring.fields.transcriptHint')"
        :path="`${path}.transcript`"
        :errors="errors"
        :lang="locale"
        :maxlength="3000"
        multiline
    />
</template>
