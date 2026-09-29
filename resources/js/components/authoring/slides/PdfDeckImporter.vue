<script setup lang="ts">
/**
 * "PDF থেকে স্লাইড" (D-189, §5.10): the chosen PDF is opened and drawn in the
 * browser, page by page, as JPEG pictures shown here with an alt text field
 * each; "আপলোড করুন" then uploads the pages one by one as ordinary pictures
 * and adds one picture slide per page (8 seconds each), as a draft change the
 * author saves. The PDF itself never leaves the browser, and `pdfDeck.ts`
 * (with pdf.js) is loaded only once a PDF is chosen. One import takes at most
 * as many pages as the deck still has room for. A second PDF with the same
 * number of pages can supply the English pictures of the deck's slides.
 */
import { computed, nextTick, onBeforeUnmount, ref, shallowRef, useId } from 'vue';
import { useI18n } from 'vue-i18n';

import FileInput from '@/components/panel/FileInput.vue';
import FormField from '@/components/panel/FormField.vue';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { toLatinDigits } from '@/utils/digits';

import type { OpenedPdf, PdfErrorName, RenderedPage } from './pdfDeck';
import { baseName, uploadRefusal, useSlideUpload } from './uploads';

export interface ImportedPage {
    visual_media_id: string;
    alt: string;
    hold: number;
}

interface PageRow extends RenderedPage {
    url: string;
    alt: string;
}

const ERROR_KEYS: Record<PdfErrorName, string> = {
    PdfTooLarge: 'authoring.slides.pdfTooLarge',
    PdfEncrypted: 'authoring.slides.pdfEncrypted',
    PdfUnreadable: 'authoring.slides.pdfUnreadable',
    PdfPageTimeout: 'authoring.slides.pdfPageTimeout',
    PdfPageFailed: 'authoring.slides.pdfPageFailed',
};
const PDF_MAX_BYTES = 20 * 1024 * 1024;

const props = withDefaults(defineProps<{ cap: number; slideCount: number; disabled?: boolean }>(), {
    disabled: false,
});
const emit = defineEmits<{ pages: [pages: ImportedPage[]]; english: [pages: ImportedPage[]] }>();

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();
const upload = useSlideUpload();
const titleId = useId();
const targetName = useId();

const target = ref<'new' | 'english'>('new');
const opened = shallowRef<OpenedPdf | null>(null);
const deckLabel = ref('');
const pages = ref<PageRow[]>([]);
const first = ref('1');
const last = ref('1');
const error = ref('');
const rangeError = ref('');
const status = ref('');
const busy = ref(false);
const fileInput = ref<InstanceType<typeof FileInput> | null>(null);

type PdfDeckModule = typeof import('./pdfDeck');
let deck: PdfDeckModule | null = null;

/** Loads `pdfDeck.ts` (and through it pdf.js) the first time a PDF is chosen. */
async function pdfDeck(): Promise<PdfDeckModule> {
    deck ??= await import('./pdfDeck');

    return deck;
}

/** How many pages this import may take: the deck's room for new slides, or exactly its slides for English. */
const limit = computed(() => {
    const count = opened.value?.numPages ?? 0;

    return target.value === 'english' ? count : Math.max(0, Math.min(count, props.cap));
});

function say(message: string): void {
    status.value = '';
    void nextTick(() => {
        status.value = message;
    });
}

function messageOf(reason: unknown): string {
    const name = (reason as { name?: unknown } | null)?.name;
    const page = (reason as { page?: unknown } | null)?.page;

    if (typeof name === 'string' && name in ERROR_KEYS) {
        return t(ERROR_KEYS[name as PdfErrorName], { page: typeof page === 'number' ? formatInteger(page) : '' });
    }

    return t('authoring.slides.pdfUnreadable');
}

function clearPages(): void {
    pages.value.forEach((page) => URL.revokeObjectURL(page.url));
    pages.value = [];
}

async function reset(): Promise<void> {
    clearPages();
    await opened.value?.document.destroy().catch(() => undefined);
    opened.value = null;
}

