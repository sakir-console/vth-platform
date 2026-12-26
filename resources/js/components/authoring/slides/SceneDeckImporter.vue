<script setup lang="ts">
/**
 * The one-button PowerPoint upload (owner decision O-16, docs/interactive-slides.md): "PowerPoint ফাইল বেছে নিন".
 * The chosen `.pptx` is opened and converted in this browser into interactive slides (a picture of what is always
 * shown, pictures of what PowerPoint animates or hides, the areas a child taps and what they do); its pictures
 * go through the media library like any other picture, and the finished slides are handed to the row. There is
 * nothing else to fill in: no captions, descriptions, kinds or times.
 *
 * While it works, one status line says where it is ("স্লাইড ৩ / ১২ তৈরি হচ্ছে…", then the pictures) and a
 * button stops it; a screen reader hears the phase and every tenth of the work, not every picture. The result is a
 * read-only strip of the slides, the converter's notes in plain words (what was left out is said honestly, one
 * line for each kind of note with the slides it happened on), and one secondary button to replace the file. A
 * refused file or a failed upload says why and leaves what was there before untouched; pictures that were stored
 * before a failure or a stop are not sent again when the file is chosen again. The converter and the uploader are
 * loaded only when a file is chosen (they bring the PowerPoint renderer along). If they cannot be loaded, or the
 * file cannot be read from the device, that is said in its own words and "Try again" repeats the same file.
 *
 * While it works it tells the page (the import gate): Save and the workflow actions wait for it, and an import that
 * has to leave the page before it ends is reported, never dropped without a word. A refresher or a practice set
 * holds at most 12 slides, and every slide of a deck counts (`maxSlides`): a longer deck is refused once it has been
 * converted, before any picture is stored.
 *
 * The same component serves both languages: English is all or nothing (D-187), so its picker is this picker; the
 * words the converter writes itself ("Next slide", "Slide 3") are in the language of the deck.
 */
