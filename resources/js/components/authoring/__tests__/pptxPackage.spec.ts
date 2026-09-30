import { describe, expect, it, vi } from 'vitest';

import {
    CAPTION_MAX,
    captionOf,
    cleanText,
    isBijoyFont,
    isLegacyPpt,
    MAX_SLIDES,
    PptxPackageError,
    readPptxPackage,
    resolvePart,
} from '@/components/authoring/slides/pptxPackage';

import { bytesOf, FIXTURE, legacyPpt, pptx } from './pptxFixtures';

async function refusal(bytes: ArrayBuffer): Promise<string> {
    try {
        await readPptxPackage(bytes);
    } catch (error) {
        expect(error).toBeInstanceOf(PptxPackageError);

        return (error as PptxPackageError).reason;
    }

    throw new Error('not refused');
}

describe('readPptxPackage (O-10)', () => {
    it('reads the committed fixture: three slides in show order with their text and speaker notes', async () => {
        const { slides } = await readPptxPackage(bytesOf(FIXTURE));

        expect(slides.map((slide) => [slide.number, slide.path, slide.hidden])).toEqual([
            [1, 'ppt/slides/slide1.xml', false],
            [2, 'ppt/slides/slide2.xml', false],
            [3, 'ppt/slides/slide3.xml', false],
        ]);
        expect(slides[0]!.text).toBe('যোগ করি\n২ + ৩ = ৫');
        // The notes' body only: never the slide number field of the notes page.
        expect(slides[0]!.notes).toBe('দুটি আপেলের সঙ্গে আরও তিনটি আপেল যোগ করলে পাঁচটি আপেল হয়।\nআঙুল গুনে দেখাও।');
        expect(slides[1]!.notes).toBe('এই স্লাইডের লেখা পুরোনো বিজয় ফন্টে লেখা।');
        expect(slides[2]!.text).toBe('I eat rice.\nআমি ভাত খাই।\nআরও পড়ো');
        expect(slides[2]!.notes).toBe('Avwg cÖwZw`b fvZ LvB|');
    });

    it('finds the legacy Bijoy font in a slide’s text and in its notes, and nowhere else', async () => {
        const { slides } = await readPptxPackage(bytesOf(FIXTURE));

        expect(slides.map((slide) => [slide.legacyFonts, slide.notesLegacyFonts])).toEqual([
            [[], []],
            [['SutonnyMJ'], []],
            [[], ['SutonnyMJ']],
        ]);
    });

    it('resolves theme font references for text that names no font of its own', async () => {
        const bytes = await pptx({
            slides: [{ body: '<a:r><a:rPr lang="bn-BD"/><a:t>Avwg</a:t></a:r>' }],
            minorLatin: 'SutonnyOMJ',
        });

        const { slides } = await readPptxPackage(bytes);

        expect(slides[0]!.legacyFonts).toEqual(['SutonnyOMJ']);
    });

    it('marks hidden slides, reads deflated parts and caps long notes at the transcript limit', async () => {
        const bytes = await pptx({
            method: 8,
            slides: [
                { body: '<a:r><a:t>এক</a:t></a:r>', hidden: true },
                { body: '<a:r><a:t>দুই</a:t></a:r>', notes: 'ক '.repeat(2000) },
            ],
        });

        const { slides } = await readPptxPackage(bytes);

        expect(slides.map((slide) => slide.hidden)).toEqual([true, false]);
        expect([...slides[1]!.notes].length).toBeLessThanOrEqual(3000);
        expect([...slides[1]!.notes].length).toBeGreaterThan(2990);
        expect(slides[0]!.notes).toBe('');
    });

    it('refuses a legacy .ppt (an OLE compound file) and files that are not presentations', async () => {
        expect(isLegacyPpt(legacyPpt())).toBe(true);
        expect(await refusal(legacyPpt())).toBe('legacy');
        expect(await refusal(new TextEncoder().encode('not a zip').buffer as ArrayBuffer)).toBe('unreadable');
        expect(await refusal(await pptx({ slides: [], presentationRoot: 'document' }))).toBe('not_pptx');
    });

    it('refuses a slide list that names a slide twice, before reading any slide', async () => {
        const slides = [{ body: '<a:r><a:t>এক</a:t></a:r>' }, { body: '<a:r><a:t>দুই</a:t></a:r>' }];

        expect(await refusal(await pptx({ slides, slideList: [0, 1, 0] }))).toBe('unreadable');
        expect((await readPptxPackage(await pptx({ slides, slideList: [1, 0] }))).slides.map((s) => s.text)).toEqual([
            'দুই',
            'এক',
        ]);
    });

    it('refuses a slide list longer than MAX_SLIDES without reading its slides', async () => {
        const bytes = await pptx({
            slides: [{ body: `<a:r><a:t>${'ক '.repeat(3000)}</a:t></a:r>`, notes: 'খ '.repeat(3000) }],
            slideList: Array.from({ length: MAX_SLIDES + 1 }, () => 0),
        });
        const started = performance.now();

        expect(await refusal(bytes)).toBe('unreadable');
        expect(performance.now() - started).toBeLessThan(2000);
    });

    it('stops reading slides once the author has stopped, giving the page back between slides', async () => {
        const slides = Array.from({ length: 40 }, (_, index) => ({ body: `<a:r><a:t>${index}</a:t></a:r>` }));
        const bytes = await pptx({ slides });
        const controller = new AbortController();
        controller.abort();

        await expect(readPptxPackage(bytes, undefined, controller.signal)).rejects.toMatchObject({
            reason: 'cancelled',
        });

        // Stopped by a task that runs while slides are being read (a Stop click): reading gives the page back.
        const later = new AbortController();
        const slow = vi.spyOn(Date, 'now');
        let clock = 0;
        slow.mockImplementation(() => (clock += 20));
        setTimeout(() => later.abort(), 0);

        await expect(readPptxPackage(bytes, undefined, later.signal)).rejects.toMatchObject({ reason: 'cancelled' });
    });
});

