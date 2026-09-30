<script setup lang="ts">
/**
 * Adds slides to a pre-made deck from files (D-189): several pictures at
 * once (uploaded one by one in file-name order, so "slide-2" comes before
 * "slide-10"), a Lottie animation (a `.json`, or a `.lottie` archive whose
 * single animation is extracted here and uploaded as `.json`), the pages
 * of a PDF, or the slides of a PowerPoint `.pptx` with their speaker notes
 * as captions (both converted here, never uploaded). The server checks every file and
 * decides; the local checks only save a wasted upload. Progress is announced
 * in a status region, and a refused file says why under its field. Like the
 * PDF importer, the picture and Lottie fields go back to "no file chosen"
 * once an import has ended; the status line alone says what was added.
 */
import { computed, nextTick, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';

import type { MediaAsset } from '@/api/content';
import FileInput from '@/components/panel/FileInput.vue';
import FormField from '@/components/panel/FormField.vue';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

import { emptySlide, holdFor, type SlideDraft } from '../draft';
import { DOT_LOTTIE_REASONS, type DotLottieReason, DotLottieError, readDotLottie } from './dotLottie';
import PdfDeckImporter, { type ImportedPage } from './PdfDeckImporter.vue';
import PptxDeckImporter, { type ImportedPptxSlide } from './PptxDeckImporter.vue';
import { baseName, extensionOf, uploadRefusal, useSlideUpload } from './uploads';

const MB = 1024 * 1024;
const IMAGE_TYPES = new Set(['png', 'jpg', 'jpeg']);
const IMAGE_MAX_BYTES = 5 * MB;
const LOTTIE_JSON_MAX_BYTES = 1 * MB;
const DOT_LOTTIE_MAX_BYTES = 5 * MB;

const props = defineProps<{ slides: SlideDraft[]; cap: number }>();
const emit = defineEmits<{ added: [count: number] }>();

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();
const upload = useSlideUpload();
const titleId = useId();

const status = ref('');
const busy = ref(false);
const imageErrors = ref<string[]>([]);
const lottieError = ref('');
const imageInput = ref<InstanceType<typeof FileInput> | null>(null);
const lottieInput = ref<InstanceType<typeof FileInput> | null>(null);

const full = computed(() => props.cap <= 0);

function say(message: string): void {
    status.value = '';
    void nextTick(() => {
        status.value = message;
    });
}

function append(slide: SlideDraft): void {
    props.slides.push(slide);
}

async function importImages(event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const chosen = [...(input.files ?? [])].sort((a, b) =>
        a.name.localeCompare(b.name, undefined, { numeric: true, sensitivity: 'base' }),
    );
    input.value = '';
    imageErrors.value = [];

    if (chosen.length === 0) {
        return;
    }

    const problems: string[] = [];
    const files = chosen.filter((file) => {
        if (!IMAGE_TYPES.has(extensionOf(file.name))) {
            problems.push(t('authoring.slides.import.notImage', { name: file.name }));

            return false;
        }

        if (file.size > IMAGE_MAX_BYTES) {
            problems.push(t('authoring.slides.import.imageTooLarge', { name: file.name }));

            return false;
        }

        return true;
    });

    if (files.length > props.cap) {
        problems.push(t('authoring.slides.import.overCap', { count: formatInteger(props.cap) }));
        files.splice(props.cap);
    }

    busy.value = true;
    let added = 0;

    for (const [position, file] of files.entries()) {
        say(
            t('authoring.slides.import.uploadingImage', {
                position: formatInteger(position + 1),
                total: formatInteger(files.length),
            }),
        );

        try {
            const asset = await upload(file, baseName(file.name));
            append(emptySlide('image', asset.id));
            added += 1;
        } catch (reason) {
            problems.push(t('authoring.slides.import.failed', { name: file.name, reason: uploadRefusal(reason, t) }));
        }
    }

    busy.value = false;
    imageErrors.value = problems;
    imageInput.value?.clear();
    say(t('authoring.slides.import.imagesDone', { count: formatInteger(added) }));

    if (added > 0) {
        emit('added', added);
    }
}

function dotLottieMessage(error: unknown): string {
    const reason: DotLottieReason | null =
        error instanceof DotLottieError && DOT_LOTTIE_REASONS.includes(error.reason) ? error.reason : null;

    return reason === null ? t('authoring.slides.dotLottie.unreadable') : t(`authoring.slides.dotLottie.${reason}`);
}

async function importLottie(event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] ?? null;
    input.value = '';
    lottieError.value = '';

    if (file === null) {
        return;
    }

    const extension = extensionOf(file.name);

    if (extension !== 'json' && extension !== 'lottie') {
        lottieError.value = t('authoring.uploader.invalidLottie');
        lottieInput.value?.clear();

        return;
    }

    if (file.size > (extension === 'json' ? LOTTIE_JSON_MAX_BYTES : DOT_LOTTIE_MAX_BYTES)) {
        lottieError.value = t('authoring.uploader.lottieTooLarge');
        lottieInput.value?.clear();

        return;
    }

    busy.value = true;
    say(t('authoring.slides.import.uploadingLottie'));

    try {
        let json: File = file;
        let name = baseName(file.name);

        if (extension === 'lottie') {
            const extracted = await readDotLottie(await file.arrayBuffer());
            name = extracted.name;
            json = new File([extracted.json], `${extracted.name}.json`, { type: 'application/json' });
        }

        const asset: MediaAsset = await upload(json, name);
        append(emptySlide('lottie', asset.id, holdFor(asset.duration_ms)));
        say(t('authoring.slides.import.lottieDone', { label: asset.label }));
        emit('added', 1);
    } catch (reason) {
        lottieError.value = reason instanceof DotLottieError ? dotLottieMessage(reason) : uploadRefusal(reason, t);
        say('');
        busy.value = false;
        await nextTick();
        lottieInput.value?.focus();
    } finally {
        busy.value = false;
        lottieInput.value?.clear();
    }
}

