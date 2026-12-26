/**
 * Stand-ins for the browser, so the scene converter can run end to end in jsdom (O-16): a renderer that "draws"
 * the shapes of a deck's slide XML as plain elements, a rasteriser that makes a picture whose bytes say what was
 * photographed (so identical shapes give identical pictures), and layout measuring from the shape's own box.
 * Only these browser parts are fake; the zip reading, the XML reading, the builder and the converter are real.
 */
import { vi } from 'vitest';

import type {
    HtmlToImageApi,
    PptxRendererApi,
    RasterOptions,
    RendererFiles,
    RendererPresentation,
    RendererSlide,
    StudioFont,
} from '@/components/authoring/slides/pptxDeck';
import type { SceneConvertDeps } from '@/components/authoring/slides/scene/convert';
import { zip } from '@/components/authoring/__tests__/zipFixtures';
import { hashBlob } from '@/components/authoring/slides/scene/hash';
import type { NodeMetrics, RunRef } from '@/components/authoring/slides/scene/model';
import { Parts } from '@/components/authoring/slides/scene/parts';
import type { InflateRaw } from '@/components/authoring/slides/zipReader';
import type { SceneRect } from '@/components/slides/scene/types';

import EDGE_URL from '../../../../../../../tests/Fixtures/pptx/scene-edge-cases.pptx?inline';
import FIXTURE_URL from '../../../../../../../tests/Fixtures/pptx/robot-mission-scene.pptx?inline';

function bytesOfInline(url: string): ArrayBuffer {
    const binary = atob(url.slice(url.indexOf(',') + 1));
    const bytes = new Uint8Array(binary.length);

    for (let index = 0; index < binary.length; index++) {
        bytes[index] = binary.charCodeAt(index);
    }

    return bytes.buffer;
}

/** The committed interactive-deck fixture (tests/Fixtures/pptx/robot-mission-scene.pptx), as bytes. */
export function sceneFixtureBytes(): ArrayBuffer {
    return bytesOfInline(FIXTURE_URL);
}

/** The committed edge-case deck (tests/Fixtures/pptx/scene-edge-cases.pptx), as bytes. */
export function sceneEdgeFixtureBytes(): ArrayBuffer {
    return bytesOfInline(EDGE_URL);
}

const EMU_PER_PIXEL = 9525;
const SHAPE_ELEMENTS = ['sp', 'pic', 'cxnSp', 'graphicFrame', 'grpSp'];
/** Stored entries need no inflating; the stream goes straight through. */
const identity: InflateRaw = (input) => input;

interface FakeShape {
    id: string;
    name: string;
    type: string;
    /** The box the file gives, unturned. */
    rect: SceneRect;
    /** The turn, in degrees; the drawing then shows the box around the turned shape. */
    rotation: number;
    text: string;
    filled: boolean;
    look: string;
}

function childrenOf(element: Element, name: string): Element[] {
    return Array.from(element.children).filter((child) => child.localName === name);
}

/** The shapes of a slide's XML (the direct children of its shape tree), with their boxes in pixels. */
function shapesOf(xml: string): FakeShape[] {
    const document = new DOMParser().parseFromString(xml, 'application/xml');
    const tree = document.getElementsByTagNameNS('*', 'spTree')[0];
    const shapes: FakeShape[] = [];

    for (const element of Array.from(tree?.children ?? [])) {
        if (!SHAPE_ELEMENTS.includes(element.localName)) {
            continue;
        }

        const properties = element.getElementsByTagNameNS('*', 'cNvPr')[0];

        if (properties === undefined) {
            continue;
        }

        const transform = element.getElementsByTagNameNS('*', 'xfrm')[0];
        const off = transform === undefined ? undefined : childrenOf(transform, 'off')[0];
        const ext = transform === undefined ? undefined : childrenOf(transform, 'ext')[0];
        const text = Array.from(element.getElementsByTagNameNS('*', 't'))
            .map((node) => node.textContent ?? '')
            .join(' ');
        const geometry = element.getElementsByTagNameNS('*', 'prstGeom')[0]?.getAttribute('prst') ?? '';
        const shapeProperties = childrenOf(element, 'spPr')[0];
        const filled =
            element.localName === 'pic' ||
            geometry === 'roundRect' ||
            (shapeProperties !== undefined && childrenOf(shapeProperties, 'solidFill').length > 0);
        const num = (value: string | null | undefined) => Number(value ?? 0) / EMU_PER_PIXEL;
        const rotation = Number(transform?.getAttribute('rot') ?? 0) / 60_000;

        shapes.push({
            id: properties.getAttribute('id') ?? '',
            name: properties.getAttribute('name') ?? '',
            type: element.localName === 'pic' ? 'picture' : element.localName === 'grpSp' ? 'group' : 'shape',
            rect: {
                x: num(off?.getAttribute('x')),
                y: num(off?.getAttribute('y')),
                w: num(ext?.getAttribute('cx')),
                h: num(ext?.getAttribute('cy')),
            },
            rotation,
            text,
            filled,
            look: `${element.localName}|${geometry}|${filled ? 'fill' : 'plain'}|${text}`,
        });
    }

    return shapes;
}

