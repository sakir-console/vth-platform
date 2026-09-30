import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import PptxDeckImporter from '@/components/authoring/slides/PptxDeckImporter.vue';
import {
    openPptx,
    type OpenedPptx,
    PptxDeckError,
    type PptxSlideInfo,
    type RenderedSlide,
    renderSlides,
} from '@/components/authoring/slides/pptxDeck';
import { setContentApi } from '@/composables/useContentApi';
import { fakeContentApi } from '@/test-utils/content';
import { mountWithApp } from '@/test-utils/mount';

vi.mock('@/components/authoring/slides/pptxDeck', async (importOriginal) => ({
    ...(await importOriginal<typeof import('@/components/authoring/slides/pptxDeck')>()),
    openPptx: vi.fn(),
    renderSlides: vi.fn(),
}));

/**
 * Opening a large `.pptx` takes seconds, and the author may stop it or leave the page meanwhile (O-10):
 * opening then stops, and nothing it made is drawn or kept.
 */
async function settle(): Promise<void> {
    for (let round = 0; round < 5; round++) {
        await flushPromises();
    }
}

function opened(close = vi.fn()): OpenedPptx {
    const slides: PptxSlideInfo[] = [1, 2].map((number) => ({
        number,
        path: `ppt/slides/slide${number}.xml`,
        hidden: false,
        text: '',
        notes: '',
        legacyFonts: [],
        notesLegacyFonts: [],
    }));

    return { width: 1280, height: 720, slides, visible: slides, close } as unknown as OpenedPptx;
}

function mountImporter() {
    const mounted = mountWithApp(PptxDeckImporter, { locale: 'en', props: { cap: 30 }, attachTo: document.body });

    return { ...mounted, t: mounted.i18n.global.t };
}

async function choose(wrapper: ReturnType<typeof mountImporter>['wrapper']): Promise<void> {
    const input = wrapper.get('[data-testid="slide-import-pptx"]');
    const file = new File(['PK'], 'deck.pptx', {
        type: 'application/vnd.openxmlformats-officedocument.presentationml.presentation',
    });
    Object.defineProperty(input.element, 'files', { value: [file], configurable: true });
    await input.trigger('change');
    await settle();
}

describe('PptxDeckImporter while a file opens', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
        setContentApi(fakeContentApi());
        URL.createObjectURL = vi.fn(() => 'blob:x');
        URL.revokeObjectURL = vi.fn();
    });

    afterEach(() => {
        setContentApi(null);
        vi.mocked(openPptx).mockReset();
        vi.mocked(renderSlides).mockReset();
    });

    it('stops opening when the importer leaves the page, and releases the file that opens afterwards', async () => {
        let finish: (value: OpenedPptx) => void = () => undefined;
        vi.mocked(openPptx).mockImplementation(() => new Promise((resolve) => (finish = resolve)));
        const { wrapper, t } = mountImporter();

        await choose(wrapper);

        expect(wrapper.get('[data-testid="pptx-status"]').text()).toBe(t('authoring.slides.pptx.opening'));
        const signal = vi.mocked(openPptx).mock.calls[0]![2]!;
        expect(signal.aborted).toBe(false);

        wrapper.unmount();
        expect(signal.aborted).toBe(true);

        const close = vi.fn();
        finish(opened(close));
        await settle();

        expect(close).toHaveBeenCalledTimes(1);
        expect(renderSlides).not.toHaveBeenCalled();
        expect(URL.createObjectURL).not.toHaveBeenCalled();
    });

    it('offers Stop while opening; stopping leaves nothing drawn and no error', async () => {
        vi.mocked(openPptx).mockImplementation(
            (_data, _deps, signal) =>
                new Promise((_resolve, reject) =>
                    signal!.addEventListener('abort', () => reject(new PptxDeckError('PptxCancelled'))),
                ),
        );
        const { wrapper, t } = mountImporter();

        await choose(wrapper);
        await wrapper.get('[data-testid="pptx-stop"]').trigger('click');
        await settle();

        expect(vi.mocked(openPptx).mock.calls[0]![2]!.aborted).toBe(true);
        expect(renderSlides).not.toHaveBeenCalled();
        expect(wrapper.get('[data-testid="pptx-status"]').text()).toBe(t('authoring.slides.pptx.cancelled'));
        expect(wrapper.find('[data-testid="pptx-stop"]').exists()).toBe(false);
        expect(wrapper.find('[role="alert"]').exists()).toBe(false);
        expect(wrapper.text()).not.toContain(t('authoring.slides.pptx.errors.unreadable'));
        expect(wrapper.get('input[type="file"]').attributes('disabled')).toBeUndefined();
        wrapper.unmount();
    });

    it('draws nothing when the importer leaves the page as drawing finishes', async () => {
        const close = vi.fn();
        vi.mocked(openPptx).mockResolvedValue(opened(close));
        let finish: () => void = () => undefined;
        const drawn = {
            number: 1,
            width: 1600,
            height: 900,
            blob: new Blob([new Uint8Array([0x89])], { type: 'image/png' }),
            notes: '',
            caption: '',
            captionCut: false,
            text: '',
            legacyFonts: [],
            notesLegacyFonts: [],
            outsidePictures: 0,
        };
        vi.mocked(renderSlides).mockImplementation(() => new Promise((resolve) => (finish = () => resolve([drawn]))));
        const { wrapper } = mountImporter();

        await choose(wrapper);
        expect(renderSlides).toHaveBeenCalledTimes(1);
        wrapper.unmount();
        finish();
        await settle();

        expect(close).toHaveBeenCalledTimes(1);
        expect(URL.createObjectURL).not.toHaveBeenCalled();
    });
});

