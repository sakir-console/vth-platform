import { afterEach, describe, expect, it, vi } from 'vitest';

import {
    BANGLA_FALLBACK,
    containFiles,
    type HtmlToImageApi,
    inlinePictures,
    isSafeSlideUrl,
    normaliseColours,
    openPptx,
    PNG_MAX_BYTES,
    type PptxDeps,
    PptxDeckError,
    type PptxRendererApi,
    PPTX_MAX_BYTES,
    type RasterOptions,
    removeOutsidePictures,
    type RendererFiles,
    type RendererPresentation,
    type RenderOptions,
    renderSlides,
    sanitizeSlideDom,
    SLIDE_TIMEOUT_MS,
    slideLimit,
    type StudioFont,
    stripExternalRelationships,
} from '@/components/authoring/slides/pptxDeck';

import { bytesOf, FIXTURE, legacyPpt } from './pptxFixtures';

const EXTERNAL =
    '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' +
    '<Relationship Id="rId1" Type="x/slideLayout" Target="../slideLayouts/slideLayout1.xml"/>' +
    '<Relationship Id="rId4" Type="x/image" Target="http://example.invalid/tracker.png" TargetMode="External"/>' +
    '<Relationship Id="rId5" Type="x/hyperlink" Target="http://example.invalid/more" TargetMode="External"/>' +
    '</Relationships>';

const A = 'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"';
const P = 'xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"';
/** A colour value that, copied into CSS as written, adds a remote background layer. */
const PAYLOAD = '000000 0%), url(https://tracker.invalid/t.png?deck=1), linear-gradient(#000, #000';
/** A slide whose background, text run and shapes carry colour payloads (the renderer's CSS sinks). */
const HOSTILE_SLIDE =
    `<p:sld ${A} ${P}><p:cSld><p:bg><p:bgPr><a:gradFill><a:gsLst>` +
    '<a:gs pos="0"><a:srgbClr val="FFFFFF"/></a:gs>' +
    `<a:gs pos="100000"><a:srgbClr val="${PAYLOAD}"><a:alpha val="50000"/></a:srgbClr></a:gs>` +
    '</a:gsLst><a:lin ang="0"/></a:gradFill></p:bgPr></p:bg><p:spTree><p:sp><p:txBody><a:p><a:r><a:rPr>' +
    `<a:gradFill><a:gsLst><a:gs pos="0"><a:sysClr val="windowText" lastClr="${PAYLOAD}"/></a:gs>` +
    '<a:gs pos="100000"><a:prstClr val="red), url(https://tracker.invalid/p.png"/></a:gs></a:gsLst></a:gradFill>' +
    '</a:rPr><a:t>যোগ</a:t></a:r></a:p></p:txBody></p:sp>' +
    '<p:sp><p:spPr><a:solidFill><a:schemeClr val="accent1)"/></a:solidFill></p:spPr></p:sp>' +
    '<p:sp xmlns:x="urn:x"><p:spPr><a:solidFill><a:srgbClr x:val="url(https://tracker.invalid/ns.png)"/></a:solidFill></p:spPr></p:sp>' +
    '</p:spTree></p:cSld></p:sld>';
/** A theme whose scheme colours carry payloads (they reach every slide). */
const HOSTILE_THEME =
    `<a:theme ${A} name="x"><a:themeElements><a:clrScheme name="x">` +
    '<a:dk1><a:sysClr val="windowText"/></a:dk1>' +
    '<a:lt1><a:sysClr val="window" lastClr="&#x28;url(https://tracker.invalid/e.png)"/></a:lt1>' +
    `<a:accent1><a:srgbClr val="${PAYLOAD}"/></a:accent1><a:accent2><a:srgbClr val="ED7D31"/></a:accent2>` +
    '</a:clrScheme></a:themeElements></a:theme>';
const R = 'xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships"';
const MC = 'xmlns:mc="http://schemas.openxmlformats.org/markup-compatibility/2006"';
const RELATIONSHIPS_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

/** A picture element (`p:pic`) drawn from `blip`. */
function pic(id: number, blip: string): string {
    return (
        `<p:pic><p:nvPicPr><p:cNvPr id="${id}" name="Picture ${id}"/><p:cNvPicPr/><p:nvPr/></p:nvPicPr>` +
        `<p:blipFill>${blip}<a:stretch><a:fillRect/></a:stretch></p:blipFill><p:spPr/></p:pic>`
    );
}

function part(root: string, shapes: string): string {
    return `<p:${root} ${A} ${P} ${R} ${MC}><p:cSld><p:spTree>${shapes}</p:spTree></p:cSld></p:${root}>`;
}