function importPages(pages: ImportedPage[]): void {
    for (const page of pages) {
        const slide = emptySlide('image', page.visual_media_id, String(page.hold));
        slide.bn.alt = page.alt;
        append(slide);
    }

    say(t('authoring.slides.import.pagesDone', { count: formatInteger(pages.length) }));
    emit('added', pages.length);
}

function importPptx(slides: ImportedPptxSlide[]): void {
    for (const imported of slides) {
        const slide = emptySlide('image', imported.visual_media_id, String(imported.hold));
        slide.bn.alt = imported.alt;
        slide.bn.caption = imported.caption;
        append(slide);
    }

    say(t('authoring.slides.import.pptxDone', { count: formatInteger(slides.length) }));
    emit('added', slides.length);
}

function importEnglish(pages: ImportedPage[]): void {
    pages.forEach((page, index) => {
        const slide = props.slides[index];

        if (slide === undefined) {
            return;
        }

        slide.en ??= { visual_media_id: '', alt: '', caption: '', transcript: '', audio_media_id: '' };
        slide.en.visual_media_id = page.visual_media_id;
        slide.en.alt = page.alt;
        slide.same_visual = false;
    });

    say(t('authoring.slides.import.englishDone', { count: formatInteger(pages.length) }));
}
</script>

<template>
    <section class="authoring-slide-import" :aria-labelledby="titleId" data-testid="slide-import">
        <h3 :id="titleId" class="authoring-slide-import__title">{{ t('authoring.slides.import.title') }}</h3>
        <p class="p-field__hint">
            {{
                full
                    ? t('authoring.slides.import.full')
                    : t('authoring.slides.import.remaining', { count: formatInteger(cap) })
            }}
        </p>
        <p class="authoring-slide-import__status" role="status" data-testid="slide-import-status">{{ status }}</p>

        <div class="authoring-slide-import__options">
            <FormField
                v-slot="{ id, describedBy, invalid }"
                :label="t('authoring.slides.import.images')"
                :hint="t('authoring.slides.import.imagesHint')"
                :error="imageErrors.join(' ')"
            >
                <FileInput
                    :id="id"
                    ref="imageInput"
                    name="slide_images"
                    accept=".png,.jpg,.jpeg,image/png,image/jpeg"
                    testid="slide-import-images"
                    multiple
                    :disabled="busy || full"
                    :described-by="describedBy"
                    :invalid="invalid"
                    @change="(_file, event) => importImages(event)"
                />
            </FormField>
            <FormField
                v-slot="{ id, describedBy, invalid }"
                :label="t('authoring.slides.import.lottie')"
                :hint="t('authoring.slides.import.lottieHint')"
                :error="lottieError"
            >
                <FileInput
                    :id="id"
                    ref="lottieInput"
                    name="slide_lottie"
                    accept=".json,.lottie,application/json"
                    testid="slide-import-lottie"
                    data-path="file"
                    :disabled="busy || full"
                    :described-by="describedBy"
                    :invalid="invalid"
                    @change="(_file, event) => importLottie(event)"
                />
            </FormField>
        </div>

        <PdfDeckImporter
            :cap="cap"
            :slide-count="slides.length"
            :disabled="busy"
            @pages="importPages"
            @english="importEnglish"
        />
        <PptxDeckImporter :cap="cap" :disabled="busy" @slides="importPptx" />
    </section>
</template>