/** The box a browser reports for a shape: the box around the turned shape (the shape's own box when it is not turned). */
function turned(shape: FakeShape): SceneRect {
    const turn = (shape.rotation * Math.PI) / 180;

    if (turn === 0) {
        return shape.rect;
    }

    const cos = Math.abs(Math.cos(turn));
    const sin = Math.abs(Math.sin(turn));
    const w = shape.rect.w * cos + shape.rect.h * sin;
    const h = shape.rect.w * sin + shape.rect.h * cos;

    return { x: shape.rect.x + shape.rect.w / 2 - w / 2, y: shape.rect.y + shape.rect.h / 2 - h / 2, w, h };
}

/** Where the text of a shape is: a centred line for a button, a line at the top left for a text box. */
function textRectOf(shape: FakeShape): SceneRect | null {
    if (shape.text.trim() === '') {
        return null;
    }

    const w = Math.min(shape.rect.w, 24 * [...shape.text].length + 8);
    const h = Math.min(shape.rect.h, 40);

    return shape.filled
        ? { x: shape.rect.x + (shape.rect.w - w) / 2, y: shape.rect.y + (shape.rect.h - h) / 2, w, h }
        : { x: shape.rect.x + 7, y: shape.rect.y + 4, w, h };
}

const rectText = (rect: SceneRect) => `${rect.x},${rect.y},${rect.w},${rect.h}`;
const parseRect = (value: string): SceneRect => {
    const [x, y, w, h] = value.split(',').map(Number);

    return { x: x!, y: y!, w: w!, h: h! };
};

export interface FakeOptions {
    /** Slides (by number) whose drawing never finishes. */
    hang?: number[];
    /** Slides (by number) whose drawing fails. */
    fail?: number[];
    /** The renderer draws its shapes in the opposite order: the model-to-drawing mapping does not hold. */
    scramble?: boolean;
    /** Shape ids the renderer does not draw at all, on every slide. */
    omit?: string[];
    /** Called as each slide is drawn (its number), for tests that stop the conversion part way. */
    onRender?: (slide: number) => void;
    /** Shape ids the renderer reports an error for (`onNodeError`), on every slide. */
    fail_nodes?: string[];
    /** The page size the renderer reports, in CSS pixels (default 1280 x 720). */
    pageSize?: { width: number; height: number };
    /** How the deck's parts are inflated (default: they are stored, not compressed, as the committed fixtures are). */
    inflateRaw?: InflateRaw;
    /** What reading a picture of the deck (its blob: URL) answers, as a data: URL; default a tiny stand-in. */
    pictureData?: (url: string) => string;
    /** The options each slide was rendered with (`onNavigate` is there when links are drawn in the link colour). */
    onOptions?: (slide: number, options: { onNavigate?: unknown }) => void;
    /**
     * Hand the renderer's parsed package the deck's own relationship parts (slides, layouts, masters), as the real
     * renderer does, so that `openPptx` sees which pictures are linked from outside the file and takes them out. Off
     * by default: most decks of the tests have no pictures, and what the fake draws does not change either way (it
     * draws from the slide XML as the file wrote it).
     */
    relationships?: boolean;
}

export interface RasterCall {
    /** The shapes that were in the slide when it was photographed, by their ids (`decor` is the layout). */
    kept: string[];
    transparent: boolean;
    pixelRatio: number;
}

const FONTS: StudioFont[] = [
    { weight: '400', subset: 'bengali', bytes: new Uint8Array([1, 2, 3]).buffer },
    { weight: '400', subset: 'latin', bytes: new Uint8Array([4]).buffer },
    { weight: '700', subset: 'bengali', bytes: new Uint8Array([5]).buffer },
    { weight: '700', subset: 'latin', bytes: new Uint8Array([6]).buffer },
];

