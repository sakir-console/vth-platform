<script setup lang="ts">
/**
 * How one way of explaining becomes slides (D-185, D-186): made from its
 * blocks by the fixed rule (a heading starts a slide; at most three blocks,
 * one picture and one narration per slide), or a deck of ready-made picture
 * and animation slides. A way of explaining is one or the other, never both,
 * so switching when the other list has content asks, in a dialog, to remove
 * it first. Slides are moved and removed with buttons; every change is
 * announced.
 */
import { computed, nextTick, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, type RouteLocationRaw } from 'vue-router';

import type { SlideType } from '@/api/content';
import type { Variant } from '@/api/contentTypes';
import ConfirmDialog from '@/components/panel/ConfirmDialog.vue';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

import { type DeckSource, type DraftBlock, emptySlide, move, type SlideDraft } from '../draft';
import SlideImportMenu from './SlideImportMenu.vue';
import SlideRowEditor from './SlideRowEditor.vue';

const props = withDefaults(
    defineProps<{
        variant: Variant;
        slides: SlideDraft[];
        blocks: DraftBlock[];
        /** How many more slides this way of explaining may take (per-variant and per-version limits). */
        cap: number;
        errors?: Record<string, string>;
        previewTo?: RouteLocationRaw | null;
    }>(),
    { errors: () => ({}), previewTo: null },
);

const source = defineModel<DeckSource>('source', { required: true });

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();
const groupName = useId();
const addId = useId();
const announcement = ref('');
const pending = ref<DeckSource | null>(null);
const removing = ref<number | null>(null);
const newType = ref<SlideType>('image');

const pathOf = (index: number) => `slides.${props.variant}.${index}`;
const listError = computed(() => props.errors[`slides.${props.variant}`] ?? '');

function announce(message: string): void {
    announcement.value = '';
    void nextTick(() => {
        announcement.value = message;
    });
}

/** Switching keeps the other list only while it is empty; otherwise the author confirms removing it. */
function choose(event: Event, wanted: DeckSource): void {
    if (wanted === source.value) {
        return;
    }

    const other = wanted === 'slides' ? props.blocks.length : props.slides.length;

    if (other > 0) {
        // The choice changes only once confirmed: the radios keep showing the current source.
        const radio = event.target as HTMLInputElement;
        radio.checked = false;
        const current = radio.closest('fieldset')?.querySelector<HTMLInputElement>(`input[value="${source.value}"]`);

        if (current) {
            current.checked = true;
        }

        pending.value = wanted;

        return;
    }

    source.value = wanted;
}

function confirmSwitch(): void {
    const wanted = pending.value;

    if (wanted === null) {
        return;
    }

    if (wanted === 'slides') {
        props.blocks.splice(0);
    } else {
        props.slides.splice(0);
    }

    source.value = wanted;
    pending.value = null;
    announce(t(wanted === 'slides' ? 'authoring.slides.switchedToSlides' : 'authoring.slides.switchedToBlocks'));
}

function add(): void {
    props.slides.push(emptySlide(newType.value));
    announce(
        t('authoring.slides.added', {
            position: formatInteger(props.slides.length),
            total: formatInteger(props.slides.length),
        }),
    );
    void nextTick(() =>
        document
            .querySelector<HTMLElement>(`[data-path="${pathOf(props.slides.length - 1)}"]`)
            ?.querySelector<HTMLElement>('input, button')
            ?.focus(),
    );
}

function shift(index: number, delta: -1 | 1): void {
    const target = move(props.slides, index, delta);

    if (target === null) {
        return;
    }

    announce(
        t('authoring.slides.moved', { position: formatInteger(target + 1), total: formatInteger(props.slides.length) }),
    );
    void nextTick(() => {
        const row = document.querySelector<HTMLElement>(`[data-path="${pathOf(target)}"]`);
        const own = row?.querySelector<HTMLButtonElement>(`[data-slide-move="${delta}"]`);
        const other = row?.querySelector<HTMLButtonElement>(`[data-slide-move="${-delta}"]`);
        (own && !own.disabled ? own : other)?.focus();
    });
}