describe('PptxDeckImporter and pictures linked from outside the file', () => {
    beforeEach(() => {
        document.body.innerHTML = '';
        setContentApi(fakeContentApi());
        URL.createObjectURL = vi.fn(() => 'blob:x');
        URL.revokeObjectURL = vi.fn();
    });

    afterEach(() => {
        setContentApi(null);
        vi.mocked(openPptx).mockReset();
        vi.mocked(renderSlides).mockReset();
    });

    it('tells the author, on each slide that lost one, that a picture from the internet was left out', async () => {
        vi.mocked(openPptx).mockResolvedValue(opened());
        const drawn = (number: number, outsidePictures: number): RenderedSlide => ({
            number,
            width: 1600,
            height: 900,
            blob: new Blob([new Uint8Array([0x89])], { type: 'image/png' }),
            notes: '',
            caption: '',
            captionCut: false,
            text: '',
            legacyFonts: [],
            notesLegacyFonts: [],
            outsidePictures,
        });
        vi.mocked(renderSlides).mockResolvedValue([drawn(1, 0), drawn(2, 2)]);
        const { wrapper, t } = mountImporter();

        await choose(wrapper);

        const slides = wrapper.findAll('[data-testid="pptx-slide"]');
        expect(slides).toHaveLength(2);
        expect(slides[0]!.find('[data-testid="pptx-outside-pictures"]').exists()).toBe(false);
        expect(slides[1]!.get('[data-testid="pptx-outside-pictures"]').text()).toBe(
            t('authoring.slides.pptx.outsidePictures', { count: '2' }),
        );
        // The application's own words, never the renderer's placeholder text.
        expect(slides[1]!.text()).toContain('left out of this slide');
        expect(wrapper.text()).not.toContain('Image not found');
        wrapper.unmount();
    });

    it('says it in Bangla by default', async () => {
        vi.mocked(openPptx).mockResolvedValue(opened());
        vi.mocked(renderSlides).mockResolvedValue([
            {
                number: 1,
                width: 1600,
                height: 900,
                blob: new Blob([new Uint8Array([0x89])], { type: 'image/png' }),
                notes: '',
                caption: '',
                captionCut: false,
                text: '',
                legacyFonts: [],
                notesLegacyFonts: [],
                outsidePictures: 1,
            },
        ]);
        const mounted = mountWithApp(PptxDeckImporter, { locale: 'bn', props: { cap: 30 }, attachTo: document.body });

        await choose(mounted.wrapper);

        expect(mounted.wrapper.get('[data-testid="pptx-outside-pictures"]').text()).toBe(
            'নিরাপত্তার জন্য ইন্টারনেট থেকে লিঙ্ক করা ১টি ছবি এই স্লাইড থেকে বাদ দেওয়া হয়েছে। ছবিটি দেখাতে চাইলে সেটি আপলোড করে ছবির স্লাইড হিসেবে যোগ করুন।',
        );
        mounted.wrapper.unmount();
    });
});
