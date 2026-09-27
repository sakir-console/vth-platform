<script setup lang="ts">
/** A worked example in one language: the problem, optional solution steps and the answer. */
import { useI18n } from 'vue-i18n';

import type { Locale } from '@/api/contentTypes';

import type { DraftBody } from '../draft';
import TextField from './TextField.vue';
import TextListField from './TextListField.vue';

defineProps<{ body: DraftBody; path: string; locale: Locale; errors: Record<string, string> }>();

const { t } = useI18n();
</script>

<template>
    <TextField
        v-model="body.problem"
        :label="t('authoring.fields.problem')"
        :path="`${path}.problem`"
        :errors="errors"
        :lang="locale"
        :maxlength="500"
        multiline
    />
    <TextListField
        :items="body.steps"
        :legend="t('authoring.fields.solution')"
        :path="`${path}.steps`"
        :errors="errors"
        :lang="locale"
        optional
    />
    <TextField
        v-model="body.answer"
        :label="t('authoring.fields.answer')"
        :path="`${path}.answer`"
        :errors="errors"
        :lang="locale"
        :maxlength="300"
        optional
    />
</template>
