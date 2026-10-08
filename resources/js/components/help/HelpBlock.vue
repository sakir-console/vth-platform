<script setup lang="ts">
/**
 * One block of a guide section. Every string is rendered as text (never as
 * HTML); a block of an unknown type renders nothing.
 */
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

import type { HelpBlock } from '@/help/types';
import type { AppLocale } from '@/i18n';

import HelpShot from './HelpShot.vue';

const props = defineProps<{
    block: HelpBlock;
    /** The language of the guide text. */
    lang: AppLocale;
    /** Names a scrollable table for keyboard and screen-reader users (the section title). */
    label: string;
}>();

const { t, locale } = useI18n();

/** Interface words keep the interface language when the guide fell back to Bangla. */
const uiLang = computed(() => (locale.value === props.lang ? undefined : locale.value));
</script>

<template>
    <p v-if="block.type === 'p'" class="help-p">{{ block.text }}</p>

    <ol v-else-if="block.type === 'steps'" class="help-steps" role="list">
        <li v-for="(item, index) in block.items" :key="index">{{ item }}</li>
    </ol>

    <ul v-else-if="block.type === 'bullets'" class="help-bullets" role="list">
        <li v-for="(item, index) in block.items" :key="index">{{ item }}</li>
    </ul>

    <p v-else-if="block.type === 'note'" class="help-note">
        <strong class="help-note__label" :lang="uiLang">{{ t('help.note.label') }}</strong> {{ block.text }}
    </p>

    <HelpShot v-else-if="block.type === 'shot'" :block="block" :lang="lang" />

    <div v-else-if="block.type === 'table'" class="help-table" role="region" :aria-label="label" tabindex="0">
        <table>
            <thead>
                <tr>
                    <th v-for="(cell, index) in block.head" :key="index" scope="col">{{ cell }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="(row, rowIndex) in block.rows" :key="rowIndex">
                    <template v-for="(cell, cellIndex) in row" :key="cellIndex">
                        <th v-if="cellIndex === 0" scope="row">{{ cell }}</th>
                        <td v-else>{{ cell }}</td>
                    </template>
                </tr>
            </tbody>
        </table>
    </div>
</template>