async function choose(event: Event): Promise<void> {
    const input = event.target as HTMLInputElement;
    const file = input.files?.[0] ?? null;
    input.value = '';
    error.value = '';
    rangeError.value = '';
    await reset();

    if (file === null) {
        return;
    }

    if (!/\.pdf$/i.test(file.name)) {
        error.value = t('authoring.slides.pdfNotPdf');

        return;
    }

    if (file.size > PDF_MAX_BYTES) {
        error.value = t('authoring.slides.pdfTooLarge');

        return;
    }

    busy.value = true;
    say(t('authoring.slides.pdf.opening'));

    try {
        const { openPdf } = await pdfDeck();
        opened.value = await openPdf(await file.arrayBuffer());
        deckLabel.value = baseName(file.name);

        if (target.value === 'english' && opened.value.numPages !== props.slideCount) {
            error.value = t('authoring.slides.pdf.englishCount', {
                pages: formatInteger(opened.value.numPages),
                slides: formatInteger(props.slideCount),
            });
            await reset();

            return;
        }

        first.value = '1';
        last.value = String(Math.max(1, limit.value));

        if (limit.value === 0) {
            error.value = t('authoring.slides.import.full');

            return;
        }

        await render(1, limit.value);
    } catch (reason) {
        error.value = messageOf(reason);
        say('');
        await reset();
    } finally {
        busy.value = false;
    }
}

async function render(from: number, to: number): Promise<void> {
    const pdf = opened.value;

    if (pdf === null) {
        return;
    }

    clearPages();
    busy.value = true;

    try {
        const { renderPages } = await pdfDeck();
        const rendered = await renderPages(pdf.document, { first: from, last: to }, undefined, (done, total) =>
            say(t('authoring.slides.pdf.rendering', { done: formatInteger(done), total: formatInteger(total) })),
        );
        pages.value = rendered.map((page) => ({ ...page, url: URL.createObjectURL(page.blob), alt: '' }));
        say(t('authoring.slides.pdf.ready', { count: formatInteger(rendered.length) }));
    } catch (reason) {
        error.value = messageOf(reason);
        say('');
    } finally {
        busy.value = false;
    }
}

/** Shows another range of pages, never more than the import may take. */
async function showRange(): Promise<void> {
    const pdf = opened.value;
    rangeError.value = '';

    if (pdf === null) {
        return;
    }

    const from = Number(toLatinDigits(first.value.trim()));
    const to = Number(toLatinDigits(last.value.trim()));

    if (
        !Number.isInteger(from) ||
        !Number.isInteger(to) ||
        from < 1 ||
        to > pdf.numPages ||
        from > to ||
        to - from + 1 > limit.value
    ) {
        rangeError.value = t('authoring.slides.pdf.rangeInvalid', {
            count: formatInteger(limit.value),
            pages: formatInteger(pdf.numPages),
        });

        return;
    }

    await render(from, to);
}

async function insertText(row: PageRow): Promise<void> {
    const pdf = opened.value;

    if (pdf === null) {
        return;
    }

    try {
        const { pageText } = await pdfDeck();
        const text = await pageText(await pdf.document.getPage(row.page));
        row.alt = text;
        say(
            text === ''
                ? t('authoring.slides.pdf.noText', { page: formatInteger(row.page) })
                : t('authoring.slides.pdf.textInserted', { page: formatInteger(row.page) }),
        );
    } catch {
        say(t('authoring.slides.pdf.noText', { page: formatInteger(row.page) }));
    }
}

async function uploadPages(): Promise<void> {
    const rows = pages.value;

    if (rows.length === 0 || busy.value) {
        return;
    }

    busy.value = true;
    error.value = '';
    const done: ImportedPage[] = [];

    try {
        const { PDF_SLIDE_HOLD } = await pdfDeck();

        for (const [position, row] of rows.entries()) {
            say(
                t('authoring.slides.pdf.uploading', {
                    position: formatInteger(position + 1),
                    total: formatInteger(rows.length),
                }),
            );
            const file = new File([row.blob], `page-${row.page}.jpg`, { type: 'image/jpeg' });
            const asset = await upload(
                file,
                t('authoring.slides.pdf.pageLabel', { deck: deckLabel.value, page: formatInteger(row.page) }),
            );
            done.push({ visual_media_id: asset.id, alt: row.alt.trim(), hold: PDF_SLIDE_HOLD });
        }
    } catch (reason) {
        error.value = t('authoring.slides.pdf.uploadFailed', {
            count: formatInteger(done.length),
            reason: uploadRefusal(reason, t),
        });
    } finally {
        busy.value = false;
    }

    if (done.length > 0) {
        if (target.value === 'english') {
            emit('english', done);
        } else {
            emit('pages', done);
        }
    }

    if (error.value === '') {
        await reset();
        await nextTick();
        fileInput.value?.focus();
    }
}

onBeforeUnmount(() => {
    void reset();
});
</script>