describe('text helpers', () => {
    it('recognises Bijoy fonts by name', () => {
        expect(
            ['SutonnyMJ', 'SutonnyOMJ', 'Sutonny MJ', 'AdorshoLipi MJ', 'Bijoy Baijayanta'].map(isBijoyFont),
        ).toEqual([true, true, true, true, true]);
        expect(['Nikosh', 'Kalpurush', 'Calibri', 'SolaimanLipi', 'Vrinda'].map(isBijoyFont)).toEqual([
            false,
            false,
            false,
            false,
            false,
        ]);
    });

    it('cleans text: control characters out, joiners and line breaks kept, spaces collapsed', () => {
        expect(cleanText('  ক্‍ষ\u0007  খ\r\n\n\tগ  ', 100)).toBe('ক্‍ষ খ\nগ');
    });

    it('makes a caption of at most 250 characters, cut at a word with an ellipsis', () => {
        expect(captionOf('প্রথম লাইন\nদ্বিতীয় লাইন')).toEqual({ caption: 'প্রথম লাইন দ্বিতীয় লাইন', cut: false });

        const long = captionOf('শব্দ '.repeat(80));
        expect(long.cut).toBe(true);
        expect([...long.caption].length).toBeLessThanOrEqual(CAPTION_MAX);
        expect(long.caption.endsWith('শব্দ…')).toBe(true);
    });

    it('resolves relationship targets against their part', () => {
        expect(resolvePart('ppt/slides/slide1.xml', '../notesSlides/notesSlide1.xml')).toBe(
            'ppt/notesSlides/notesSlide1.xml',
        );
        expect(resolvePart('', 'ppt/presentation.xml')).toBe('ppt/presentation.xml');
        expect(resolvePart('ppt/presentation.xml', '/ppt/slides/slide%202.xml')).toBe('ppt/slides/slide 2.xml');
    });
});
