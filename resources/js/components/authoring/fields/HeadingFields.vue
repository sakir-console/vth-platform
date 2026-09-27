<script setup lang="ts">
/** The text of a heading block in one language (§5.6: at most 120 characters). */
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
        :label="t('authoring.fields.heading')"
        :path="`${path}.text`"
        :errors="errors"
        :lang="locale"
        :maxlength="120"
    />
</template>
