<script setup lang="ts">
/**
 * Uploads one image (PNG or JPEG), MP3 recording or Lottie animation with a
 * label. Type and size are checked here only to save a wasted upload: the
 * server inspects the file itself, converts images to WebP, checks and
 * normalises animations, and is the only authority (§5.11, Phase 4 §5.9).
 * A `.lottie` archive is opened here and its single animation is uploaded as
 * `.json` (D-189). When the server refuses an animation, its reason is shown
 * under the file field.
 */
import '@css/panel/authoring.css';

import { computed, nextTick, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';

import type { MediaAsset } from '@/api/content';
import type { MediaKind } from '@/api/contentTypes';
import FileInput from '@/components/panel/FileInput.vue';
import FormField from '@/components/panel/FormField.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useContentApi } from '@/composables/useContentApi';
import { fieldErrorsOf } from '@/utils/apiErrors';
import { studioErrorMessage } from '@/utils/studio';

import { DOT_LOTTIE_REASONS, DotLottieError, readDotLottie } from './slides/dotLottie';

const LIMITS: Record<string, { kind: MediaKind; bytes: number }> = {
    png: { kind: 'image', bytes: 5 * 1024 * 1024 },
    jpg: { kind: 'image', bytes: 5 * 1024 * 1024 },
    jpeg: { kind: 'image', bytes: 5 * 1024 * 1024 },
    mp3: { kind: 'audio', bytes: 4 * 1024 * 1024 },
    json: { kind: 'lottie', bytes: 1024 * 1024 },
    lottie: { kind: 'lottie', bytes: 5 * 1024 * 1024 },
};
const ACCEPT: Record<MediaKind | 'any', string> = {
    image: '.png,.jpg,.jpeg,image/png,image/jpeg',
    audio: '.mp3,audio/mpeg',
    lottie: '.json,.lottie,application/json',
    any: '.png,.jpg,.jpeg,.mp3,.json,.lottie,image/png,image/jpeg,audio/mpeg,application/json',
};

const props = withDefaults(defineProps<{ kind?: MediaKind | null }>(), { kind: null });
const emit = defineEmits<{ uploaded: [asset: MediaAsset] }>();

const { t } = useI18n();
const api = useContentApi();
const titleId = useId();

const input = ref<InstanceType<typeof FileInput> | null>(null);
const file = ref<File | null>(null);
const label = ref('');
const errors = ref<{ file?: string; label?: string }>({});
const failure = ref('');
const notice = ref('');
const busy = ref(false);

const accept = computed(() => ACCEPT[props.kind ?? 'any']);

function choose(chosen: File | null): void {
    file.value = chosen;
    errors.value = { ...errors.value, file: undefined };
    notice.value = '';
}

function check(): boolean {
    const found: { file?: string; label?: string } = {};
    const chosen = file.value;

    if (chosen === null) {
        found.file = t('authoring.uploader.chooseFile');
    } else {
        const limit = LIMITS[chosen.name.split('.').pop()?.toLowerCase() ?? ''];

        if (limit === undefined || (props.kind !== null && limit.kind !== props.kind)) {
            found.file = t(
                props.kind === 'audio'
                    ? 'authoring.uploader.invalidAudio'
                    : props.kind === 'image'
                      ? 'authoring.uploader.invalidImage'
                      : props.kind === 'lottie'
                        ? 'authoring.uploader.invalidLottie'
                        : 'authoring.uploader.invalidType',
            );
        } else if (chosen.size > limit.bytes) {
            found.file = t(
                limit.kind === 'lottie' ? 'authoring.uploader.lottieTooLarge' : 'authoring.uploader.tooLarge',
            );
        }
    }

    const length = label.value.trim().length;

    if (length < 1 || length > 120) {
        found.label = t('authoring.uploader.labelRequired');
    }

    errors.value = found;

    return found.file === undefined && found.label === undefined;
}

/** The file to send: a `.lottie` archive becomes the JSON of its single animation. */
async function prepared(chosen: File): Promise<File> {
    if (!chosen.name.toLowerCase().endsWith('.lottie')) {
        return chosen;
    }

    const { name, json } = await readDotLottie(await chosen.arrayBuffer());

    return new File([json], `${name}.json`, { type: 'application/json' });
}

function reset(): void {
    file.value = null;
    label.value = '';

    input.value?.clear();
}

async function submit(): Promise<void> {
    failure.value = '';
    notice.value = '';

    if (!check() || file.value === null) {
        await nextTick();
        document.querySelector<HTMLElement>(`[aria-labelledby="${titleId}"] [aria-invalid="true"]`)?.focus();

        return;
    }

    busy.value = true;

    try {
        const asset = await api.uploadMedia(await prepared(file.value), label.value.trim());
        reset();
        notice.value = t('authoring.uploader.uploaded', { label: asset.label });
        emit('uploaded', asset);
    } catch (reason) {
        if (reason instanceof DotLottieError) {
            errors.value = {
                file: DOT_LOTTIE_REASONS.includes(reason.reason)
                    ? t(`authoring.slides.dotLottie.${reason.reason}`)
                    : t('authoring.slides.dotLottie.unreadable'),
            };

            return;
        }

        const fields = fieldErrorsOf(reason);
        errors.value = { file: fields.file, label: fields.label };
        failure.value = fields.file !== undefined || fields.label !== undefined ? '' : studioErrorMessage(reason, t);
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <form class="authoring-uploader" :aria-labelledby="titleId" novalidate @submit.prevent.stop="submit">
        <h3 :id="titleId" class="authoring-uploader__title">
            {{
                kind === 'image'
                    ? t('authoring.uploader.titleImage')
                    : kind === 'audio'
                      ? t('authoring.uploader.titleAudio')
                      : kind === 'lottie'
                        ? t('authoring.uploader.titleLottie')
                        : t('authoring.uploader.title')
            }}
        </h3>
        <PanelAlert v-if="failure" :message="failure" />
        <p v-if="notice" class="authoring-uploader__notice" role="status">{{ notice }}</p>
        <div class="authoring-uploader__fields">
            <FormField
                v-slot="{ id, describedBy, invalid }"
                :label="t('authoring.uploader.file')"
                :hint="kind === 'lottie' ? t('authoring.uploader.fileHintLottie') : t('authoring.uploader.fileHint')"
                :error="errors.file ?? ''"
            >
                <FileInput
                    :id="id"
                    ref="input"
                    name="file"
                    data-path="file"
                    :accept="accept"
                    :described-by="describedBy"
                    :invalid="invalid"
                    @change="choose"
                />
            </FormField>
            <FormField
                v-slot="{ id, describedBy, invalid }"
                :label="t('authoring.uploader.label')"
                :hint="t('authoring.uploader.labelHint')"
                :error="errors.label ?? ''"
            >
                <input
                    :id="id"
                    v-model="label"
                    class="p-field__control"
                    name="label"
                    data-path="label"
                    maxlength="120"
                    autocomplete="off"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid ? 'true' : undefined"
                />
            </FormField>
        </div>
        <div class="p-actions">
            <button
                type="submit"
                class="btn btn--brand btn--sm"
                :disabled="busy"
                :aria-busy="busy ? 'true' : undefined"
            >
                {{ busy ? t('authoring.uploader.uploading') : t('authoring.uploader.upload') }}
            </button>
        </div>
    </form>
</template>
