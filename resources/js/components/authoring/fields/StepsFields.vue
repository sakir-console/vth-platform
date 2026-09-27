<script setup lang="ts">
/** The numbered steps of a steps block in one language (1 to 10 steps). */
import { useI18n } from 'vue-i18n';

import type { Locale } from '@/api/contentTypes';

import type { DraftBody } from '../draft';
import TextListField from './TextListField.vue';

defineProps<{ body: DraftBody; path: string; locale: Locale; errors: Record<string, string> }>();

const { t } = useI18n();
</script>

<template>
    <TextListField
        :items="body.items"
        :legend="t('authoring.fields.items')"
        :path="`${path}.items`"
        :errors="errors"
        :lang="locale"
    />
</template>
