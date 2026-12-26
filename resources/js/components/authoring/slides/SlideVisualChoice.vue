<script setup lang="ts">
/**
 * The picture or animation of one slide in one language: a thumbnail of what
 * is chosen (an animation shows its still frame, with the play/pause toggle
 * of the static deck, and never moves by itself) and buttons to choose,
 * change or remove it in the media picker.
 */
import { computed, inject, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';

import type { MediaAsset } from '@/api/content';
import type { Locale } from '@/api/contentTypes';
import LottieView from '@/components/slides/LottieView.vue';

import { createMediaIndex, MEDIA_INDEX } from '../media';
import MediaPicker from '../MediaPicker.vue';

const props = withDefaults(
    defineProps<{
        /** A picture slide's picture or an animation slide's animation (a scene has its own pictures). */
        kind: 'image' | 'lottie';
        label: string;
        path: string;
        alt?: string;
        lang?: Locale;
        loop?: boolean;
        stillFrame?: 'first' | 'last';
        errors?: Record<string, string>;
    }>(),
    { alt: '', lang: undefined, loop: false, stillFrame: 'last', errors: () => ({}) },
);
const emit = defineEmits<{ chosen: [asset: MediaAsset] }>();

const model = defineModel<string>({ required: true });

const { t } = useI18n();
const index = inject(MEDIA_INDEX, () => createMediaIndex(), true);
const labelId = useId();
const errorId = useId();
const picking = ref(false);
const playing = ref(false);

const asset = computed(() => (model.value === '' ? null : (index.get(model.value) ?? null)));
const error = computed(() => props.errors[props.path] ?? '');

function select(chosen: MediaAsset): void {
    index.set(chosen.id, chosen);
    model.value = chosen.id;
    picking.value = false;
    emit('chosen', chosen);
}
</script>

<template>
    <div class="p-field authoring-choice authoring-slide-visual" :class="{ 'is-invalid': error }">
        <span :id="labelId" class="p-field__label">{{ label }}</span>
        <div class="authoring-slide-visual__current">
            <template v-if="model !== '' && asset">
                <img
                    v-if="kind === 'image'"
                    class="authoring-slide-visual__thumb"
                    :src="asset.url"
                    alt=""
                    :width="asset.width ?? undefined"
                    :height="asset.height ?? undefined"
                    loading="lazy"
                />
                <LottieView
                    v-else
                    v-model:play="playing"
                    class="authoring-slide-visual__anim"
                    :url="asset.url"
                    :alt="alt || asset.label"
                    :lang="lang"
                    :loop="loop"
                    :still-frame="stillFrame"
                    controls
                />
                <span class="authoring-choice__label">{{ asset.label }}</span>
            </template>
            <span v-else-if="model !== ''" class="authoring-choice__label">{{
                t('authoring.media.chosenUnknown')
            }}</span>
            <span v-else class="p-note">{{ t('authoring.media.none') }}</span>
        </div>
        <div class="p-actions">
            <button
                type="button"
                class="btn btn--ghost btn--sm"
                :data-path="path"
                :aria-describedby="`${labelId} ${errorId}`"
                :aria-invalid="error ? 'true' : undefined"
                @click="picking = true"
            >
                {{
                    model !== ''
                        ? t('authoring.media.change')
                        : kind === 'image'
                          ? t('authoring.media.chooseImage')
                          : t('authoring.media.chooseLottie')
                }}
            </button>
        </div>
        <span :id="errorId" class="p-field__error">{{ error }}</span>
        <MediaPicker :open="picking" :kind="kind" @close="picking = false" @select="select" />
    </div>
</template>