<template>
    <section class="authoring-pdf" :aria-labelledby="titleId" data-testid="pdf-importer">
        <h4 :id="titleId" class="authoring-pdf__title">{{ t('authoring.slides.pdf.title') }}</h4>
        <p class="p-field__hint">{{ t('authoring.slides.pdf.lede') }}</p>

        <fieldset v-if="slideCount > 0" class="p-choice">
            <legend>{{ t('authoring.slides.pdf.target') }}</legend>
            <label>
                <input v-model="target" type="radio" :name="targetName" value="new" :disabled="busy" />
                <span>{{ t('authoring.slides.pdf.targetNew') }}</span>
            </label>
            <label>
                <input v-model="target" type="radio" :name="targetName" value="english" :disabled="busy" />
                <span>{{ t('authoring.slides.pdf.targetEnglish', { count: formatInteger(slideCount) }) }}</span>
            </label>
        </fieldset>

        <FormField
            v-slot="{ id, describedBy, invalid }"
            :label="t('authoring.slides.import.pdf')"
            :hint="t('authoring.slides.import.pdfHint')"
            :error="error"
        >
            <FileInput
                :id="id"
                ref="fileInput"
                name="slide_pdf"
                accept=".pdf,application/pdf"
                testid="slide-import-pdf"
                :disabled="busy || disabled || (target === 'new' && cap <= 0)"
                :described-by="describedBy"
                :invalid="invalid"
                @change="(_file, event) => choose(event)"
            />
        </FormField>
        <p class="authoring-slide-import__status" role="status">{{ status }}</p>

        <template v-if="opened">
            <p class="p-note">
                {{
                    t('authoring.slides.pdf.pages', {
                        pages: formatInteger(opened.numPages),
                        count: formatInteger(limit),
                    })
                }}
            </p>
            <form
                v-if="target === 'new' && opened.numPages > limit"
                class="authoring-pdf__range"
                novalidate
                @submit.prevent.stop="showRange"
            >
                <FormField v-slot="{ id }" :label="t('authoring.slides.pdf.first')" :error="rangeError">
                    <input :id="id" v-model="first" class="p-field__control" inputmode="numeric" maxlength="4" />
                </FormField>
                <FormField v-slot="{ id }" :label="t('authoring.slides.pdf.last')">
                    <input :id="id" v-model="last" class="p-field__control" inputmode="numeric" maxlength="4" />
                </FormField>
                <button type="submit" class="btn btn--ghost btn--sm" :disabled="busy">
                    {{ t('authoring.slides.pdf.showRange') }}
                </button>
            </form>

            <ol v-if="pages.length" class="authoring-pdf__pages">
                <li
                    v-for="row in pages"
                    :key="row.page"
                    class="authoring-pdf__page"
                    data-testid="pdf-page"
                    :data-page="row.page"
                >
                    <img class="authoring-pdf__thumb" :src="row.url" alt="" :width="row.width" :height="row.height" />
                    <div class="authoring-pdf__fields">
                        <p class="authoring-check__entry-title">
                            {{ t('authoring.slides.pdf.page', { page: formatInteger(row.page) }) }}
                        </p>
                        <FormField
                            v-slot="{ id, describedBy }"
                            :label="
                                target === 'english' ? t('authoring.slides.pdf.altEnglish') : t('authoring.slides.alt')
                            "
                            :hint="t('authoring.slides.altHint')"
                        >
                            <textarea
                                :id="id"
                                v-model="row.alt"
                                class="p-field__control authoring-textarea"
                                :name="`pdf-page-${row.page}-alt`"
                                maxlength="600"
                                :lang="target === 'english' ? 'en' : 'bn'"
                                :aria-describedby="describedBy"
                            ></textarea>
                        </FormField>
                        <button
                            type="button"
                            class="btn btn--ghost btn--sm"
                            data-action="insert-page-text"
                            :aria-label="t('authoring.slides.pdf.insertTextNamed', { page: formatInteger(row.page) })"
                            @click="insertText(row)"
                        >
                            {{ t('authoring.slides.pdf.insertText') }}
                        </button>
                    </div>
                </li>
            </ol>

            <div v-if="pages.length" class="p-actions">
                <button
                    type="button"
                    class="btn btn--brand btn--sm"
                    data-testid="pdf-upload"
                    :disabled="busy"
                    :aria-busy="busy ? 'true' : undefined"
                    @click="uploadPages"
                >
                    {{ busy ? t('authoring.uploader.uploading') : t('authoring.slides.pdf.upload') }}
                </button>
                <button type="button" class="btn btn--ghost btn--sm" :disabled="busy" @click="reset">
                    {{ t('panel.common.cancel') }}
                </button>
            </div>
        </template>
    </section>
</template>
