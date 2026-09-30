<script setup lang="ts">
/**
 * "PowerPoint থেকে স্লাইড" (owner decision O-10): the chosen `.pptx` is
 * opened and drawn in the browser, slide by slide, as pictures shown here in
 * a preview grid, each with its description field and its caption filled
 * from the slide's speaker notes (editable, at most 250 characters). Text or
 * notes in a legacy Bijoy font (SutonnyMJ and other *MJ fonts) are flagged
 * before anything is uploaded, since they look garbled. "আপলোড করুন" then
 * uploads the pictures one by one as ordinary pictures and adds one picture
 * slide per slide (8 seconds each) as a draft change the author saves. The
 * `.pptx` itself never leaves the browser, and `pptxDeck.ts` (with the
 * renderer) is loaded only once a file is chosen. Drawing can be stopped.
 * After an import, a refusal or "বাতিল" the importer is back to its first
 * state; what an import added is said once, in the import menu's status
 * line. PowerPoint animations, transitions and recorded narration are not
 * carried over, and the lede says so. A picture linked from the internet is
 * left out of its slide for safety, and that slide says so, so the author
 * can upload the picture instead.
 */
import { computed, nextTick, onBeforeUnmount, ref, shallowRef, useId } from 'vue';
import { useI18n } from 'vue-i18n';

import FileInput from '@/components/panel/FileInput.vue';
import FormField from '@/components/panel/FormField.vue';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { toLatinDigits } from '@/utils/digits';

import type { OpenedPptx, PptxErrorName, RenderedSlide } from './pptxDeck';
import { baseName, extensionOf, uploadRefusal, useSlideUpload } from './uploads';

export interface ImportedPptxSlide {
    visual_media_id: string;
    alt: string;
    caption: string;
    hold: number;
}

interface SlideRow extends RenderedSlide {
    url: string;
    alt: string;
}

const ERROR_KEYS: Record<PptxErrorName, string> = {
    PptxNotPptx: 'authoring.slides.pptx.errors.notPptx',
    PptxLegacy: 'authoring.slides.pptx.errors.legacy',
    PptxTooLarge: 'authoring.slides.pptx.errors.tooLarge',
    PptxUnreadable: 'authoring.slides.pptx.errors.unreadable',
    PptxNoSlides: 'authoring.slides.pptx.errors.noSlides',
    PptxSlideTimeout: 'authoring.slides.pptx.errors.slideTimeout',
    PptxSlideFailed: 'authoring.slides.pptx.errors.slideFailed',
    PptxCancelled: 'authoring.slides.pptx.cancelled',
};
const PPTX_MAX_BYTES = 30 * 1024 * 1024;
const CAPTION_MAX = 250;
const ALT_MAX = 600;

const props = withDefaults(defineProps<{ cap: number; disabled?: boolean }>(), { disabled: false });
const emit = defineEmits<{ slides: [slides: ImportedPptxSlide[]] }>();

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();
const upload = useSlideUpload();
const titleId = useId();
const warningId = useId();

const opened = shallowRef<OpenedPptx | null>(null);
const deckLabel = ref('');
const rows = ref<SlideRow[]>([]);
const first = ref('1');
const last = ref('1');
const error = ref('');
const rangeError = ref('');
const status = ref('');
const busy = ref(false);
const opening = ref(false);
const drawing = ref(false);
const fileInput = ref<InstanceType<typeof FileInput> | null>(null);
/** Stops the opening or drawing under way (Stop, Cancel, another file, or leaving the page). */
let controller: AbortController | null = null;
/** False once the importer has left the page: work still under way then stops and releases what it made. */
let alive = true;

type PptxDeckModule = typeof import('./pptxDeck');
let deck: PptxDeckModule | null = null;

/** Loads `pptxDeck.ts` the first time a file is chosen; it loads the renderer itself. */
async function pptxDeck(): Promise<PptxDeckModule> {
    deck ??= await import('./pptxDeck');

    return deck;
}

/** How many slides this import may take: the deck's room, and never more than the file shows. */
const limit = computed(() => Math.max(0, Math.min(opened.value?.visible.length ?? 0, props.cap)));
const hiddenCount = computed(() => (opened.value ? opened.value.slides.length - opened.value.visible.length : 0));
/** The drawn slides whose text or notes use a legacy Bijoy font, by slide number. */
const legacySlides = computed(() =>
    rows.value.filter((row) => row.legacyFonts.length > 0 || row.notesLegacyFonts.length > 0),
);
const legacyFonts = computed(() => [
    ...new Set(legacySlides.value.flatMap((row) => [...row.legacyFonts, ...row.notesLegacyFonts])),
]);

function say(message: string): void {
    status.value = '';
    void nextTick(() => {
        status.value = message;
    });
}

