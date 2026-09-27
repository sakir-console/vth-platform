<script setup lang="ts">
/**
 * The image or recording a block uses: what is chosen now, and buttons to
 * choose, change or remove it. Choosing opens the media picker dialog.
 */
import { computed, inject, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';

import type { MediaAsset } from '@/api/content';
import type { MediaKind } from '@/api/contentTypes';

import { createMediaIndex, MEDIA_INDEX } from '../media';
import MediaPicker from '../MediaPicker.vue';

const props = withDefaults(
    defineProps<{ kind: MediaKind; label: string; path: string; errors?: Record<string, string> }>(),
    { errors: () => ({}) },
);

const model = defineModel<string>({ required: true });

const { t } = useI18n();
const index = inject(MEDIA_INDEX, () => createMediaIndex(), true);
const labelId = useId();
const errorId = useId();
const picking = ref(false);

const asset = computed(() => (model.value === '' ? null : (index.get(model.value) ?? null)));
const error = computed(() => props.errors[props.path] ?? '');

function select(chosen: MediaAsset): void {
    index.set(chosen.id, chosen);
    model.value = chosen.id;
    picking.value = false;
}
</script>

<template>
    <div class="p-field authoring-choice" :class="{ 'is-invalid': error }">
        <span :id="labelId" class="p-field__label">{{ label }}</span>
        <div class="authoring-choice__current">
            <template v-if="model !== ''">
                <img
                    v-if="kind === 'image' && asset"
                    class="authoring-choice__preview"
                    :src="asset.url"
                    alt=""
                    :width="asset.width ?? undefined"
                    :height="asset.height ?? undefined"
                />
                <span class="authoring-choice__label">{{
                    asset ? asset.label : t('authoring.media.chosenUnknown')
                }}</span>
            </template>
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
                          : t('authoring.media.chooseAudio')
                }}
            </button>
            <button v-if="model !== ''" type="button" class="btn btn--ghost btn--sm" @click="model = ''">
                {{ t('authoring.media.remove') }}
            </button>
        </div>
        <span :id="errorId" class="p-field__error">{{ error }}</span>
        <MediaPicker :open="picking" :kind="kind" @close="picking = false" @select="select" />
    </div>
</template>