const EMPTY_RELS = '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"/>';

/** The browser parts of the converter for a deck, with a record of what they were asked to do. */
export async function fakeSceneDeps(deck: ArrayBuffer, options: FakeOptions = {}) {
    const inflate = options.inflateRaw ?? identity;
    const parts = new Parts(new Uint8Array(deck), inflate);
    const slideXml = new Map<string, string>();

    for (const name of parts.names().sort((a, b) => a.localeCompare(b, 'en', { numeric: true }))) {
        if (/^ppt\/slides\/slide\d+\.xml$/i.test(name)) {
            slideXml.set(name, (await parts.read(name))!);
        }
    }

    /** The deck's relationship parts by the renderer's key (`slideRels` …), each by its part path. */
    const relationshipParts = {
        slideRels: new Map<string, string>(),
        slideLayoutRels: new Map<string, string>(),
        slideMasterRels: new Map<string, string>(),
    };

    if (options.relationships) {
        for (const name of parts.names()) {
            const key = /^ppt\/slides\/_rels\/[^/]+\.rels$/i.test(name)
                ? 'slideRels'
                : /^ppt\/slideLayouts\/_rels\/[^/]+\.rels$/i.test(name)
                  ? 'slideLayoutRels'
                  : /^ppt\/slideMasters\/_rels\/[^/]+\.rels$/i.test(name)
                    ? 'slideMasterRels'
                    : null;

            if (key !== null) {
                relationshipParts[key].set(name, (await parts.read(name))!);
            }
        }
    }

    const rasterCalls: RasterCall[] = [];
    const rendered: number[] = [];
    const disposed: number[] = [];
    const unmounted: number[] = [];
    let mountedNow = 0;

    const renderer: PptxRendererApi = {
        RECOMMENDED_ZIP_LIMITS: Object.freeze({ maxEntries: 4000 }),
        parseZipLazyMedia: vi.fn(async (): Promise<RendererFiles> => ({
            presentationRels: EMPTY_RELS,
            slideRels: new Map(relationshipParts.slideRels),
            slideLayoutRels: new Map(relationshipParts.slideLayoutRels),
            slideMasterRels: new Map(relationshipParts.slideMasterRels),
            slides: new Map(slideXml),
        })),
        buildPresentation: vi.fn((): RendererPresentation => {
            const slides = [...slideXml].map(([path, xml], index) => {
                const slide: RendererSlide & { nodes: unknown[] } = {
                    index,
                    slidePath: path,
                    hidden: /<p:sld\b[^>]*\bshow="0"/.test(xml),
                    rels: new Map(),
                    nodes: [],
                };
                // The model lists every shape, also one the renderer then fails to draw.
                slide.nodes = shapesOf(xml).map((shape) => ({
                    id: Number(shape.id),
                    name: shape.name,
                    nodeType: shape.type,
                    position: { x: shape.rect.x, y: shape.rect.y },
                    size: { w: shape.rect.w, h: shape.rect.h },
                    rotation: shape.rotation,
                }));

                return slide;
            });

            return {
                width: options.pageSize?.width ?? 1280,
                height: options.pageSize?.height ?? 720,
                slides,
                layouts: new Map(),
                masters: new Map(),
            };
        }),
        renderSlide: vi.fn((_presentation, slide, renderOptions) => {
            const number = slide.index + 1;
            options.onRender?.(number);
            options.onOptions?.(number, renderOptions as { onNavigate?: unknown });

            for (const id of options.fail_nodes ?? []) {
                renderOptions.onNodeError(id, new Error('shape failed'));
            }

            rendered.push(number);
            const element = document.createElement('div');
            element.dataset.slide = String(number);
            // The layout's own shape comes first, as the renderer draws layout and master shapes before the slide's.
            const decor = document.createElement('div');
            decor.dataset.id = 'decor';
            decor.dataset.look = 'decor';
            decor.dataset.rect = rectText({ x: 0, y: 0, w: 1280, h: 720 });
            element.append(decor);
            let shapes = shapesOf(slideXml.get(slide.slidePath)!).filter((shape) => !options.omit?.includes(shape.id));

            if (options.scramble) {
                shapes = [...shapes].reverse();
            }

            for (const shape of shapes) {
                const drawn = turned(shape);
                const child = document.createElement('div');
                child.dataset.id = shape.id;
                child.dataset.look = shape.look;
                child.dataset.rect = rectText(drawn);
                child.dataset.filled = shape.filled ? '1' : '0';
                const textRect = textRectOf(shape);

                if (textRect !== null) {
                    child.dataset.textRect = rectText(textRect);
                }

                child.textContent = shape.text;

                // A picture is drawn as an image whose file the renderer holds as a blob: URL.
                if (shape.type === 'picture') {
                    const image = document.createElement('img');
                    image.setAttribute('src', `blob:fake/${shape.id}`);
                    child.append(image);
                }
                element.append(child);
            }

            return {
                element,
                ready: options.hang?.includes(number)
                    ? new Promise<void>(() => undefined)
                    : options.fail?.includes(number)
                      ? Promise.reject(new Error('broken'))
                      : Promise.resolve(),
                dispose: () => disposed.push(number),
            };
        }),
    };

    const rasterizer: HtmlToImageApi = {
        toCanvas: vi.fn(async (node: HTMLElement, raster: RasterOptions) => {
            const children = Array.from(node.children) as HTMLElement[];
            const transparent = raster.backgroundColor === '';
            rasterCalls.push({
                kept: children.map((child) => child.dataset.id ?? ''),
                transparent,
                pixelRatio: raster.pixelRatio,
            });
            // What the picture shows: a layer is the look of its shape alone (not where it lies); a slide is
            // every look at its place.
            const sig = transparent
                ? children.map((child) => child.dataset.look).join(';')
                : children.map((child) => `${child.dataset.look}@${child.dataset.rect}`).join(';');

            return {
                width: Math.round(raster.width * raster.pixelRatio),
                height: Math.round(raster.height * raster.pixelRatio),
                sig,
            } as unknown as HTMLCanvasElement;
        }),
    };

    const deps: SceneConvertDeps = {
        loadRenderer: vi.fn(async () => renderer),
        loadRasterizer: vi.fn(async () => rasterizer),
        loadFonts: vi.fn(async () => FONTS),
        inflateRaw: inflate,
        toBlob: vi.fn(async (canvas: HTMLCanvasElement, type: string) => {
            const { sig, width, height } = canvas as unknown as { sig: string; width: number; height: number };

            return new Blob([`${type}|${width}x${height}|${sig}`], { type });
        }),
        settle: vi.fn(async () => undefined),
        readPicture: vi.fn(async (url: string) => options.pictureData?.(url) ?? `data:image/png;base64,${btoa(url)}`),
        mount: vi.fn((element: HTMLElement) => {
            const number = Number(element.dataset.slide);
            const host = document.createElement('div');
            host.attachShadow({ mode: 'open' }).append(element);
            document.body.append(host);
            mountedNow++;

            return () => {
                unmounted.push(number);
                mountedNow--;
                host.remove();
            };
        }),
        measure: (child): NodeMetrics => {
            const text = (child.textContent ?? '').replace(/\s+/g, ' ').trim();

            return {
                rect: parseRect(child.dataset.rect ?? '0,0,0,0'),
                textRect: child.dataset.textRect === undefined ? null : parseRect(child.dataset.textRect),
                text,
                filled: child.dataset.filled === '1',
                lines: 1,
                placeholder: /^(Render Error|Image not found|Unsupported format)/.test(text),
            };
        },
        // The linked words, side by side along the top of the shape: 100 px wide, 30 high, 120 px apart.
        locateRuns: (child, _slide, runs: readonly RunRef[]) => {
            const home = parseRect(child.dataset.rect ?? '0,0,0,0');

            return runs.map((run, index) =>
                (child.textContent ?? '').includes(run.text.trim())
                    ? { x: home.x + index * 120, y: home.y, w: 100, h: 30 }
                    : null,
            );
        },
        crop: (canvas, _x, _y, w, h) => {
            const { sig } = canvas as unknown as { sig: string };

            return { width: w, height: h, sig } as unknown as HTMLCanvasElement;
        },
        hash: hashBlob,
        yieldToPage: () => Promise.resolve(),
    };

    return {
        deps,
        renderer,
        rasterizer,
        rasterCalls,
        rendered,
        disposed,
        unmounted,
        /** Slides drawn and not yet taken down (0 when everything was released). */
        mounted: () => mountedNow,
    };
}

