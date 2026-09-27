<script setup lang="ts">
/** The text of a callout block in one language; its tone is a block setting. */
import { useI18n } from 'vue-i18n';

import type { Locale } from '@/api/contentTypes';

import type { DraftBody } from '../draft';
import TextField from './TextField.vue';

defineProps<{ body: DraftBody; path: string; locale: Locale; errors: Record<string, string> }>();

const { t } = useI18n();
</script>

<template>
    <TextField
        v-model="body.text"
        :label="t('authoring.fields.text')"
        :path="`${path}.text`"
        :errors="errors"
        :lang="locale"
        :maxlength="500"
        multiline
    />
</template>
