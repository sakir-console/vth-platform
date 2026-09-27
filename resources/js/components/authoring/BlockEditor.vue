<script setup lang="ts">
/**
 * The blocks of one way of explaining. Each block is a fieldset named
 * "Block n of m: type", with its settings, its Bangla text and, once added,
 * its English text stacked below. Blocks are added from a type list, moved
 * with Move up / Move down buttons (never drag and drop) and removed after a
 * confirmation; every change is announced.
 */
import { type Component, nextTick, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';

import type { BlockType, Variant } from '@/api/contentTypes';
import ConfirmDialog from '@/components/panel/ConfirmDialog.vue';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

import { BLOCK_TYPES, CALLOUT_TONES, type DraftBlock, emptyBlock, emptyBody, move } from './draft';
import AudioFields from './fields/AudioFields.vue';
import CalloutFields from './fields/CalloutFields.vue';
import ExampleFields from './fields/ExampleFields.vue';
import HeadingFields from './fields/HeadingFields.vue';
import ImageFields from './fields/ImageFields.vue';
import MediaChoice from './fields/MediaChoice.vue';
import ParagraphFields from './fields/ParagraphFields.vue';
import StepsFields from './fields/StepsFields.vue';

const FIELDS: Record<BlockType, Component> = {
    heading: HeadingFields,
    paragraph: ParagraphFields,
    steps: StepsFields,
    example: ExampleFields,
    image: ImageFields,
    audio: AudioFields,
    callout: CalloutFields,
};

/** Paths of errors that belong to the block as a whole rather than to one field. */
const BLOCK_LEVEL = ['', '.id', '.type', '.settings', '.translations', '.translations.bn', '.translations.en'];

const props = withDefaults(
    defineProps<{ blocks: DraftBlock[]; variant: Variant; errors?: Record<string, string>; max?: number }>(),
    { errors: () => ({}), max: 40 },
);

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();
const addId = useId();
const announcement = ref('');
const newType = ref<BlockType>('paragraph');
const removing = ref<number | null>(null);

const pathOf = (index: number) => `variants.${props.variant}.${index}`;
const typeName = (block: DraftBlock) => t(`authoring.blocks.types.${block.type}`);

function announce(message: string): void {
    announcement.value = '';
    void nextTick(() => {
        announcement.value = message;
    });
}

function focusBlock(index: number): void {
    void nextTick(() => {
        const fieldset = document.querySelector<HTMLElement>(`[data-path="${pathOf(index)}"]`);
        fieldset?.querySelector<HTMLElement>('input, textarea, select, button')?.focus();
    });
}

function add(): void {
    const block = emptyBlock(newType.value);
    props.blocks.push(block);
    announce(
        t('authoring.blocks.added', {
            type: typeName(block),
            position: formatInteger(props.blocks.length),
            total: formatInteger(props.blocks.length),
        }),
    );
    focusBlock(props.blocks.length - 1);
}

function shift(index: number, delta: -1 | 1): void {
    const block = props.blocks[index];
    const target = move(props.blocks, index, delta);

    if (block === undefined || target === null) {
        return;
    }

    announce(
        t('authoring.blocks.moved', {
            type: typeName(block),
            position: formatInteger(target + 1),
            total: formatInteger(props.blocks.length),
        }),
    );
    // Keep focus on the same button of the moved block, or on its other move button at an end.
    void nextTick(() => {
        const fieldset = document.querySelector<HTMLElement>(`[data-path="${pathOf(target)}"]`);
        const own = fieldset?.querySelector<HTMLButtonElement>(`[data-move="${delta}"]`);
        const other = fieldset?.querySelector<HTMLButtonElement>(`[data-move="${-delta}"]`);
        (own && !own.disabled ? own : other)?.focus();
    });
}

function confirmRemove(): void {
    const index = removing.value;

    if (index === null) {
        return;
    }

    const [block] = props.blocks.splice(index, 1);
    removing.value = null;

    if (block !== undefined) {
        announce(t('authoring.blocks.removed', { type: typeName(block), position: formatInteger(index + 1) }));
    }

    void nextTick(() => document.getElementById(addId)?.focus());
}

function toggleEnglish(block: DraftBlock, index: number): void {
    block.en = block.en === null ? emptyBody(block.type) : null;
    announce(
        t(block.en === null ? 'authoring.blocks.englishRemoved' : 'authoring.blocks.englishAdded', {
            position: formatInteger(index + 1),
        }),
    );

    if (block.en !== null) {
        void nextTick(() =>
            document
                .querySelector<HTMLElement>(
                    `[data-path="${pathOf(index)}.translations.en"] input, [data-path="${pathOf(index)}.translations.en"] textarea`,
                )
                ?.focus(),
        );
    }
}

function blockErrors(index: number): string[] {
    return BLOCK_LEVEL.map((suffix) => props.errors[`${pathOf(index)}${suffix}`]).filter(
        (message): message is string => typeof message === 'string' && message !== '',
    );
}
</script>

<template>
    <div class="authoring-blocks" :data-path="`variants.${variant}`" :data-variant="variant">
        <p class="sr-only" aria-live="polite" data-testid="block-announcement">{{ announcement }}</p>
        <p v-if="errors[`variants.${variant}`]" class="p-field__error">{{ errors[`variants.${variant}`] }}</p>
        <p v-if="blocks.length === 0" class="p-empty">{{ t('authoring.blocks.empty') }}</p>

        <fieldset
            v-for="(block, index) in blocks"
            :key="block.uid"
            class="authoring-block"
            :class="{ 'is-invalid': blockErrors(index).length > 0 }"
            :data-path="pathOf(index)"
            :data-type="block.type"
        >
            <legend class="authoring-block__legend">
                {{
                    t('authoring.blocks.legend', {
                        position: formatInteger(index + 1),
                        total: formatInteger(blocks.length),
                        type: typeName(block),
                    })
                }}
            </legend>

            <ul v-if="blockErrors(index).length" class="authoring-block__errors">
                <li v-for="(message, n) in blockErrors(index)" :key="n" class="p-field__error">{{ message }}</li>
            </ul>

            <div v-if="block.type === 'image'" class="authoring-block__settings">
                <MediaChoice
                    v-model="block.image_media_id"
                    kind="image"
                    :label="t('authoring.fields.image')"
                    :path="`${pathOf(index)}.image_media_id`"
                    :errors="errors"
                />
                <label class="p-check">
                    <input
                        v-model="block.decorative"
                        type="checkbox"
                        :data-path="`${pathOf(index)}.settings.decorative`"
                    />
                    <span>{{ t('authoring.fields.decorative') }}</span>
                </label>
            </div>
            <div v-else-if="block.type === 'callout'" class="authoring-block__settings">
                <div class="p-field" :class="{ 'is-invalid': errors[`${pathOf(index)}.settings.tone`] }">
                    <label class="p-field__label" :for="`${addId}-tone-${block.uid}`">{{
                        t('authoring.fields.tone')
                    }}</label>
                    <select
                        :id="`${addId}-tone-${block.uid}`"
                        v-model="block.tone"
                        class="p-field__control"
                        :data-path="`${pathOf(index)}.settings.tone`"
                    >
                        <option v-for="tone in CALLOUT_TONES" :key="tone" :value="tone">
                            {{ t(`lessons.blocks.tones.${tone}`) }}
                        </option>
                    </select>
                    <span class="p-field__error">{{ errors[`${pathOf(index)}.settings.tone`] }}</span>
                </div>
            </div>

            <fieldset class="authoring-lang" :data-path="`${pathOf(index)}.translations.bn`">
                <legend class="authoring-lang__legend">{{ t('authoring.blocks.languages.bn') }}</legend>
                <component
                    :is="FIELDS[block.type]"
                    :body="block.bn"
                    :path="`${pathOf(index)}.translations.bn`"
                    locale="bn"
                    :errors="errors"
                    v-bind="block.type === 'image' ? { decorative: block.decorative } : {}"
                />
            </fieldset>
            <fieldset v-if="block.en" class="authoring-lang" :data-path="`${pathOf(index)}.translations.en`">
                <legend class="authoring-lang__legend">{{ t('authoring.blocks.languages.en') }}</legend>
                <component
                    :is="FIELDS[block.type]"
                    :body="block.en"
                    :path="`${pathOf(index)}.translations.en`"
                    locale="en"
                    :errors="errors"
                    v-bind="block.type === 'image' ? { decorative: block.decorative } : {}"
                />
            </fieldset>

            <div class="p-actions authoring-block__actions">
                <button
                    type="button"
                    class="btn btn--ghost btn--sm"
                    :aria-expanded="block.en !== null ? 'true' : 'false'"
                    data-action="toggle-english"
                    @click="toggleEnglish(block, index)"
                >
                    {{ block.en === null ? t('authoring.blocks.addEnglish') : t('authoring.blocks.removeEnglish') }}
                </button>
                <button
                    type="button"
                    class="btn btn--ghost btn--sm"
                    :disabled="index === 0"
                    data-move="-1"
                    :aria-label="t('authoring.blocks.moveUpNamed', { position: formatInteger(index + 1) })"
                    @click="shift(index, -1)"
                >
                    {{ t('authoring.blocks.moveUp') }}
                </button>
                <button
                    type="button"
                    class="btn btn--ghost btn--sm"
                    :disabled="index === blocks.length - 1"
                    data-move="1"
                    :aria-label="t('authoring.blocks.moveDownNamed', { position: formatInteger(index + 1) })"
                    @click="shift(index, 1)"
                >
                    {{ t('authoring.blocks.moveDown') }}
                </button>
                <button
                    type="button"
                    class="btn btn--ghost btn--sm"
                    data-action="remove-block"
                    :aria-label="t('authoring.blocks.removeNamed', { position: formatInteger(index + 1) })"
                    @click="removing = index"
                >
                    {{ t('authoring.blocks.remove') }}
                </button>
            </div>
        </fieldset>

        <div class="authoring-add">
            <div class="p-field">
                <label class="p-field__label" :for="`${addId}-type`">{{ t('authoring.blocks.addType') }}</label>
                <select :id="`${addId}-type`" v-model="newType" class="p-field__control" name="block_type">
                    <option v-for="type in BLOCK_TYPES" :key="type" :value="type">
                        {{ t(`authoring.blocks.types.${type}`) }}
                    </option>
                </select>
            </div>
            <button
                :id="addId"
                type="button"
                class="btn btn--ghost btn--sm"
                :disabled="blocks.length >= max"
                data-action="add-block"
                @click="add"
            >
                {{ t('authoring.blocks.add') }}
            </button>
            <p v-if="blocks.length >= max" class="p-note">
                {{ t('authoring.blocks.limit', { count: formatInteger(max) }) }}
            </p>
        </div>

        <ConfirmDialog
            :open="removing !== null"
            :title="t('authoring.blocks.removeTitle')"
            :text="
                removing !== null && blocks[removing]
                    ? t('authoring.blocks.removeText', {
                          position: formatInteger(removing + 1),
                          type: typeName(blocks[removing]!),
                      })
                    : ''
            "
            :confirm-label="t('authoring.blocks.remove')"
            danger
            @close="removing = null"
            @confirm="confirmRemove"
        />
    </div>
</template>