function messageOf(reason: unknown): string {
    const name = (reason as { name?: unknown } | null)?.name;
    const slide = (reason as { slide?: unknown } | null)?.slide;

    if (typeof name === 'string' && name in ERROR_KEYS) {
        return t(ERROR_KEYS[name as PptxErrorName], { slide: typeof slide === 'number' ? formatInteger(slide) : '' });
    }

    return t('authoring.slides.pptx.errors.unreadable');
}

function clearRows(): void {
    rows.value.forEach((row) => URL.revokeObjectURL(row.url));
    rows.value = [];
}

/** Stops any drawing and forgets the opened file and its slides. */
function reset(): void {
    controller?.abort();
    controller = null;
    clearRows();
    const file = opened.value;
    opened.value = null;
    rangeError.value = '';
    file?.close();
}

/** Back to the first state: no slides, no notes, no progress line, no chosen file name. */
function restart(message = ''): void {
    reset();
    error.value = message;
    say('');
    fileInput.value?.clear();
}

function cancel(): void {
    restart();
}

/** Stops drawing: what was drawn so far is dropped, and the file is closed. */
function stop(): void {
    restart();
    say(t('authoring.slides.pptx.cancelled'));
}

async function choose(event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] ?? null;
    input.value = '';
    error.value = '';
    reset();

    if (file === null) {
        return;
    }

    const extension = extensionOf(file.name);

    if (extension === 'ppt' || extension === 'pps' || extension === 'pot') {
        restart(t('authoring.slides.pptx.errors.legacy'));

        return;
    }

    if (extension !== 'pptx') {
        restart(t('authoring.slides.pptx.errors.notPptx'));

        return;
    }

    if (file.size > PPTX_MAX_BYTES) {
        restart(t('authoring.slides.pptx.errors.tooLarge'));

        return;
    }

    busy.value = true;
    opening.value = true;
    say(t('authoring.slides.pptx.opening'));
    controller = new AbortController();
    const signal = controller.signal;
    const stopped = () => signal.aborted || !alive;

    try {
        const { openPptx } = await pptxDeck();
        const data = await file.arrayBuffer();

        if (stopped()) {
            return;
        }

        const result = await openPptx(data, undefined, signal);

        if (stopped()) {
            // Stopped while opening: nothing of this file stays.
            result.close();

            return;
        }

        opened.value = result;
        opening.value = false;
        deckLabel.value = baseName(file.name);

        if (limit.value === 0) {
            restart(t('authoring.slides.import.full'));

            return;
        }

        const shown = opened.value.visible;
        first.value = String(shown[0]!.number);
        last.value = String(shown[limit.value - 1]!.number);
        await render(shown.slice(0, limit.value));
    } catch (reason) {
        if (!stopped()) {
            restart(messageOf(reason));
        }
    } finally {
        busy.value = false;
        opening.value = false;
    }
}

async function render(chosen: OpenedPptx['visible']): Promise<void> {
    const file = opened.value;

    if (file === null || !alive) {
        return;
    }

    clearRows();
    busy.value = true;
    drawing.value = true;
    controller?.abort();
    controller = new AbortController();
    const signal = controller.signal;

    try {
        const { renderSlides } = await pptxDeck();
        const drawn = await renderSlides(
            file,
            chosen,
            undefined,
            (done, total) =>
                say(t('authoring.slides.pptx.rendering', { done: formatInteger(done), total: formatInteger(total) })),
            signal,
        );

        if (signal.aborted || !alive) {
            return;
        }

        rows.value = drawn.map((slide) => ({ ...slide, url: URL.createObjectURL(slide.blob), alt: '' }));
        say(t('authoring.slides.pptx.ready', { count: formatInteger(drawn.length) }));
    } catch (reason) {
        if (signal.aborted || !alive) {
            return;
        }

        if (file.visible.length > limit.value) {
            // Another, shorter range can still be chosen from the same file.
            error.value = messageOf(reason);
            say('');
        } else {
            restart(messageOf(reason));
        }
    } finally {
        busy.value = false;
        drawing.value = false;
    }
}

/** Shows another range of slides, never more than the import may take. */
async function showRange(): Promise<void> {
    const file = opened.value;
    rangeError.value = '';

    if (file === null) {
        return;
    }

    const from = Number(toLatinDigits(first.value.trim()));
    const to = Number(toLatinDigits(last.value.trim()));
    const chosen = file.visible.filter((slide) => slide.number >= from && slide.number <= to);

    if (
        !Number.isInteger(from) ||
        !Number.isInteger(to) ||
        from > to ||
        chosen.length === 0 ||
        chosen.length > limit.value
    ) {
        rangeError.value = t('authoring.slides.pptx.rangeInvalid', {
            count: formatInteger(limit.value),
            slides: formatInteger(file.slides.length),
        });

        return;
    }

    error.value = '';
    await render(chosen);
}

