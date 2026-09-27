<script setup lang="ts">
/**
 * The words of an image block in one language. An image that only decorates
 * has no alternative text (§5.6); every other image needs one.
 */
import { useI18n } from 'vue-i18n';

import type { Locale } from '@/api/contentTypes';

import type { DraftBody } from '../draft';
import TextField from './TextField.vue';

defineProps<{
    body: DraftBody;
    path: string;
    locale: Locale;
    errors: Record<string, string>;
    decorative?: boolean;
}>();

const { t } = useI18n();
</script>

<template>
    <TextField
        v-if="!decorative"
        v-model="body.alt"
        :label="t('authoring.fields.alt')"
        :hint="t('authoring.fields.altHint')"
        :path="`${path}.alt`"
        :errors="errors"
        :lang="locale"
        :maxlength="250"
        multiline
    />
    <p v-else class="p-note">{{ t('authoring.fields.decorativeNote') }}</p>
    <TextField
        v-model="body.caption"
        :label="t('authoring.fields.caption')"
        :path="`${path}.caption`"
        :errors="errors"
        :lang="locale"
        :maxlength="250"
        optional
    />
</template>
