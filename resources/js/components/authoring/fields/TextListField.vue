<script setup lang="ts">
/**
 * A list of short texts (the items of a steps block, the solution steps of an
 * example). Entries are added and removed with buttons, and each change is
 * announced.
 */
import { nextTick, ref } from 'vue';
import { useI18n } from 'vue-i18n';

import { useLocaleFormat } from '@/composables/useLocaleFormat';

import { type DraftItem, item } from '../draft';
import TextField from './TextField.vue';

const props = withDefaults(
    defineProps<{
        items: DraftItem[];
        legend: string;
        path: string;
        errors?: Record<string, string>;
        lang?: string;
        max?: number;
        maxlength?: number;
        optional?: boolean;
    }>(),
    { errors: () => ({}), lang: undefined, max: 10, maxlength: 300, optional: false },
);

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();
const announcement = ref('');

function announce(message: string): void {
    announcement.value = '';
    void nextTick(() => {
        announcement.value = message;
    });
}

function add(): void {
    const entry = item();
    props.items.push(entry);
    announce(t('authoring.fields.itemAdded', { position: formatInteger(props.items.length) }));
    void nextTick(() =>
        document.querySelector<HTMLElement>(`[data-path="${props.path}.${props.items.length - 1}"]`)?.focus(),
    );
}

function remove(index: number): void {
    props.items.splice(index, 1);
    announce(t('authoring.fields.itemRemoved', { position: formatInteger(index + 1) }));
}
</script>

<template>
    <fieldset class="authoring-list" :data-path="path">
        <legend class="authoring-list__legend">
            {{ legend }}<span v-if="optional" class="p-field__optional"> ({{ t('panel.common.optional') }})</span>
        </legend>
        <p class="sr-only" aria-live="polite">{{ announcement }}</p>
        <p v-if="errors[path]" class="p-field__error">{{ errors[path] }}</p>
        <div v-for="(entry, index) in items" :key="entry.uid" class="authoring-list__row">
            <TextField
                v-model="entry.text"
                :label="t('authoring.fields.item', { position: formatInteger(index + 1) })"
                :path="`${path}.${index}`"
                :errors="errors"
                :lang="lang"
                :maxlength="maxlength"
                multiline
            />
            <button
                type="button"
                class="btn btn--ghost btn--sm"
                :aria-label="t('authoring.fields.removeItemNamed', { position: formatInteger(index + 1) })"
                @click="remove(index)"
            >
                {{ t('authoring.fields.removeItem') }}
            </button>
        </div>
        <div class="p-actions">
            <button type="button" class="btn btn--ghost btn--sm" :disabled="items.length >= max" @click="add">
                {{ t('authoring.fields.addItem') }}
            </button>
        </div>
    </fieldset>
</template>