function insertText(row: SlideRow): void {
    row.alt = row.text;
    say(
        row.text === ''
            ? t('authoring.slides.pptx.noText', { slide: formatInteger(row.number) })
            : t('authoring.slides.pptx.textInserted', { slide: formatInteger(row.number) }),
    );
}

function fontsOf(fonts: string[]): string {
    return fonts.join(', ');
}

async function uploadSlides(): Promise<void> {
    const list = rows.value;

    if (list.length === 0 || busy.value) {
        return;
    }

    busy.value = true;
    error.value = '';
    const uploaded: ImportedPptxSlide[] = [];
    let failure = '';

    try {
        const { PPTX_SLIDE_HOLD } = await pptxDeck();

        for (const [position, row] of list.entries()) {
            say(
                t('authoring.slides.pptx.uploading', {
                    position: formatInteger(position + 1),
                    total: formatInteger(list.length),
                }),
            );
            const jpeg = row.blob.type === 'image/jpeg';
            const file = new File([row.blob], `slide-${row.number}.${jpeg ? 'jpg' : 'png'}`, {
                type: jpeg ? 'image/jpeg' : 'image/png',
            });
            const asset = await upload(
                file,
                t('authoring.slides.pptx.slideLabel', { deck: deckLabel.value, slide: formatInteger(row.number) }),
            );
            uploaded.push({
                visual_media_id: asset.id,
                alt: row.alt.trim(),
                caption: row.caption.trim(),
                hold: PPTX_SLIDE_HOLD,
            });
        }
    } catch (reason) {
        failure = t('authoring.slides.pptx.uploadFailed', {
            count: formatInteger(uploaded.length),
            reason: uploadRefusal(reason, t),
        });
    } finally {
        busy.value = false;
    }

    if (uploaded.length > 0) {
        emit('slides', uploaded);
    }

    if (failure !== '') {
        // The slides not yet sent stay for another try; those already added leave the list, so a retry
        // never adds them twice.
        say('');
        error.value = failure;
        list.slice(0, uploaded.length).forEach((row) => URL.revokeObjectURL(row.url));
        rows.value = list.slice(uploaded.length);

        return;
    }

    restart();
    await nextTick();
    fileInput.value?.focus();
}

onBeforeUnmount(() => {
    alive = false;
    reset();
});
</script>