/** Relationships as the file writes them; `true` marks an external target. */
function rels(list: [string, string, string, boolean?][]): string {
    return (
        '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' +
        list
            .map(
                ([id, type, target, external]) =>
                    `<Relationship Id="${id}" Type="${RELATIONSHIPS_NS}/${type}" Target="${target}"${external ? ' TargetMode="External"' : ''}/>`,
            )
            .join('') +
        '</Relationships>'
    );
}

/** Slide 3: a picture inside the file, and one linked from the internet (as in the committed fixture). */
const PICTURE_SLIDE = part('sld', pic(2, '<a:blip r:embed="rId2"/>') + pic(3, '<a:blip r:link="rId4"/>'));
const PICTURE_RELS = rels([
    ['rId1', 'slideLayout', '../slideLayouts/slideLayout1.xml'],
    ['rId2', 'image', '../media/image1.png'],
    ['rId4', 'image', 'http://example.invalid/tracker.png', true],
    ['rId5', 'hyperlink', 'http://example.invalid/more', true],
]);

/**
 * What the renderer draws for the pictures of a part, as @aiden0z/pptx-renderer does: the picture when its
 * relationship is there, and otherwise its own English placeholder box.
 */
function drawPictures(xml: string | undefined, relationships: string | undefined): string {
    if (xml === undefined) {
        return '';
    }

    const document = new DOMParser().parseFromString(xml, 'application/xml');

    return [...document.getElementsByTagNameNS('*', 'pic')]
        .map((picture) => {
            const blip = picture.getElementsByTagNameNS('*', 'blip')[0];
            const id =
                blip?.getAttributeNS(RELATIONSHIPS_NS, 'embed') || blip?.getAttributeNS(RELATIONSHIPS_NS, 'link');

            if (!id) {
                return '<div class="placeholder">No image data</div>';
            }

            return (relationships ?? '').includes(`Id="${id}"`)
                ? '<img class="picture" src="blob:http://localhost/one">'
                : '<div class="placeholder">Image not found</div>';
        })
        .join('');
}

const CLEAN_SLIDE = `<p:sld ${A} ${P}><p:cSld><p:bg><p:bgPr><a:solidFill><a:srgbClr val="4472c4"/></a:solidFill></p:bgPr></p:bg></p:cSld></p:sld>`;

interface FakeOptions {
    /** Slides whose drawing never finishes. */
    hang?: number[];
    /** Slides whose drawing fails. */
    fail?: number[];
    /** The PNG size the fake canvas produces. */
    pngBytes?: number;
}

