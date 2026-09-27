<script setup lang="ts">
/**
 * The text of a paragraph as parts, each of which may be bold (the only
 * inline style, §5.6). Line breaks inside a part are kept. The text is always
 * plain: nothing the author types is ever treated as markup.
 */
import { nextTick, ref } from 'vue';
import { useI18n } from 'vue-i18n';

import { useLocaleFormat } from '@/composables/useLocaleFormat';

import { type DraftSpan, span } from './draft';
import TextField from './fields/TextField.vue';

const MAX_SPANS = 20;

const props = withDefaults(
    defineProps<{ spans: DraftSpan[]; path: string; errors?: Record<string, string>; lang?: string }>(),
    { errors: () => ({}), lang: undefined },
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
    props.spans.push(span());
    announce(t('authoring.fields.spanAdded', { position: formatInteger(props.spans.length) }));
    void nextTick(() =>
        document.querySelector<HTMLElement>(`[data-path="${props.path}.${props.spans.length - 1}.text"]`)?.focus(),
    );
}

function remove(index: number): void {
    props.spans.splice(index, 1);
    announce(t('authoring.fields.spanRemoved', { position: formatInteger(index + 1) }));
}
</script>

<template>
    <fieldset class="authoring-list" :data-path="path">
        <legend class="authoring-list__legend">{{ t('authoring.fields.spans') }}</legend>
        <p class="p-field__hint">{{ t('authoring.fields.spansHint') }}</p>
        <p class="sr-only" aria-live="polite">{{ announcement }}</p>
        <p v-if="errors[path]" class="p-field__error">{{ errors[path] }}</p>
        <div v-for="(entry, index) in spans" :key="entry.uid" class="authoring-list__row">
            <TextField
                v-model="entry.text"
                :label="t('authoring.fields.span', { position: formatInteger(index + 1) })"
                :path="`${path}.${index}.text`"
                :errors="errors"
                :lang="lang"
                :maxlength="1000"
                multiline
            />
            <div class="authoring-list__tools">
                <label class="p-check">
                    <input v-model="entry.strong" type="checkbox" :data-path="`${path}.${index}.strong`" />
                    <span>{{ t('authoring.fields.strong') }}</span>
                </label>
                <button
                    type="button"
                    class="btn btn--ghost btn--sm"
                    :aria-label="t('authoring.fields.removeSpanNamed', { position: formatInteger(index + 1) })"
                    @click="remove(index)"
                >
                    {{ t('authoring.fields.removeSpan') }}
                </button>
            </div>
        </div>
        <div class="p-actions">
            <button type="button" class="btn btn--ghost btn--sm" :disabled="spans.length >= MAX_SPANS" @click="add">
                {{ t('authoring.fields.addSpan') }}
            </button>
        </div>
    </fieldset>
</template>