<template>
    <section class="authoring-pdf authoring-pptx" :aria-labelledby="titleId" data-testid="pptx-importer">
        <h4 :id="titleId" class="authoring-pdf__title">{{ t('authoring.slides.pptx.title') }}</h4>
        <p class="p-field__hint">{{ t('authoring.slides.pptx.lede') }}</p>
        <p class="p-field__hint" data-testid="pptx-limits">{{ t('authoring.slides.pptx.limits') }}</p>

        <FormField
            v-slot="{ id, describedBy, invalid }"
            :label="t('authoring.slides.import.pptx')"
            :hint="t('authoring.slides.import.pptxHint')"
            :error="error"
        >
            <FileInput
                :id="id"
                ref="fileInput"
                name="slide_pptx"
                accept=".pptx,application/vnd.openxmlformats-officedocument.presentationml.presentation"
                testid="slide-import-pptx"
                :disabled="busy || disabled || cap <= 0"
                :described-by="describedBy"
                :invalid="invalid"
                @change="(_file, event) => choose(event)"
            />
        </FormField>
        <p class="authoring-slide-import__status" role="status" data-testid="pptx-status">{{ status }}</p>
        <div v-if="opening || drawing" class="p-actions">
            <button type="button" class="btn btn--ghost btn--sm" data-testid="pptx-stop" @click="stop">
                {{ t('authoring.slides.pptx.stop') }}
            </button>
        </div>

        <template v-if="opened">
            <p class="p-note">
                {{
                    t('authoring.slides.pptx.slides', {
                        slides: formatInteger(opened.slides.length),
                        count: formatInteger(limit),
                    })
                }}
                <template v-if="hiddenCount > 0">
                    {{ ' ' }}{{ t('authoring.slides.pptx.hidden', { count: formatInteger(hiddenCount) }) }}
                </template>
            </p>
            <form
                v-if="opened.visible.length > limit"
                class="authoring-pdf__range"
                novalidate
                @submit.prevent.stop="showRange"
            >
                <FormField v-slot="{ id }" :label="t('authoring.slides.pptx.first')" :error="rangeError">
                    <input :id="id" v-model="first" class="p-field__control" inputmode="numeric" maxlength="4" />
                </FormField>
                <FormField v-slot="{ id }" :label="t('authoring.slides.pptx.last')">
                    <input :id="id" v-model="last" class="p-field__control" inputmode="numeric" maxlength="4" />
                </FormField>
                <button type="submit" class="btn btn--ghost btn--sm" :disabled="busy">
                    {{ t('authoring.slides.pptx.showRange') }}
                </button>
            </form>

            <div
                v-if="legacySlides.length"
                :id="warningId"
                class="panel-alert panel-alert--warning"
                role="alert"
                data-testid="pptx-bijoy-warning"
            >
                <p class="panel-alert__title">{{ t('authoring.slides.pptx.bijoyTitle') }}</p>
                <p class="panel-alert__text">
                    {{
                        t('authoring.slides.pptx.bijoyText', {
                            slides: legacySlides.map((row) => formatInteger(row.number)).join(', '),
                            fonts: fontsOf(legacyFonts),
                        })
                    }}
                </p>
            </div>

            <ol v-if="rows.length" class="authoring-pdf__pages" :aria-label="t('authoring.slides.pptx.previewLabel')">
                <li
                    v-for="row in rows"
                    :key="row.number"
                    class="authoring-pdf__page"
                    data-testid="pptx-slide"
                    :data-slide="row.number"
                    :data-legacy="row.legacyFonts.length || row.notesLegacyFonts.length ? 'true' : undefined"
                >
                    <img class="authoring-pdf__thumb" :src="row.url" alt="" :width="row.width" :height="row.height" />
                    <div class="authoring-pdf__fields">
                        <p class="authoring-check__entry-title">
                            {{ t('authoring.slides.pptx.slide', { slide: formatInteger(row.number) }) }}
                        </p>
                        <p
                            v-if="row.legacyFonts.length"
                            class="p-note authoring-pptx__legacy"
                            data-testid="pptx-legacy-text"
                        >
                            {{ t('authoring.slides.pptx.bijoySlide', { fonts: fontsOf(row.legacyFonts) }) }}
                        </p>
                        <p
                            v-if="row.notesLegacyFonts.length"
                            class="p-note authoring-pptx__legacy"
                            data-testid="pptx-legacy-notes"
                        >
                            {{ t('authoring.slides.pptx.bijoyNotes', { fonts: fontsOf(row.notesLegacyFonts) }) }}
                        </p>
                        <p
                            v-if="row.outsidePictures > 0"
                            class="p-note authoring-pptx__outside"
                            data-testid="pptx-outside-pictures"
                        >
                            {{
                                t('authoring.slides.pptx.outsidePictures', {
                                    count: formatInteger(row.outsidePictures),
                                })
                            }}
                        </p>
                        <FormField
                            v-slot="{ id, describedBy }"
                            :label="t('authoring.slides.pptx.caption')"
                            :hint="
                                row.captionCut
                                    ? t('authoring.slides.pptx.captionCut')
                                    : row.notes === ''
                                      ? t('authoring.slides.pptx.noNotes')
                                      : t('authoring.slides.pptx.captionHint')
                            "
                        >
                            <textarea
                                :id="id"
                                v-model="row.caption"
                                class="p-field__control authoring-textarea"
                                :name="`pptx-slide-${row.number}-caption`"
                                :maxlength="CAPTION_MAX"
                                lang="bn"
                                :aria-describedby="describedBy"
                            ></textarea>
                        </FormField>
                        <FormField
                            v-slot="{ id, describedBy }"
                            :label="t('authoring.slides.alt')"
                            :hint="t('authoring.slides.altHint')"
                        >
                            <textarea
                                :id="id"
                                v-model="row.alt"
                                class="p-field__control authoring-textarea"
                                :name="`pptx-slide-${row.number}-alt`"
                                :maxlength="ALT_MAX"
                                lang="bn"
                                :aria-describedby="describedBy"
                            ></textarea>
                        </FormField>
                        <button
                            type="button"
                            class="btn btn--ghost btn--sm"
                            data-action="insert-slide-text"
                            :aria-label="
                                t('authoring.slides.pptx.insertTextNamed', { slide: formatInteger(row.number) })
                            "
                            @click="insertText(row)"
                        >
                            {{ t('authoring.slides.pptx.insertText') }}
                        </button>
                    </div>
                </li>
            </ol>

            <div v-if="rows.length" class="p-actions">
                <button
                    type="button"
                    class="btn btn--brand btn--sm"
                    data-testid="pptx-upload"
                    :disabled="busy"
                    :aria-busy="busy ? 'true' : undefined"
                    :aria-describedby="legacySlides.length ? warningId : undefined"
                    @click="uploadSlides"
                >
                    {{ busy ? t('authoring.uploader.uploading') : t('authoring.slides.pptx.upload') }}
                </button>
                <button type="button" class="btn btn--ghost btn--sm" :disabled="busy" @click="cancel">
                    {{ t('panel.common.cancel') }}
                </button>
            </div>
        </template>
    </section>
</template>