/** A renderer stand-in over the fixture's three slides, recording its calls in order. */
function fakeDeps(options: FakeOptions = {}) {
    const order: string[] = [];
    const renderCalls: RenderOptions[] = [];
    const rasterCalls: { node: HTMLElement; options: RasterOptions; html: string; mounted: boolean }[] = [];
    const pictureReads: string[] = [];
    const disposed: number[] = [];
    const unmounted: number[] = [];
    let built: RendererFiles | null = null;
    const presentation: RendererPresentation = {
        width: 1280,
        height: 720,
        slides: [1, 2, 3].map((n) => ({
            index: n - 1,
            slidePath: `ppt/slides/slide${n}.xml`,
            rels: new Map([
                ['rId1', { type: 'x/slideLayout', target: '../slideLayouts/slideLayout1.xml' }],
                ['rId9', { type: 'x/hyperlink', target: 'https://example.invalid/', targetMode: 'External' }],
            ]),
        })),
        layouts: new Map([
            ['l1', { rels: new Map([['rId2', { target: 'http://x.invalid', targetMode: 'External' }]]) }],
        ]),
        masters: new Map(),
    };
    const limits = Object.freeze({ maxEntries: 4000 });

    const renderer: PptxRendererApi = {
        RECOMMENDED_ZIP_LIMITS: limits,
        parseZipLazyMedia: vi.fn(async (_buffer, given) => {
            order.push('parse');
            expect(given).toBe(limits);

            return {
                presentationRels: EXTERNAL,
                slideRels: new Map([['ppt/slides/_rels/slide3.xml.rels', PICTURE_RELS]]),
                slideLayoutRels: new Map(),
                slideMasterRels: new Map([['m', EXTERNAL]]),
                chartRels: new Map([['c', EXTERNAL]]),
                presentation: `<p:presentation ${P}/>`,
                slides: new Map([
                    ['ppt/slides/slide1.xml', HOSTILE_SLIDE],
                    ['ppt/slides/slide2.xml', CLEAN_SLIDE],
                    ['ppt/slides/slide3.xml', PICTURE_SLIDE],
                ]),
                themes: new Map([['ppt/theme/theme1.xml', HOSTILE_THEME]]),
                media: new Map([['ppt/media/image1.png', new Uint8Array([1])]]),
            };
        }),
        buildPresentation: vi.fn((files, buildOptions) => {
            order.push('build');
            built = files;
            expect(buildOptions).toEqual({ lazySlides: true });

            return presentation;
        }),
        renderSlide: vi.fn((_presentation, slide, renderOptions) => {
            const n = slide.index + 1;
            order.push(`render ${n}`);
            renderCalls.push(renderOptions);
            const element = document.createElement('div');
            element.innerHTML =
                `<span style="font-family: Nikosh, Calibri">যোগ ${n}</span>` +
                '<a href="https://example.invalid/more" target="_blank"><span>আরও</span></a>' +
                '<img src="blob:http://localhost/one"><img src="http://example.invalid/tracker.png">' +
                '<div style="background-image: url(&quot;http://example.invalid/bg.png&quot;); color: red"></div>' +
                '<div class="fill" style="background: url(&quot;blob:http://localhost/bg&quot;) 0% 0% / 100% 100% no-repeat"></div>' +
                '<svg><image class="pic" href="blob:http://localhost/one"></image><rect fill="url(blob:http://localhost/two)"></rect></svg>' +
                '<audio src="blob:http://localhost/a" controls></audio>' +
                '<svg><image href="http://example.invalid/i.png"></image><rect fill="url(#g1)"></rect></svg>' +
                '<span onclick="alert(1)" role="link" tabindex="0">x</span>' +
                drawPictures(
                    (built!.slides as Map<string, string>).get(slide.slidePath),
                    built!.slideRels.get(slide.slidePath.replace('slides/', 'slides/_rels/') + '.rels'),
                );

            return {
                element,
                ready: options.hang?.includes(n)
                    ? new Promise<void>(() => undefined)
                    : options.fail?.includes(n)
                      ? Promise.reject(new Error('broken'))
                      : Promise.resolve(),
                dispose: () => disposed.push(n),
            };
        }),
    };

    const rasterizer: HtmlToImageApi = {
        toCanvas: vi.fn(async (node: HTMLElement, rasterOptions: RasterOptions) => {
            order.push('raster');
            rasterCalls.push({
                node,
                options: rasterOptions,
                html: node.outerHTML,
                mounted: node.isConnected || node.getRootNode() !== node,
            });

            return { width: 1600, height: 900 } as HTMLCanvasElement;
        }),
    };

    const fonts: StudioFont[] = [
        { weight: '400', subset: 'bengali', bytes: new Uint8Array([1, 2, 3]).buffer },
        { weight: '400', subset: 'latin', bytes: new Uint8Array([4]).buffer },
        { weight: '700', subset: 'bengali', bytes: new Uint8Array([5]).buffer },
        { weight: '700', subset: 'latin', bytes: new Uint8Array([6]).buffer },
    ];

    const deps: PptxDeps = {
        loadRenderer: vi.fn(async () => renderer),
        loadRasterizer: vi.fn(async () => rasterizer),
        loadFonts: vi.fn(async () => fonts),
        inflateRaw: (input) => input,
        toBlob: vi.fn(async (_canvas, type: string, quality?: number) => {
            order.push(`blob ${type}${quality === undefined ? '' : ` ${quality}`}`);

            return new Blob([new Uint8Array(type === 'image/png' ? (options.pngBytes ?? 10) : 5)], { type });
        }),
        settle: vi.fn(async () => undefined),
        readPicture: vi.fn(async (url: string) => {
            pictureReads.push(url);

            return `data:image/png;base64,${btoa(url)}`;
        }),
        mount: vi.fn((element: HTMLElement) => {
            const n = Number(/যোগ (\d)/.exec(element.textContent ?? '')?.[1]);
            const host = document.createElement('div');
            host.attachShadow({ mode: 'open' }).append(element);
            document.body.append(host);

            return () => {
                unmounted.push(n);
                host.remove();
            };
        }),
    };

    return {
        deps,
        renderer,
        rasterizer,
        order,
        renderCalls,
        rasterCalls,
        pictureReads,
        disposed,
        unmounted,
        built: () => built,
    };
}

afterEach(() => {
    vi.useRealTimers();
    document.body.innerHTML = '';
});

