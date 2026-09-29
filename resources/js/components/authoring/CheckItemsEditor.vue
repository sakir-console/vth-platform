<script setup lang="ts">
/**
 * The pairs of a "match the pairs" question (3–4, each a left text, its
 * right text and an optional feedback the child sees only in the end-of-run
 * review) or the items of a "put in order" question (3–5, written in their
 * correct order and moved with Move up / Move down, never dragged). Every
 * change is announced (D-191).
 */
import { computed, nextTick, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';

import type { Locale } from '@/api/contentTypes';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

import { type CheckDraft, emptyItem, ITEM_LIMITS, move } from './draft';
import TextField from './fields/TextField.vue';

const props = withDefaults(defineProps<{ question: CheckDraft; path: string; errors?: Record<string, string> }>(), {
    errors: () => ({}),
});

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();
const addId = useId();
const announcement = ref('');

const match = computed(() => props.question.type === 'match');
const limits = computed(() => (match.value ? ITEM_LIMITS.match : ITEM_LIMITS.order));
const languages = computed<Locale[]>(() => (props.question.en !== null ? ['bn', 'en'] : ['bn']));
const itemPath = (index: number) => `${props.path}.items.${index}`;
const entryName = (index: number) =>
    t(match.value ? 'authoring.checks.items.pair' : 'authoring.checks.items.item', {
        position: formatInteger(index + 1),
    });

function announce(message: string): void {
    announcement.value = '';
    void nextTick(() => {
        announcement.value = message;
    });
}

function add(): void {
    props.question.items.push(emptyItem());
    const index = props.question.items.length - 1;
    announce(t('authoring.checks.items.added', { name: entryName(index) }));
    void nextTick(() =>
        document
            .querySelector<HTMLElement>(
                `[data-path="${itemPath(index)}"] input, [data-path="${itemPath(index)}"] textarea`,
            )
            ?.focus(),
    );
}

function remove(index: number): void {
    const name = entryName(index);
    props.question.items.splice(index, 1);
    announce(t('authoring.checks.items.removed', { name }));
    void nextTick(() => document.getElementById(addId)?.focus());
}

function shift(index: number, delta: -1 | 1): void {
    const target = move(props.question.items, index, delta);

    if (target === null) {
        return;
    }

    announce(
        t('authoring.checks.items.moved', {
            position: formatInteger(target + 1),
            total: formatInteger(props.question.items.length),
        }),
    );
    // Keep focus on the same button of the moved item, or on its other move button at an end.
    void nextTick(() => {
        const row = document.querySelector<HTMLElement>(`[data-path="${itemPath(target)}"]`);
        const own = row?.querySelector<HTMLButtonElement>(`[data-move="${delta}"]`);
        const other = row?.querySelector<HTMLButtonElement>(`[data-move="${-delta}"]`);
        (own && !own.disabled ? own : other)?.focus();
    });
}

function rowErrors(index: number): string[] {
    return ['', '.id', '.translations', '.translations.bn', '.translations.en']
        .map((suffix) => props.errors[`${itemPath(index)}${suffix}`])
        .filter((message): message is string => typeof message === 'string' && message !== '');
}
</script>

<template>
    <fieldset class="authoring-check__entries" :data-path="`${path}.items`">
        <legend class="authoring-check__entries-legend">
            {{ match ? t('authoring.checks.items.pairsTitle') : t('authoring.checks.items.orderTitle') }}
        </legend>
        <p class="p-field__hint">
            {{
                match
                    ? t('authoring.checks.items.pairsHint', {
                          min: formatInteger(limits.min),
                          max: formatInteger(limits.max),
                      })
                    : t('authoring.checks.items.orderHint', {
                          min: formatInteger(limits.min),
                          max: formatInteger(limits.max),
                      })
            }}
        </p>
        <p class="sr-only" aria-live="polite">{{ announcement }}</p>
        <p v-if="errors[`${path}.items`]" class="p-field__error">{{ errors[`${path}.items`] }}</p>

        <div
            v-for="(entry, index) in question.items"
            :key="entry.uid"
            class="authoring-check__entry"
            :class="{ 'is-invalid': rowErrors(index).length > 0 }"
            data-testid="check-item-row"
            :data-position="index + 1"
            :data-path="itemPath(index)"
        >
            <p class="authoring-check__entry-title">{{ entryName(index) }}</p>
            <ul v-if="rowErrors(index).length" class="authoring-block__errors">
                <li v-for="(message, n) in rowErrors(index)" :key="n" class="p-field__error">{{ message }}</li>
            </ul>
            <div class="authoring-check__langs">
                <fieldset
                    v-for="lang in languages"
                    :key="lang"
                    class="authoring-lang"
                    :data-path="`${itemPath(index)}.translations.${lang}`"
                >
                    <legend class="authoring-lang__legend">{{ t(`authoring.blocks.languages.${lang}`) }}</legend>
                    <TextField
                        v-model="entry[lang].text"
                        :label="match ? t('authoring.checks.items.left') : t('authoring.checks.items.text')"
                        :path="`${itemPath(index)}.translations.${lang}.text`"
                        :errors="errors"
                        :lang="lang"
                        :maxlength="80"
                    />
                    <template v-if="match">
                        <TextField
                            v-model="entry[lang].match_text"
                            :label="t('authoring.checks.items.right')"
                            :path="`${itemPath(index)}.translations.${lang}.match_text`"
                            :errors="errors"
                            :lang="lang"
                            :maxlength="80"
                        />
                        <TextField
                            v-model="entry[lang].feedback"
                            :label="t('authoring.checks.items.feedback')"
                            :hint="t('authoring.checks.items.feedbackHint')"
                            :path="`${itemPath(index)}.translations.${lang}.feedback`"
                            :errors="errors"
                            :lang="lang"
                            :maxlength="200"
                            optional
                            multiline
                        />
                    </template>
                </fieldset>
            </div>
            <div class="p-actions">
                <template v-if="!match">
                    <button
                        type="button"
                        class="btn btn--ghost btn--sm"
                        :disabled="index === 0"
                        data-move="-1"
                        :aria-label="t('authoring.checks.items.moveUpNamed', { name: entryName(index) })"
                        @click="shift(index, -1)"
                    >
                        {{ t('authoring.blocks.moveUp') }}
                    </button>
                    <button
                        type="button"
                        class="btn btn--ghost btn--sm"
                        :disabled="index === question.items.length - 1"
                        data-move="1"
                        :aria-label="t('authoring.checks.items.moveDownNamed', { name: entryName(index) })"
                        @click="shift(index, 1)"
                    >
                        {{ t('authoring.blocks.moveDown') }}
                    </button>
                </template>
                <button
                    v-if="question.items.length > limits.min"
                    type="button"
                    class="btn btn--ghost btn--sm"
                    :aria-label="t('authoring.checks.items.removeNamed', { name: entryName(index) })"
                    @click="remove(index)"
                >
                    {{ t('authoring.checks.items.remove') }}
                </button>
            </div>
        </div>

        <button
            :id="addId"
            type="button"
            class="btn btn--ghost btn--sm"
            :disabled="question.items.length >= limits.max"
            data-action="add-item"
            @click="add"
        >
            {{ match ? t('authoring.checks.items.addPair') : t('authoring.checks.items.addItem') }}
        </button>
    </fieldset>
</template>