const NS =
    'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"';
const RT = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
/** Relationships as the file writes them; `true` as the fourth item marks a target outside the file. */
const relsOf = (list: [string, string, string, boolean?][]) =>
    '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' +
    list
        .map(
            ([id, type, target, external]) =>
                `<Relationship Id="${id}" Type="${RT}/${type}" Target="${target}"${external ? ' TargetMode="External"' : ''}/>`,
        )
        .join('') +
    '</Relationships>';

/** The XML of a slide with these shapes (already written as XML) and timing; `hidden` adds `show="0"`. */
export function slideOf(
    shapes: string,
    { timing = '', hidden = false }: { timing?: string; hidden?: boolean } = {},
): string {
    return `<p:sld ${NS}${hidden ? ' show="0"' : ''}><p:cSld><p:spTree>${shapes}</p:spTree></p:cSld>${timing}</p:sld>`;
}

/** A shape written as PowerPoint does, with an optional link on its text; the box is in pixels. */
export function shapeOf(
    id: number,
    box: [number, number, number, number],
    text: string,
    link?: string,
    { fill = false }: { fill?: boolean } = {},
): string {
    const px = (value: number) => Math.round(value * EMU_PER_PIXEL);

    return (
        `<p:sp><p:nvSpPr><p:cNvPr id="${id}" name="Shape ${id}"/></p:nvSpPr><p:spPr><a:xfrm><a:off x="${px(box[0])}" y="${px(box[1])}"/>` +
        `<a:ext cx="${px(box[2])}" cy="${px(box[3])}"/></a:xfrm>${fill ? '<a:solidFill><a:srgbClr val="FFC000"/></a:solidFill>' : ''}</p:spPr>` +
        `<p:txBody><a:p><a:r><a:rPr>${link ? `<a:hlinkClick r:id="" action="${link}"/>` : ''}</a:rPr><a:t>${text}</a:t></a:r></a:p></p:txBody></p:sp>`
    );
}