import { computed, inject, nextTick, onBeforeUnmount, reactive, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';

import type { Locale } from '@/api/contentTypes';
import { type ConversionNote, resolveSceneMedia, SCENE_LIMITS, type Scene } from '@/components/slides/scene/types';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { LOCALE_TAGS } from '@/i18n';

import { IMPORT_GATE } from '../importGate';
import { MEDIA_INDEX } from '../media';
import { describeScenePath } from '../paths';
import type { SceneConvertErrorKind } from './scene/errors';
import type { SceneFallbackTexts } from './scene/model';
import SceneDeckStrip from './SceneDeckStrip.vue';
import { formatSlideList, groupNotes, keyNumber, type NoteGroup } from './sceneSummary';
import { extensionOf, pictureInflight, pictureSession, uploadRefusal, useSlideUpload } from './uploads';

export interface ConvertedScene {
    scene: Scene;
    notes: ConversionNote[];
}

/** The converter's error kinds, and where each is worded. */
const ERROR_KEYS: Record<string, string> = {
    SceneNotPptx: 'authoring.scene.errors.SceneNotPptx',
    SceneLegacy: 'authoring.scene.errors.SceneLegacy',
    SceneTooLarge: 'authoring.scene.errors.SceneTooLarge',
    SceneMacro: 'authoring.scene.errors.SceneMacro',
    SceneUnreadable: 'authoring.scene.errors.SceneUnreadable',
    SceneNoSlides: 'authoring.scene.errors.SceneNoSlides',
    // More than 40 slides.
    SceneTooMany: 'authoring.scene.errors.SceneTooMany',
    // More than 150 different pictures: too many moving or hidden parts.
    SceneTooManyPictures: 'authoring.scene.errors.SceneTooManyPictures',
    SceneSlideFailed: 'authoring.scene.errors.SceneSlideFailed',
    SceneCancelled: 'authoring.scene.errors.SceneCancelled',
    // The code that opens PowerPoint files did not load; the file itself could not be read from the device.
    SceneToolsUnavailable: 'authoring.scene.errors.SceneToolsUnavailable',
    SceneFileNotRead: 'authoring.scene.errors.SceneFileNotRead',
};
/** The refusals where the file is not to blame: the same file can be tried again with one button. */
const RETRYABLE = new Set(['SceneToolsUnavailable', 'SceneFileNotRead']);

/**
 * A refusal found before the converter has run, in the converter's own shape (a `kind`, which `messageOf` reads).
 * The converter's error class stays out of this file: only `import()` and `import type` may name that folder, so
 * the code that opens PowerPoint files is no part of the Studio's first load.
 */
function loadRefusal(kind: Extract<SceneConvertErrorKind, 'SceneToolsUnavailable' | 'SceneFileNotRead'>): Error {
    return Object.assign(new Error(kind), { name: kind, kind, slide: null });
}
const PPTX_MAX_BYTES = 30 * 1024 * 1024;
const LEGACY_EXTENSIONS = new Set(['ppt', 'pps', 'pot']);
const MACRO_EXTENSIONS = new Set(['pptm', 'ppsm', 'potm']);
/** How many shapes a note names before "and N more". */
const SUBJECTS_SHOWN = 6;

const props = withDefaults(
    defineProps<{
        lang: Locale;
        /** The scene this language has now, or null before a file was chosen. */
        scene: Scene | null;
        /** What the converter said about the file the scene came from (empty after a reload). */
        notes?: readonly ConversionNote[];
        /** The document path of the scene (`slides.primary.0.translations.bn.scene`): the error summary focuses it. */
        path?: string;
        errors?: Record<string, string>;
        disabled?: boolean;
        /**
         * The most slides this way of explaining may hold (12 for a refresher or a practice set, where every slide of
         * a deck counts), or null for the general limit. Only the Bangla deck counts for it, as on the server.
         */
        maxSlides?: number | null;
    }>(),
    { notes: () => [], path: undefined, errors: () => ({}), disabled: false, maxSlides: null },
);
const emit = defineEmits<{ converted: [result: ConvertedScene] }>();

const { t, te } = useI18n();
const { formatInteger } = useLocaleFormat();
const upload = useSlideUpload();
const hintId = useId();
const errorId = useId();
const notesId = useId();
/** The editor's media index, whose page remembers which pictures a failed import already stored. */
const mediaIndex = inject(MEDIA_INDEX, null);
const ownSession = {};
/** The page's import gate: it waits for this importer, and it is told when this one has to leave while working. */
const gate = inject(IMPORT_GATE, null);

type Phase = 'idle' | 'reading' | 'converting' | 'uploading';

const phase = ref<Phase>('idle');
const progress = reactive({ slide: 0, slides: 0, done: 0, pictures: 0 });
const error = ref('');
const outcome = ref('');
/** What a screen reader hears: the phase and every tenth of the work, then the result. */
const announcement = ref('');
/** The file to try again, after a failure that was not the file's fault. */
const retryFile = ref<File | null>(null);
const input = ref<HTMLInputElement | null>(null);
const pick = ref<HTMLButtonElement | null>(null);
const cancelButton = ref<HTMLButtonElement | null>(null);
/** Stops the work under way (Stop, or leaving the page). */
let controller: AbortController | null = null;
/** False once the importer has left the page: work still under way then stops and drops what it made. */
let alive = true;
let announced = { phase: '', tenth: -1 };

const busy = computed(() => phase.value !== 'idle');
/** No new file while the page saves or runs a workflow action: its answer replaces the draft. */
const blocked = computed(() => props.disabled || gate?.locked === true);
let counted = false;
watch(
    busy,
    (working) => {
        if (gate !== null && working !== counted) {
            counted = working;
            gate.working += working ? 1 : -1;
        }
    },
    { flush: 'sync' },
);
const groups = computed(() => groupNotes(props.notes));
/** The number the author knows slide `index` of the scene by: its place in the PowerPoint file. */
const slideNumberOf = (index: number): number => {
    const key = props.scene?.slides[index]?.key;

    return (key === undefined ? null : keyNumber(key)) ?? index + 1;
};
/** Errors the save or the server put on this scene: the scene itself, or a slide and a part inside it. */
const problems = computed(() => {
    const path = props.path;

    if (path === undefined) {
        return [];
    }

    const lines = new Set<string>();

    for (const [key, message] of Object.entries(props.errors)) {
        if (key === path) {
            lines.add(message);
        } else if (key.startsWith(`${path}.`)) {
            const where = describeScenePath(key.slice(path.length + 1).split('.'), t, formatInteger, slideNumberOf);
            lines.add(where.length > 0 ? t('authoring.scene.problem', { where: where.join(' · '), message }) : message);
        }
    }

    return [...lines];
});
const describedBy = computed(
    () =>
        [props.scene === null ? hintId : '', error.value !== '' ? errorId : ''].filter(Boolean).join(' ') || undefined,
);

const status = computed(() => {
    switch (phase.value) {
        case 'reading':
            return t('authoring.scene.reading');
        case 'converting':
            return progress.slide > 0 && progress.slides > 0
                ? t('authoring.scene.converting', {
                      slide: formatInteger(progress.slide),
                      total: formatInteger(progress.slides),
                  })
                : t('authoring.scene.reading');
        case 'uploading':
            return t('authoring.scene.uploading', {
                done: formatInteger(progress.done),
                total: formatInteger(progress.pictures),
            });
        default:
            return outcome.value;
    }
});
/** The bar: slides while converting, pictures while uploading, none (unknown length) while opening. */
const bar = computed(() => {
    if (phase.value === 'converting' && progress.slides > 0) {
        return { max: progress.slides, value: progress.slide };
    }

    if (phase.value === 'uploading' && progress.pictures > 0) {
        return { max: progress.pictures, value: progress.done };
    }

    return null;
});

/** Tells a screen reader where the work is, when the phase changes and at every tenth of it. */
function announceProgress(at: Phase, done: number, total: number, text: string): void {
    const tenth = total > 0 ? Math.floor((Math.min(done, total) * 10) / total) : 0;

    if (announced.phase !== at || announced.tenth !== tenth) {
        announced = { phase: at, tenth };
        announcement.value = text;
    }
}

/** Where a note happened, in words: the whole file, one slide, or "6 slides (1–3, 5, 8)". */
function whereOf(group: NoteGroup): string {
    if (group.slides.length === 0) {
        return t('authoring.scene.noteDeck');
    }

    if (group.slides.length === 1) {
        return t('authoring.scene.noteSlide', { slide: formatInteger(group.slides[0]!) });
    }

    return t('authoring.scene.noteSlides', {
        count: formatInteger(group.slides.length),
        slides: formatSlideList(group.slides, formatInteger),
    });
}

function sentenceOf(group: NoteGroup): string {
    const key = `authoring.scene.notes.${group.code}`;

    return te(key) ? t(key) : t('authoring.scene.notes.unknown');
}

/** The shapes a note names, as the author knows them: "‘Oval 7’ (slide 2), ‘Freeform 5’ (slide 4) and 3 more". */
function whichOf(group: NoteGroup): string {
    const items = group.subjects
        .slice(0, SUBJECTS_SHOWN)
        .map(({ slide, subject }) =>
            slide === null
                ? t('authoring.scene.noteWhichName', { subject })
                : t('authoring.scene.noteWhichItem', { subject, slide: formatInteger(slide) }),
        );
    const more = group.subjects.length - items.length;
    const list =
        more > 0
            ? `${items.join(', ')} ${t('authoring.scene.noteMore', { count: formatInteger(more) })}`
            : items.join(', ');

    return t('authoring.scene.noteWhich', { list });
}

/**
 * The words the converter writes itself when the file has none ("Next slide", "Slide 3"), in the language of the
 * deck, not of the page: a Bangla deck is read in Bangla and its numbers are Bangla digits.
 */
function fallbackTexts(): SceneFallbackTexts {
    const options = { locale: props.lang };
    const word = (key: string) => t(`authoring.scene.fallback.${key}`, {}, options);
    const digits = new Intl.NumberFormat(LOCALE_TAGS[props.lang].intl, {
        useGrouping: false,
        maximumFractionDigits: 0,
    });

    return {
        button: word('button'),
        next: word('next'),
        // The converter fills in the number.
        slideNumber: t('authoring.scene.fallback.slideNumber', { n: '{n}' }, options),
        picture: t('authoring.scene.fallback.picture', { n: '{n}' }, options),
        jumps: {
            previous: word('previous'),
            first: word('first'),
            last: word('last'),
            back: word('back'),
            end: word('end'),
        },
        formatNumber: (n) => digits.format(n),
    };
}

/** The wording of why a file or an import was refused. */
function messageOf(reason: unknown): string {
    const kind = (reason as { kind?: unknown } | null)?.kind;
    const slide = (reason as { slide?: unknown } | null)?.slide;

    if (typeof kind === 'string' && kind in ERROR_KEYS) {
        if (kind === 'SceneSlideFailed' && typeof slide !== 'number') {
            return t('authoring.scene.errors.SceneSlideFailedAny');
        }

        return t(ERROR_KEYS[kind]!, {
            slide: typeof slide === 'number' ? formatInteger(slide) : '',
            count: formatInteger(kind === 'SceneTooManyPictures' ? SCENE_LIMITS.media : SCENE_LIMITS.slides),
        });
    }

    return t('authoring.scene.errors.SceneUnreadable');
}

/** Why a file is not even opened, judged by its name and size alone; null when it may be. */
function refusalFor(file: File): string | null {
    const extension = extensionOf(file.name);

    if (LEGACY_EXTENSIONS.has(extension)) {
        return t('authoring.scene.errors.SceneLegacy');
    }

    if (MACRO_EXTENSIONS.has(extension)) {
        return t('authoring.scene.errors.SceneMacro');
    }

    if (extension !== 'pptx') {
        return t('authoring.scene.errors.SceneNotPptx');
    }

    return file.size > PPTX_MAX_BYTES ? t('authoring.scene.errors.SceneTooLarge') : null;
}

/**
 * One converted picture into the media library; the answer is the media asset's id. The label is the picture's
 * number only: nothing from the file, not even its name, is stored with it.
 */
async function uploadPicture(blob: Blob, label: string, signal?: AbortSignal): Promise<string> {
    const jpeg = blob.type === 'image/jpeg';
    const file = new File([blob], `slide.${jpeg ? 'jpg' : 'png'}`, { type: jpeg ? 'image/jpeg' : 'image/png' });
    const asset = await upload(file, label, signal);

    return asset.id;
}

function open(): void {
    input.value?.click();
}

function cancel(): void {
    controller?.abort();
}

function choose(event: Event): void {
    const target = event.target as HTMLInputElement;
    const file = target.files?.[0] ?? null;
    target.value = '';
    void start(file);
}

/** "Try again" after a failure that was not the file's fault: the same file, without opening the chooser. */
function retry(): void {
    void start(retryFile.value);
}

async function start(file: File | null): Promise<void> {
    error.value = '';
    outcome.value = '';
    retryFile.value = null;

    if (file === null || busy.value || blocked.value) {
        return;
    }

    const refusal = refusalFor(file);

    if (refusal !== null) {
        error.value = refusal;
        await nextTick();
        pick.value?.focus();

        return;
    }

    controller = new AbortController();
    const signal = controller.signal;
    /** Set when this run has ended: a picture or a slide that reports late is not told to anybody. */
    let settled = false;
    const stopped = () => signal.aborted || !alive || settled;

    phase.value = 'reading';
    progress.slide = 0;
    progress.slides = 0;
    announced = { phase: '', tenth: -1 };
    announceProgress('reading', 0, 0, t('authoring.scene.reading'));
    await nextTick();
    cancelButton.value?.focus();

    try {
        const [converter, uploader] = await Promise.all([import('./scene/convert'), import('./scene/upload')]).catch(
            () => {
                throw loadRefusal('SceneToolsUnavailable');
            },
        );
        const data = await file.arrayBuffer().catch(() => {
            throw loadRefusal('SceneFileNotRead');
        });

        if (stopped()) {
            return;
        }

        const conversion = await converter.convertPptxToScene(data, {
            signal,
            texts: fallbackTexts(),
            onProgress: ({ slide, total }) => {
                if (!stopped()) {
                    phase.value = 'converting';
                    progress.slide = slide;
                    progress.slides = total;

                    if (slide > 0 && total > 0) {
                        announceProgress(
                            'converting',
                            slide,
                            total,
                            t('authoring.scene.converting', {
                                slide: formatInteger(slide),
                                total: formatInteger(total),
                            }),
                        );
                    }
                }
            },
        });

        if (stopped()) {
            return;
        }

        // Every slide of a deck counts toward a refresher's or a practice set's limit. Said before any picture is
        // stored: the server holds the same limit and has the last word.
        const slideCount = conversion.draft.slides.length;

        if (props.lang === 'bn' && props.maxSlides !== null && slideCount > props.maxSlides) {
            error.value = t('authoring.scene.errors.SceneKindLimit', {
                count: formatInteger(slideCount),
                max: formatInteger(props.maxSlides),
            });

            return;
        }

        progress.done = 0;
        progress.pictures = conversion.images.length;
        phase.value = 'uploading';
        announceProgress(
            'uploading',
            0,
            progress.pictures,
            t('authoring.scene.uploading', { done: formatInteger(0), total: formatInteger(progress.pictures) }),
        );
        const uploaded = await uploader.uploadSceneImages(conversion.images, uploadPicture, {
            signal,
            session: pictureSession(mediaIndex ?? ownSession),
            inflight: pictureInflight(mediaIndex ?? ownSession),
            label: (_image, index) => t('authoring.scene.pictureLabel', { n: formatInteger(index + 1) }),
            onProgress: (done, total) => {
                if (!stopped()) {
                    progress.done = done;
                    announceProgress(
                        'uploading',
                        done,
                        total,
                        t('authoring.scene.uploading', { done: formatInteger(done), total: formatInteger(total) }),
                    );
                }
            },
        });

        if (stopped()) {
            return;
        }

        const scene = resolveSceneMedia(conversion.draft, uploaded);
        outcome.value = t('authoring.scene.ready', { count: formatInteger(scene.slides.length) });
        emit('converted', { scene, notes: conversion.notes });
    } catch (reason) {
        if (!alive) {
            return;
        }

        if (signal.aborted || (reason as { kind?: unknown } | null)?.kind === 'SceneCancelled') {
            // Said below, once the work has ended.
            controller?.abort();
        } else if (typeof (reason as { kind?: unknown } | null)?.kind === 'string') {
            error.value = messageOf(reason);
            retryFile.value = RETRYABLE.has((reason as { kind: string }).kind) ? file : null;
        } else {
            // Not the converter's own refusal: the pictures could not be stored, or something unforeseen happened.
            const stored = uploadRefusal(reason, t);
            error.value =
                phase.value === 'uploading'
                    ? t('authoring.scene.errors.SceneUploadFailed', { reason: stored })
                    : t('authoring.scene.errors.SceneUnreadable');
        }
    } finally {
        settled = true;

        if (alive) {
            if (signal.aborted && error.value === '') {
                outcome.value = t('authoring.scene.cancelled');
            }

            phase.value = 'idle';
            controller = null;
            // The result is what a screen reader hears last; an error has its own alert.
            announcement.value = error.value === '' ? outcome.value : '';
            await nextTick();

            if (document.activeElement === document.body || document.activeElement === cancelButton.value) {
                pick.value?.focus();
            }
        }
    }
}

onBeforeUnmount(() => {
    alive = false;
    controller?.abort();

    // Still working when the importer has to leave (its row was removed, the way of explaining was switched, the
    // page was reloaded): the page says so. Nothing is handed over.
    if (gate !== null && counted) {
        counted = false;
        gate.working -= 1;
        gate.dropped += 1;
    }
});

defineExpose({ focus: () => pick.value?.focus() });
</script>

<template>
    <div class="authoring-scene" data-testid="scene-importer" :data-lang="lang" :data-state="phase">
        <input
            ref="input"
            class="sr-only"
            type="file"
            tabindex="-1"
            aria-hidden="true"
            :name="`scene_pptx_${lang}`"
            accept=".pptx,application/vnd.openxmlformats-officedocument.presentationml.presentation"
            data-testid="scene-file"
            :disabled="busy || blocked"
            @change="choose"
        />

        <p v-if="scene === null" :id="hintId" class="p-field__hint" data-testid="scene-lede">
            {{ t('authoring.scene.lede') }} {{ t('authoring.scene.limits') }}
        </p>
        <p v-else class="p-field__hint">{{ t('authoring.scene.replaceHint') }}</p>

        <div class="p-actions authoring-scene__actions">
            <button
                ref="pick"
                type="button"
                class="btn authoring-scene__pick"
                :class="scene === null ? 'btn--brand' : 'btn--ghost'"
                :disabled="busy || blocked"
                :data-path="path"
                :data-action="scene === null ? 'choose-scene' : 'replace-scene'"
                data-testid="scene-pick"
                :aria-describedby="describedBy"
                :aria-invalid="error !== '' || problems.length > 0 ? 'true' : undefined"
                @click="open"
            >
                {{ scene === null ? t('authoring.scene.choose') : t('authoring.scene.replace') }}
            </button>
            <button
                v-if="retryFile !== null && !busy"
                type="button"
                class="btn btn--ghost authoring-scene__retry"
                :disabled="blocked"
                data-testid="scene-retry"
                @click="retry"
            >
                {{ t('panel.common.retry') }}
            </button>
            <button
                v-if="busy"
                ref="cancelButton"
                type="button"
                class="btn btn--ghost authoring-scene__cancel"
                data-testid="scene-cancel"
                @click="cancel"
            >
                {{ t('panel.common.cancel') }}
            </button>
        </div>

        <!-- What the eyes read changes with every slide and picture; what a screen reader hears is the announcement. -->
        <p class="authoring-scene__status" aria-hidden="true" data-testid="scene-status">{{ status }}</p>
        <p class="sr-only" role="status" data-testid="scene-announce">{{ announcement }}</p>
        <progress
            v-if="busy"
            class="authoring-scene__bar"
            aria-hidden="true"
            :max="bar?.max"
            :value="bar?.value"
        ></progress>

        <p v-if="error" :id="errorId" class="p-field__error" role="alert" data-testid="scene-error">{{ error }}</p>
        <ul v-if="problems.length" class="authoring-block__errors" data-testid="scene-problems">
            <li v-for="message in problems" :key="message" class="p-field__error">{{ message }}</li>
        </ul>

        <template v-if="scene !== null">
            <SceneDeckStrip :scene="scene" :notes="notes" :lang="lang" />

            <section
                v-if="groups.length"
                class="authoring-scene-notes"
                :aria-labelledby="notesId"
                data-testid="scene-notes"
            >
                <h4 :id="notesId" class="authoring-scene-notes__title">{{ t('authoring.scene.notesTitle') }}</h4>
                <ul class="authoring-scene-notes__list">
                    <li
                        v-for="group in groups"
                        :key="`${group.level}|${group.code}|${group.slides.length > 0}`"
                        class="authoring-scene-notes__note"
                        :data-code="group.code"
                        :data-level="group.level"
                        data-testid="scene-note"
                    >
                        <strong class="authoring-scene-notes__level">{{
                            t(`authoring.scene.levels.${group.level}`)
                        }}</strong>
                        <span class="authoring-scene-notes__where">{{ ` ${whereOf(group)}` }}</span
                        >{{ sentenceOf(group) }}
                        <span v-if="group.subjects.length" class="authoring-scene-notes__which">{{
                            whichOf(group)
                        }}</span>
                    </li>
                </ul>
            </section>
        </template>
    </div>
</template>