function confirmRemove(): void {
    const index = removing.value;

    if (index === null) {
        return;
    }

    props.slides.splice(index, 1);
    removing.value = null;
    announce(t('authoring.slides.removed', { position: formatInteger(index + 1) }));
    void nextTick(() => document.getElementById(addId)?.focus());
}

function onEnglish(index: number, added: boolean): void {
    announce(
        t(added ? 'authoring.slides.englishAdded' : 'authoring.slides.englishRemoved', {
            position: formatInteger(index + 1),
        }),
    );
}
</script>

<template>
    <div class="authoring-deck" data-testid="slide-deck-editor" :data-variant="variant" :data-source="source">
        <p class="sr-only" aria-live="polite" data-testid="slide-announcement">{{ announcement }}</p>
        <fieldset class="p-choice authoring-deck__source" data-testid="slide-source">
            <legend>{{ t('authoring.slides.source') }}</legend>
            <label>
                <input
                    type="radio"
                    :name="groupName"
                    value="blocks"
                    :checked="source === 'blocks'"
                    @change="choose($event, 'blocks')"
                />
                <span>{{ t('authoring.slides.fromBlocks') }}</span>
            </label>
            <label>
                <input
                    type="radio"
                    :name="groupName"
                    value="slides"
                    :checked="source === 'slides'"
                    @change="choose($event, 'slides')"
                />
                <span>{{ t('authoring.slides.premade') }}</span>
            </label>
        </fieldset>

        <div v-if="source === 'blocks'" class="authoring-deck__rule">
            <p class="p-note">{{ t('authoring.slides.blocksRule') }}</p>
            <RouterLink v-if="previewTo" class="authoring-deck__preview" :to="previewTo">
                {{ t('authoring.slides.previewAsSlides') }}
            </RouterLink>
        </div>

        <div v-else class="authoring-deck__slides" :data-path="`slides.${variant}`">
            <p class="p-note">{{ t('authoring.slides.premadeLede') }}</p>
            <p v-if="listError" class="p-field__error">{{ listError }}</p>
            <p v-if="slides.length === 0" class="p-empty">{{ t('authoring.slides.empty') }}</p>

            <SlideRowEditor
                v-for="(slide, index) in slides"
                :key="slide.uid"
                :slide="slide"
                :variant="variant"
                :index="index"
                :total="slides.length"
                :errors="errors"
                @move="shift(index, $event)"
                @remove="removing = index"
                @english="onEnglish(index, $event)"
            />

            <div class="authoring-add">
                <div class="p-field">
                    <label class="p-field__label" :for="`${addId}-type`">{{ t('authoring.slides.addType') }}</label>
                    <select :id="`${addId}-type`" v-model="newType" class="p-field__control" name="slide_type">
                        <option value="image">{{ t('authoring.slides.types.image') }}</option>
                        <option value="lottie">{{ t('authoring.slides.types.lottie') }}</option>
                    </select>
                </div>
                <button
                    :id="addId"
                    type="button"
                    class="btn btn--ghost btn--sm"
                    :disabled="cap <= 0"
                    data-action="add-slide"
                    @click="add"
                >
                    {{ t('authoring.slides.add') }}
                </button>
            </div>

            <SlideImportMenu :slides="slides" :cap="cap" />
        </div>

        <ConfirmDialog
            :open="pending !== null"
            :title="pending === 'slides' ? t('authoring.slides.toSlidesTitle') : t('authoring.slides.toBlocksTitle')"
            :text="
                pending === 'slides'
                    ? t('authoring.slides.toSlidesText', { count: formatInteger(blocks.length) })
                    : t('authoring.slides.toBlocksText', { count: formatInteger(slides.length) })
            "
            :confirm-label="
                pending === 'slides' ? t('authoring.slides.removeBlocks') : t('authoring.slides.removeSlides')
            "
            danger
            @close="pending = null"
            @confirm="confirmSwitch"
        />
        <ConfirmDialog
            :open="removing !== null"
            :title="t('authoring.slides.removeTitle')"
            :text="removing !== null ? t('authoring.slides.removeText', { position: formatInteger(removing + 1) }) : ''"
            :confirm-label="t('authoring.slides.remove')"
            danger
            @close="removing = null"
            @confirm="confirmRemove"
        />
    </div>
</template>