/**
 * A small presentation (stored entries) of these slides, 1280 x 720 px, in the order given. `more` gives a slide (by its
 * number, from 1) relationships besides its layout: `[id, type, target, external?]`.
 */
export function deckOf(
    slides: string[],
    extra: { name: string; data: string }[] = [],
    more: Record<number, [string, string, string, boolean?][]> = {},
): Promise<ArrayBuffer> {
    return zip([
        { name: '_rels/.rels', data: relsOf([['rId1', 'officeDocument', 'ppt/presentation.xml']]) },
        {
            name: 'ppt/presentation.xml',
            data:
                `<p:presentation ${NS}><p:sldIdLst>` +
                slides.map((_, index) => `<p:sldId id="${256 + index}" r:id="rId${index + 2}"/>`).join('') +
                '</p:sldIdLst><p:sldSz cx="12192000" cy="6858000"/></p:presentation>',
        },
        {
            name: 'ppt/_rels/presentation.xml.rels',
            data: relsOf([
                ['rId1', 'slideMaster', 'slideMasters/slideMaster1.xml'],
                ...slides.map((_, index): [string, string, string] => [
                    `rId${index + 2}`,
                    'slide',
                    `slides/slide${index + 1}.xml`,
                ]),
            ]),
        },
        { name: 'ppt/slideMasters/slideMaster1.xml', data: `<p:sldMaster ${NS}><p:cSld/></p:sldMaster>` },
        {
            name: 'ppt/slideMasters/_rels/slideMaster1.xml.rels',
            data: relsOf([['rId1', 'theme', '../theme/theme1.xml']]),
        },
        {
            name: 'ppt/theme/theme1.xml',
            data: `<a:theme ${NS}><a:themeElements><a:fontScheme name="x"><a:majorFont><a:latin typeface="Calibri Light"/></a:majorFont><a:minorFont><a:latin typeface="Calibri"/></a:minorFont></a:fontScheme></a:themeElements></a:theme>`,
        },
        ...slides.flatMap((xml, index) => [
            { name: `ppt/slides/slide${index + 1}.xml`, data: xml },
            {
                name: `ppt/slides/_rels/slide${index + 1}.xml.rels`,
                data: relsOf([['rId1', 'slideLayout', '../slideLayouts/slideLayout1.xml'], ...(more[index + 1] ?? [])]),
            },
        ]),
        { name: 'ppt/slideLayouts/slideLayout1.xml', data: `<p:sldLayout ${NS}><p:cSld/></p:sldLayout>` },
        {
            name: 'ppt/slideLayouts/_rels/slideLayout1.xml.rels',
            data: relsOf([['rId1', 'slideMaster', '../slideMasters/slideMaster1.xml']]),
        },
        ...extra,
    ]);
}