describe('openPptx (O-10)', () => {
    it('refuses a file over 30 MB and a legacy .ppt before anything is loaded', async () => {
        const fake = fakeDeps();

        await expect(openPptx(new ArrayBuffer(PPTX_MAX_BYTES + 1), fake.deps)).rejects.toMatchObject({
            kind: 'PptxTooLarge',
        });
        await expect(openPptx(legacyPpt(), fake.deps)).rejects.toMatchObject({ kind: 'PptxLegacy' });
        await expect(openPptx(new TextEncoder().encode('x').buffer as ArrayBuffer, fake.deps)).rejects.toMatchObject({
            kind: 'PptxUnreadable',
        });
        expect(fake.deps.loadRenderer).not.toHaveBeenCalled();
    });

    it('parses with RECOMMENDED_ZIP_LIMITS and lazy slides, and removes every external relationship first', async () => {
        const fake = fakeDeps();

        const opened = await openPptx(bytesOf(FIXTURE), fake.deps);

        expect(fake.order).toEqual(['parse', 'build']);
        expect(opened.visible.map((slide) => slide.number)).toEqual([1, 2, 3]);
        const files = fake.built()!;
        const texts = [
            files.presentationRels,
            ...files.slideRels.values(),
            ...files.slideMasterRels.values(),
            ...files.chartRels!.values(),
        ];
        expect(texts.every((xml) => !xml.includes('example.invalid') && !/External/i.test(xml))).toBe(true);
        expect(texts.every((xml) => xml.includes('slideLayout1.xml'))).toBe(true);
        // …and again from the built model.
        expect(opened.presentation.slides.every((slide) => !slide.rels.has('rId9'))).toBe(true);
        expect(opened.presentation.layouts!.get('l1')!.rels!.size).toBe(0);
    });

    it('offers at most the deck’s room of slides', () => {
        expect(slideLimit(3, 30)).toBe(3);
        expect(slideLimit(45, 30)).toBe(30);
        expect(slideLimit(10, 4)).toBe(4);
        expect(slideLimit(10, -2)).toBe(0);
    });
});

