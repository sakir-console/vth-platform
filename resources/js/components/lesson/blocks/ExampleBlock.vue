<script setup lang="ts">
/** A worked example: the problem, its solution steps and the answer. */
import { useId } from 'vue';
import { useI18n } from 'vue-i18n';

import type { DeliveredBlock } from '@/api/library';

defineProps<{ block: Extract<DeliveredBlock, { type: 'example' }> }>();

const { t, locale } = useI18n();
const labelId = useId();
</script>

<template>
    <section class="lesson-example" :aria-labelledby="labelId">
        <p :id="labelId" class="lesson-example__label" :lang="locale">{{ t('lessons.blocks.example') }}</p>
        <p class="lesson-text lesson-example__problem">{{ block.problem }}</p>
        <template v-if="block.steps.length">
            <p class="lesson-example__subhead" :lang="locale">{{ t('lessons.blocks.solution') }}</p>
            <ol class="lesson-steps">
                <li v-for="(step, index) in block.steps" :key="index" class="lesson-text">{{ step }}</li>
            </ol>
        </template>
        <p v-if="block.answer" class="lesson-text lesson-example__answer">
            <strong :lang="locale">{{ t('lessons.blocks.answer') }}:</strong> {{ block.answer }}
        </p>
    </section>
</template>