describe('renderSlides', () => {
    it('draws each slide without navigation or PDF.js, sanitises it, and rasterises it at 1600 px', async () => {
        const fake = fakeDeps();
        const opened = await openPptx(bytesOf(FIXTURE), fake.deps);
        const progress: [number, number][] = [];

        const slides = await renderSlides(opened, opened.visible, fake.deps, (done, total) =>
            progress.push([done, total]),
        );

        expect(progress).toEqual([
            [1, 3],
            [2, 3],
            [3, 3],
        ]);
        expect(fake.order.slice(2)).toEqual([
            'render 1',
            'raster',
            'blob image/png',
            'render 2',
            'raster',
            'blob image/png',
            'render 3',
            'raster',
            'blob image/png',
        ]);

        for (const options of fake.renderCalls) {
            expect(options.pdfjs).toBe(false);
            expect(options).not.toHaveProperty('onNavigate');
            expect(options.mediaUrlCache).toBe(opened.mediaUrls);
            const families = new Set(options.fontFaces.map((face) => face.family));
            expect(families).toContain('Nikosh');
            expect(families).toContain('SolaimanLipi');
            expect(families).toContain(BANGLA_FALLBACK);
        }

        const first = fake.rasterCalls[0]!;
        expect(first.mounted).toBe(true);
        expect(first.options).toMatchObject({
            width: 1280,
            height: 720,
            pixelRatio: 1.25,
            backgroundColor: '#ffffff',
            cacheBust: false,
        });
        // Fonts only as data URLs, and only the families the slide uses.
        expect(first.options.fontEmbedCSS).toContain('font-family:"Nikosh"');
        expect(first.options.fontEmbedCSS).toContain(`font-family:"${BANGLA_FALLBACK}"`);
        expect(first.options.fontEmbedCSS).not.toContain('SolaimanLipi');
        expect(first.options.fontEmbedCSS).not.toMatch(/url\((?!data:font\/woff2;base64,)/);
        // What was rasterised: no link, no media, no event handler, no URL from outside the file.
        expect(first.html).not.toContain('example.invalid');
        expect(first.html).not.toMatch(/<a[\s>]|<audio|onclick|role="link"|tabindex/);
        // The file's pictures reach the rasteriser as data URLs read for this slide (html-to-image keeps every
        // URL it fetches itself, as base64, for the rest of the session).
        expect(first.html).not.toContain('blob:');
        expect(first.html).toContain(`data:image/png;base64,${btoa('blob:http://localhost/one')}`);
        expect(first.html).toContain('url(#g1)');
        expect(first.html).toContain('আরও');
        expect(first.node.querySelector('span')!.style.fontFamily).toBe(`Nikosh, Calibri, "${BANGLA_FALLBACK}"`);

        // Released after each slide.
        expect(fake.disposed).toEqual([1, 2, 3]);
        expect(fake.unmounted).toEqual([1, 2, 3]);
        expect(document.body.children).toHaveLength(0);

        expect(slides.map((slide) => [slide.number, slide.width, slide.height, slide.blob.type])).toEqual([
            [1, 1600, 900, 'image/png'],
            [2, 1600, 900, 'image/png'],
            [3, 1600, 900, 'image/png'],
        ]);
    });

    it('carries the speaker notes as captions and the Bijoy findings of each slide', async () => {
        const fake = fakeDeps();
        const opened = await openPptx(bytesOf(FIXTURE), fake.deps);

        const slides = await renderSlides(opened, opened.visible, fake.deps);

        expect(slides.map((slide) => [slide.caption, slide.captionCut])).toEqual([
            ['দুটি আপেলের সঙ্গে আরও তিনটি আপেল যোগ করলে পাঁচটি আপেল হয়। আঙুল গুনে দেখাও।', false],
            ['এই স্লাইডের লেখা পুরোনো বিজয় ফন্টে লেখা।', false],
            ['Avwg cÖwZw`b fvZ LvB|', false],
        ]);
        expect(slides.map((slide) => [slide.legacyFonts, slide.notesLegacyFonts])).toEqual([
            [[], []],
            [['SutonnyMJ'], []],
            [[], ['SutonnyMJ']],
        ]);
    });

    it('sends a picture over the upload limit as a JPEG', async () => {
        const fake = fakeDeps({ pngBytes: PNG_MAX_BYTES + 1 });
        const opened = await openPptx(bytesOf(FIXTURE), fake.deps);

        const [slide] = await renderSlides(opened, opened.visible.slice(0, 1), fake.deps);

        expect(fake.order.slice(-2)).toEqual(['blob image/png', 'blob image/jpeg 0.9']);
        expect(slide!.blob.type).toBe('image/jpeg');
    });

    it('abandons a slide still drawing after 20 seconds with PptxSlideTimeout, and releases it', async () => {
        const fake = fakeDeps({ hang: [2] });
        const opened = await openPptx(bytesOf(FIXTURE), fake.deps);
        vi.useFakeTimers();

        const drawing = renderSlides(opened, opened.visible, fake.deps);
        const refused = expect(drawing).rejects.toMatchObject({ kind: 'PptxSlideTimeout', slide: 2 });
        await vi.advanceTimersByTimeAsync(SLIDE_TIMEOUT_MS);
        await refused;

        expect(fake.disposed).toEqual([1, 2]);
        // Slide 2 was already in its off-screen host while it drew (the renderer re-measures attached text).
        expect(fake.unmounted).toEqual([1, 2]);
        expect(fake.order).not.toContain('render 3');
    });

    it('refuses a slide that fails to draw with PptxSlideFailed', async () => {
        const fake = fakeDeps({ fail: [1] });
        const opened = await openPptx(bytesOf(FIXTURE), fake.deps);

        await expect(renderSlides(opened, opened.visible, fake.deps)).rejects.toEqual(
            new PptxDeckError('PptxSlideFailed', 1),
        );
        expect(fake.disposed).toEqual([1]);
    });

    it('stops at once when cancelled, and draws nothing more', async () => {
        const fake = fakeDeps({ hang: [1] });
        const opened = await openPptx(bytesOf(FIXTURE), fake.deps);
        const controller = new AbortController();

        const drawing = renderSlides(opened, opened.visible, fake.deps, undefined, controller.signal);
        await vi.waitFor(() => expect(fake.order).toContain('render 1'));
        controller.abort();

        await expect(drawing).rejects.toMatchObject({ kind: 'PptxCancelled' });
        expect(fake.order).not.toContain('render 2');
        expect(fake.disposed).toEqual([1]);
    });
});

describe('pictures and the rasteriser cache', () => {
    it('hands the rasteriser no blob: URL: each slide reads its own pictures into data URLs', async () => {
        const fake = fakeDeps();
        const opened = await openPptx(bytesOf(FIXTURE), fake.deps);

        await renderSlides(opened, opened.visible.slice(0, 2), fake.deps);

        expect(fake.rasterCalls).toHaveLength(2);
        const data = (url: string) => `data:image/png;base64,${btoa(url)}`;

        for (const call of fake.rasterCalls) {
            expect(call.html).not.toContain('blob:');
            expect(call.node.querySelector('img')!.getAttribute('src')).toBe(data('blob:http://localhost/one'));
            expect(call.node.querySelector('image')!.getAttribute('href')).toBe(data('blob:http://localhost/one'));
            expect(call.node.querySelector('rect')!.getAttribute('fill')).toBe(
                `url("${data('blob:http://localhost/two')}")`,
            );
            const fill = call.node.querySelector<HTMLElement>('.fill')!;
            expect(fill.style.backgroundImage).toBe(`url("${data('blob:http://localhost/bg')}")`);
            expect(fill.style.backgroundSize).toBe('100% 100%');
        }

        // Read once per picture per slide, and never kept from one slide to the next.
        expect([...fake.pictureReads].sort()).toEqual(
            ['bg', 'one', 'two', 'bg', 'one', 'two'].map((name) => `blob:http://localhost/${name}`).sort(),
        );
    });

    it('draws a picture it cannot read as a transparent pixel', async () => {
        const root = document.createElement('div');
        root.innerHTML = '<img src="blob:http://localhost/gone"><img src="blob:http://localhost/odd">';

        await inlinePictures(root, async (url) => {
            if (url.endsWith('gone')) {
                throw new Error('revoked');
            }

            return 'not a data url';
        });

        expect(root.innerHTML).not.toContain('blob:');
        expect([...root.querySelectorAll('img')].map((image) => image.getAttribute('src'))).toEqual([
            expect.stringMatching(/^data:image\/png;base64,/),
            expect.stringMatching(/^data:image\/png;base64,/),
        ]);
    });
});

describe('pictures linked from outside the file', () => {
    it('would otherwise be drawn as the renderer placeholder (the fake renderer draws it as the real one does)', () => {
        expect(drawPictures(PICTURE_SLIDE, stripExternalRelationships(PICTURE_RELS))).toContain('Image not found');
    });

    it('are taken out of the slide before it is drawn, so the renderer placeholder never reaches the rasteriser', async () => {
        const fake = fakeDeps();
        const opened = await openPptx(bytesOf(FIXTURE), fake.deps);

        const slides = await renderSlides(opened, opened.visible, fake.deps);

        const built = (fake.built()!.slides as Map<string, string>).get('ppt/slides/slide3.xml')!;
        const kept = new DOMParser().parseFromString(built, 'application/xml').getElementsByTagNameNS('*', 'pic');
        expect(kept).toHaveLength(1);
        expect(kept[0]!.getElementsByTagNameNS('*', 'blip')[0]!.getAttributeNS(RELATIONSHIPS_NS, 'embed')).toBe('rId2');
        expect(built).not.toContain('rId4');

        expect(fake.rasterCalls).toHaveLength(3);

        for (const call of fake.rasterCalls) {
            expect(call.html).not.toContain('Image not found');
            expect(call.html).not.toContain('placeholder');
        }

        // The picture inside the file is still drawn…
        expect(fake.rasterCalls[2]!.node.querySelectorAll('img.picture')).toHaveLength(1);
        // …and the author is told, for that slide alone.
        expect(opened.outsidePictures).toEqual(new Map([['ppt/slides/slide3.xml', 1]]));
        expect(slides.map((slide) => [slide.number, slide.outsidePictures])).toEqual([
            [1, 0],
            [2, 0],
            [3, 1],
        ]);
    });

    it('count a layout’s outside picture on every slide that shows it, and leave no dangling source', () => {
        const alternate = (id: number) =>
            '<mc:AlternateContent><mc:Choice Requires="p14">' +
            pic(id, '<a:blip r:link="rId4"/>') +
            '</mc:Choice><mc:Fallback>' +
            pic(id, '<a:blip r:link="rId4"/>') +
            '</mc:Fallback></mc:AlternateContent>';
        const files: RendererFiles = {
            presentationRels: rels([['rId1', 'slideMaster', 'slideMasters/slideMaster1.xml']]),
            slides: new Map([
                ['ppt/slides/slide1.xml', part('sld', '')],
                [
                    'ppt/slides/slide2.xml',
                    part('sld', pic(2, '<a:blip r:embed="rId2"/>') + pic(3, '<a:blip r:link="rId4"/>') + alternate(4)),
                ],
            ]),
            slideRels: new Map([
                [
                    'ppt/slides/_rels/slide1.xml.rels',
                    rels([['rId1', 'slideLayout', '../slideLayouts/slideLayout1.xml']]),
                ],
                ['ppt/slides/_rels/slide2.xml.rels', PICTURE_RELS],
            ]),
            slideLayouts: new Map([
                ['ppt/slideLayouts/slideLayout1.xml', part('sldLayout', pic(5, '<a:blip r:link="rId3"/>'))],
            ]),
            slideLayoutRels: new Map([
                [
                    'ppt/slideLayouts/_rels/slideLayout1.xml.rels',
                    rels([
                        ['rId1', 'slideMaster', '../slideMasters/slideMaster1.xml'],
                        ['rId3', 'image', 'https://example.invalid/logo.png', true],
                    ]),
                ],
            ]),
            slideMasters: new Map([
                [
                    'ppt/slideMasters/slideMaster1.xml',
                    part(
                        'sldMaster',
                        // A reference the master does not have, and a picture with a source inside the file too.
                        pic(6, '<a:blip r:embed="rId7"/>') + pic(7, '<a:blip r:embed="rId2" r:link="rId3"/>'),
                    ),
                ],
            ]),
            slideMasterRels: new Map([
                [
                    'ppt/slideMasters/_rels/slideMaster1.xml.rels',
                    rels([
                        ['rId2', 'image', '../media/image2.png'],
                        ['rId3', 'image', 'https://example.invalid/b.png', true],
                    ]),
                ],
            ]),
        };

        const counts = containFiles(files);

        // Slide 1 shows the layout's picture; slide 2 its own two (one written twice) and the layout's.
        expect(counts).toEqual(
            new Map([
                ['ppt/slides/slide1.xml', 1],
                ['ppt/slides/slide2.xml', 3],
            ]),
        );
        const pictures = (xml: string) =>
            [...new DOMParser().parseFromString(xml, 'application/xml').getElementsByTagNameNS('*', 'pic')].map(
                (picture) => picture.getElementsByTagNameNS('*', 'cNvPr')[0]!.getAttribute('id'),
            );
        const slides = files.slides as Map<string, string>;
        const layout = (files.slideLayouts as Map<string, string>).get('ppt/slideLayouts/slideLayout1.xml')!;
        const master = (files.slideMasters as Map<string, string>).get('ppt/slideMasters/slideMaster1.xml')!;
        expect(pictures(slides.get('ppt/slides/slide2.xml')!)).toEqual(['2']);
        expect(pictures(layout)).toEqual([]);
        expect(pictures(master)).toEqual(['7']);
        expect(master).not.toMatch(/rId3|rId7/);

        // Every picture left can be drawn from inside the file.
        const drawn: [string | undefined, string | undefined][] = [
            [slides.get('ppt/slides/slide2.xml'), files.slideRels.get('ppt/slides/_rels/slide2.xml.rels')],
            [master, files.slideMasterRels.get('ppt/slideMasters/_rels/slideMaster1.xml.rels')],
        ];

        for (const [xml, relationships] of drawn) {
            expect(drawPictures(xml, relationships)).not.toContain('placeholder');
        }
    });

    it('leave a part without pictures, or one that does not parse, as it is', () => {
        expect(removeOutsidePictures(CLEAN_SLIDE, [])).toEqual({ xml: CLEAN_SLIDE, removed: 0 });
        expect(removeOutsidePictures('<p:pic>', [])).toEqual({ xml: '<p:pic>', removed: 0 });
        const inside = part('sld', pic(2, '<a:blip r:embed="rId2"/>'));
        expect(
            removeOutsidePictures(inside, [{ id: 'rId2', type: 'x/image', target: '../media/a.png', external: false }]),
        ).toEqual({ xml: inside, removed: 0 });
    });
});

describe('colours from the file', () => {
    it('are plain colours before the renderer sees them: no url(), no CSS syntax, in slides and themes', async () => {
        const fake = fakeDeps();

        await openPptx(bytesOf(FIXTURE), fake.deps);

        const files = fake.built()!;
        const slides = files.slides as Map<string, string>;
        const slide = slides.get('ppt/slides/slide1.xml')!;
        const theme = (files.themes as Map<string, string>).get('ppt/theme/theme1.xml')!;

        for (const xml of [slide, theme]) {
            expect(xml).not.toMatch(/url\(|tracker\.invalid|[()]/);
        }

        const parsed = new DOMParser().parseFromString(slide, 'application/xml');
        const colours = (name: string, attribute: string) =>
            [...parsed.getElementsByTagNameNS('*', name)].map((element) => element.getAttribute(attribute));
        expect(colours('srgbClr', 'val')).toEqual(['FFFFFF', '000000', '000000']);
        expect(colours('sysClr', 'lastClr')).toEqual(['000000']);
        expect(colours('prstClr', 'val')).toEqual(['black']);
        expect(colours('schemeClr', 'val')).toEqual(['tx1']);
        // A colour's transforms and the slide's text stay.
        expect(parsed.getElementsByTagNameNS('*', 'alpha')).toHaveLength(1);
        expect(parsed.documentElement.textContent).toContain('যোগ');

        const scheme = new DOMParser().parseFromString(theme, 'application/xml');
        expect(
            [...scheme.getElementsByTagNameNS('*', 'sysClr')].map((element) => [
                element.getAttribute('val'),
                element.getAttribute('lastClr'),
            ]),
        ).toEqual([
            ['windowText', '000000'],
            ['window', 'FFFFFF'],
        ]);
        expect(
            [...scheme.getElementsByTagNameNS('*', 'srgbClr')].map((element) => element.getAttribute('val')),
        ).toEqual(['000000', 'ED7D31']);

        // A part with nothing to fix is handed on as it came; bytes (media) are left alone.
        expect(slides.get('ppt/slides/slide2.xml')).toBe(CLEAN_SLIDE);
        expect((files.media as Map<string, Uint8Array>).get('ppt/media/image1.png')).toEqual(new Uint8Array([1]));
    });

    it('leave a part without colours, or one that does not parse, as it is', () => {
        expect(normaliseColours('<p:sld/>')).toBe('<p:sld/>');
        expect(normaliseColours('<a:srgbClr val="x"')).toBe('<a:srgbClr val="x"');
        expect(normaliseColours(CLEAN_SLIDE)).toBe(CLEAN_SLIDE);
    });
});

describe('opening, stopped', () => {
    it('stops before loading the renderer when the author has already stopped', async () => {
        const fake = fakeDeps();
        const controller = new AbortController();
        controller.abort();

        await expect(openPptx(bytesOf(FIXTURE), fake.deps, controller.signal)).rejects.toMatchObject({
            kind: 'PptxCancelled',
        });
        expect(fake.deps.loadRenderer).not.toHaveBeenCalled();
    });

    it('stops after loading the renderer, before parsing the file', async () => {
        const fake = fakeDeps();
        const controller = new AbortController();
        vi.mocked(fake.deps.loadFonts).mockImplementationOnce(async () => {
            controller.abort();

            return [];
        });

        await expect(openPptx(bytesOf(FIXTURE), fake.deps, controller.signal)).rejects.toMatchObject({
            kind: 'PptxCancelled',
        });
        expect(fake.renderer.parseZipLazyMedia).not.toHaveBeenCalled();
    });
});

describe('containment helpers', () => {
    it('strip external relationships and keep the others', () => {
        const stripped = stripExternalRelationships(EXTERNAL);

        expect(stripped).toContain('rId1');
        expect(stripped).not.toContain('rId4');
        expect(stripped).not.toContain('rId5');
        expect(stripExternalRelationships('<Relationships/>')).toBe('<Relationships/>');

        const files: RendererFiles = {
            presentationRels: EXTERNAL,
            slideRels: new Map([['a', EXTERNAL]]),
            slideLayoutRels: new Map([['b', EXTERNAL]]),
            slideMasterRels: new Map(),
        };
        containFiles(files);
        expect(
            [files.presentationRels, ...files.slideRels.values(), ...files.slideLayoutRels.values()].join(''),
        ).not.toContain('External');
    });

    it('keep only fragment references, and blob or data-image URLs on pictures', () => {
        expect(isSafeSlideUrl('#clip1', false)).toBe(true);
        expect(isSafeSlideUrl('blob:http://localhost/x', true)).toBe(true);
        expect(isSafeSlideUrl('data:image/png;base64,AAAA', true)).toBe(true);
        expect(isSafeSlideUrl('blob:http://localhost/x', false)).toBe(false);
        expect(isSafeSlideUrl('https://example.invalid/x.png', true)).toBe(false);
        expect(isSafeSlideUrl('javascript:alert(1)', true)).toBe(false);
        expect(isSafeSlideUrl('data:text/html,<script>', true)).toBe(false);
    });

    it('sanitise a slide: links unwrapped, media and scripts removed, a video leaves its poster', () => {
        const root = document.createElement('div');
        root.innerHTML =
            '<a href="mailto:x@example.invalid"><b>লেখা</b></a><script>1</script><iframe src="https://x.invalid"></iframe>' +
            '<video poster="blob:http://localhost/p" src="https://x.invalid/v.mp4"></video>' +
            '<video src="https://x.invalid/v.mp4"></video><img srcset="https://x.invalid/a.png 2x" src="blob:http://localhost/i">' +
            '<div style="background: image-set(&quot;https://x.invalid/a.png&quot; 1x); width: 10px"></div>' +
            '<svg><a href="https://x.invalid"><text font-family="Kalpurush">ক</text></a><use href="https://x.invalid/s.svg#a"></use></svg>';

        const families = sanitizeSlideDom(root);

        expect(root.querySelectorAll('a, script, iframe, video')).toHaveLength(0);
        expect(root.textContent).toContain('লেখা');
        expect(root.querySelector('img[src="blob:http://localhost/p"]')).not.toBeNull();
        expect(root.innerHTML).not.toContain('x.invalid');
        expect(root.querySelector('div')!.getAttribute('style') ?? '').not.toContain('image-set');
        expect(root.querySelector('text')!.getAttribute('font-family')).toBe(`Kalpurush, "${BANGLA_FALLBACK}"`);
        expect([...families]).toEqual(['Kalpurush']);
    });
});
