/**
 * Turns a PowerPoint `.pptx` into picture slides in the author's browser
 * (owner decision O-10); the server never sees the `.pptx`, only one PNG (or,
 * for a very large picture, JPEG) per slide, which it checks and re-encodes
 * like any other picture. This is the only file that names
 * `@aiden0z/pptx-renderer` and `html-to-image`, and only `loadPptxRenderer`
 * and `loadHtmlToImage` do, each through `import()`: both packages (with
 * echarts, jszip and mtx-decompressor) load only once an author chooses a
 * `.pptx`, and never on a learner page. Every other export takes its
 * dependencies as arguments, so the tests inject fakes.
 *
 * Safety (untrusted input drawn in a privileged Studio page):
 * - the file is at most 30 MB and is opened with `RECOMMENDED_ZIP_LIMITS`
 *   and lazily decoded media; opening stops at its next step once the
 *   author stops or leaves the page; at most the deck's room of slides is
 *   drawn, each within 20 seconds (a slide still drawing then is abandoned);
 * - before the slide model is built, every relationship with
 *   `TargetMode="External"` is removed (hyperlinks, pictures, sounds and
 *   videos linked from the internet, linked OLE objects), and again from the
 *   built model. A picture whose only source was such a relationship is taken
 *   out of its slide, layout or master first (`removeOutsidePictures`), so the
 *   renderer never draws its own English "Image not found" box into a slide
 *   picture; the importer tells the author, slide by slide. Every colour in every XML part is normalised
 *   (`normaliseColours`: six hex digits, or a plain colour name), because the
 *   renderer copies colour values into CSS gradients as written, where
 *   `000000 0%), url(https://…` would be a remote background layer. The
 *   renderer draws each slide attached to the page's own body (to measure
 *   its text) before `sanitizeSlideDom` can run, so these steps, not the
 *   sanitiser, keep the file's URLs out; the page's Content-Security-Policy
 *   (`SpaShell`: pictures, media, fonts and fetches only from the
 *   application's origin, `blob:` and `data:`) blocks whatever might slip
 *   past them. No navigation callback is given, so slide-jump links are
 *   plain text; the PDF.js fallback for EMF previews is switched off
 *   (`pdfjs: false`), so no worker or module is ever loaded by the renderer;
 * - the renderer builds its DOM with `createElement`, `textContent` and
 *   CSSOM setters (its one markup assignment sets text it has escaped); its tag
 *   and attribute names are its own, never the file's. Each rendered slide
 *   is still sanitised by `sanitizeSlideDom` before it is attached, and
 *   again once its pictures have arrived: links are unwrapped, media,
 *   frames, forms, scripts and styles removed, event attributes dropped, and
 *   only `blob:`/`data:image` URLs (from inside the file) and `#fragment`
 *   references kept, in attributes and inline styles;
 * - the sanitised slide is attached only inside a closed shadow root of an
 *   off-screen, `inert`, `aria-hidden` host (at once: two frames after
 *   drawing, the renderer re-measures its text boxes and drops any it finds
 *   detached from the page), and rasterised by html-to-image,
 *   which draws it as an SVG image (a context where nothing runs or loads)
 *   with the fonts given here as data URLs (it never reads the page's own
 *   stylesheets or fetches a font). Its pictures are handed over as `data:`
 *   URLs read for that slide (`inlinePictures`): html-to-image keeps every
 *   URL it fetches itself, as base64, in a module cache that is never
 *   emptied, so `close()` could otherwise release nothing.
 */
import hindBengali400 from '../../../../fonts/hind-siliguri/hind-siliguri-400-bengali.woff2?url';
import hindLatin400 from '../../../../fonts/hind-siliguri/hind-siliguri-400-latin.woff2?url';
import hindBengali700 from '../../../../fonts/hind-siliguri/hind-siliguri-700-bengali.woff2?url';
import hindLatin700 from '../../../../fonts/hind-siliguri/hind-siliguri-700-latin.woff2?url';
import {
    captionOf,
    isLegacyPpt,
    PptxPackageError,
    type PptxSlideInfo,
    readPptxPackage,
    relsPathOf,
    resolvePart,
    UNICODE_BANGLA_FONTS,
} from './pptxPackage';
import { browserInflateRaw, type InflateRaw } from './zipReader';

export { CAPTION_MAX, captionOf, isBijoyFont, isLegacyPpt, UNICODE_BANGLA_FONTS } from './pptxPackage';
export type { PptxSlideInfo } from './pptxPackage';

export const PPTX_MAX_BYTES = 30 * 1024 * 1024;
/** How long one slide may take to draw and rasterise. */
export const SLIDE_TIMEOUT_MS = 20_000;
/** Each slide becomes a picture whose longer side is 1600 px (the image pipeline's output size). */
export const SLIDE_LONG_SIDE = 1600;
/** A PNG above the picture upload limit is sent as a JPEG instead. */
export const PNG_MAX_BYTES = 5 * 1024 * 1024;
export const JPEG_QUALITY = 0.9;
/** The time on screen of every slide made from a PowerPoint slide. */
export const PPTX_SLIDE_HOLD = 8;
/** The family added to the end of every font list, so Bangla in any other font is drawn in Hind Siliguri. */
export const BANGLA_FALLBACK = 'VTH Bangla';

export type PptxErrorName =
    | 'PptxNotPptx'
    | 'PptxLegacy'
    | 'PptxTooLarge'
    | 'PptxUnreadable'
    | 'PptxNoSlides'
    | 'PptxSlideTimeout'
    | 'PptxSlideFailed'
    | 'PptxCancelled';

/** A refusal of the PowerPoint reading step; the scene importer words it through `authoring.scene.errors.*`. */
export class PptxDeckError extends Error {
    constructor(
        public readonly kind: PptxErrorName,
        public readonly slide: number | null = null,
    ) {
        super(slide === null ? kind : `${kind} (slide ${slide})`);
        this.name = kind;
    }
}

// ——— The narrow parts of the two packages this file uses ———

export interface RendererRelationship {
    type?: string;
    target?: string;
    targetMode?: string;
}
type Relationships = Map<string, RendererRelationship>;

export interface RendererSlide {
    index: number;
    hidden?: boolean;
    slidePath: string;
    rels: Relationships;
}
export interface RendererPresentation {
    width: number;
    height: number;
    slides: RendererSlide[];
    layouts?: Map<string, { rels?: Relationships }>;
    masters?: Map<string, { rels?: Relationships }>;
}
/**
 * The renderer's parsed package: XML text, alone or in maps by part name (media and fonts are bytes). Only
 * the relationship parts are named here; `containFiles` goes through every other XML part generically, so a
 * part the renderer starts reading after an upgrade is covered too.
 */
export interface RendererFiles {
    presentationRels: string;
    slideRels: Map<string, string>;
    slideLayoutRels: Map<string, string>;
    slideMasterRels: Map<string, string>;
    chartRels?: Map<string, string>;
    [part: string]: unknown;
}
export interface FontFaceConfig {
    family: string;
    source: ArrayBuffer;
    descriptors?: FontFaceDescriptors;
}
export interface RenderOptions {
    mediaUrlCache: Map<string, string>;
    fontFaces: readonly FontFaceConfig[];
    pdfjs: false;
    onNodeError: (nodeId: string, error: unknown) => void;
}
export interface RendererSlideHandle {
    readonly element: HTMLElement;
    readonly ready: Promise<void>;
    dispose(): void;
}
export type ZipLimits = Readonly<Record<string, number>>;
export interface PptxRendererApi {
    RECOMMENDED_ZIP_LIMITS: ZipLimits;
    parseZipLazyMedia(buffer: ArrayBuffer, limits: ZipLimits): Promise<RendererFiles>;
    buildPresentation(files: RendererFiles, options: { lazySlides: boolean }): RendererPresentation;
    renderSlide(presentation: RendererPresentation, slide: RendererSlide, options: RenderOptions): RendererSlideHandle;
}

export interface RasterOptions {
    width: number;
    height: number;
    pixelRatio: number;
    backgroundColor: string;
    fontEmbedCSS: string;
    cacheBust: false;
    skipAutoScale: true;
    imagePlaceholder: string;
}
export interface HtmlToImageApi {
    toCanvas(node: HTMLElement, options: RasterOptions): Promise<HTMLCanvasElement>;
}

/** Imports the renderer. One of the two functions that name a package. */
export async function loadPptxRenderer(): Promise<PptxRendererApi> {
    return (await import('@aiden0z/pptx-renderer')) as unknown as PptxRendererApi;
}

/** Imports the rasteriser. One of the two functions that name a package. */
export async function loadHtmlToImage(): Promise<HtmlToImageApi> {
    return (await import('html-to-image')) as unknown as HtmlToImageApi;
}

// ——— Fonts: the self-hosted Hind Siliguri ———

const BENGALI_RANGE =
    'U+0951-0952, U+0964-0965, U+0980-09FE, U+1CD0, U+1CD2, U+1CD5-1CD6, U+1CD8, U+1CE1, U+1CEA, U+1CED, U+1CF2, U+1CF5-1CF7, U+200C-200D, U+20B9, U+25CC, U+A8F1';
const LATIN_RANGE =
    'U+0000-00FF, U+0131, U+0152-0153, U+02BB-02BC, U+02C6, U+02DA, U+02DC, U+0304, U+0308, U+0329, U+2000-206F, U+20AC, U+2122, U+2191, U+2193, U+2212, U+2215, U+FEFF, U+FFFD';

export interface StudioFont {
    weight: '400' | '700';
    subset: 'bengali' | 'latin';
    bytes: ArrayBuffer;
}
export type LoadFonts = () => Promise<StudioFont[]>;

/** Fetches the four Hind Siliguri files the Studio needs from the application's own build. */
export const loadStudioFonts: LoadFonts = async () => {
    const files = [
        { weight: '400', subset: 'bengali', url: hindBengali400 },
        { weight: '400', subset: 'latin', url: hindLatin400 },
        { weight: '700', subset: 'bengali', url: hindBengali700 },
        { weight: '700', subset: 'latin', url: hindLatin700 },
    ] as const;

    return Promise.all(
        files.map(async ({ weight, subset, url }) => {
            const response = await fetch(url, { credentials: 'same-origin' });

            if (!response.ok) {
                throw new Error(`font ${response.status}`);
            }

            return { weight, subset, bytes: await response.arrayBuffer() };
        }),
    );
};

const MAPPED = new Set(UNICODE_BANGLA_FONTS.map((family) => family.toLowerCase()));

/**
 * The faces handed to the renderer: every Unicode Bangla typeface a deck may name without embedding it is
 * drawn with Hind Siliguri, and `VTH Bangla` (Bangla letters only) closes every font list.
 */
export function fontFacesFor(fonts: StudioFont[]): FontFaceConfig[] {
    const faces: FontFaceConfig[] = [];
    const range = (font: StudioFont) => (font.subset === 'bengali' ? BENGALI_RANGE : LATIN_RANGE);

    for (const family of UNICODE_BANGLA_FONTS) {
        for (const font of fonts) {
            faces.push({ family, source: font.bytes, descriptors: { weight: font.weight, unicodeRange: range(font) } });
        }
    }

    for (const font of fonts.filter((entry) => entry.subset === 'bengali')) {
        faces.push({
            family: BANGLA_FALLBACK,
            source: font.bytes,
            descriptors: { weight: font.weight, unicodeRange: BENGALI_RANGE },
        });
    }

    return faces;
}

function base64(bytes: ArrayBuffer): string {
    const view = new Uint8Array(bytes);
    let binary = '';

    for (let offset = 0; offset < view.length; offset += 0x8000) {
        binary += String.fromCharCode(...view.subarray(offset, offset + 0x8000));
    }

    return btoa(binary);
}

/**
 * The `@font-face` rules the rasteriser embeds in each slide picture: `VTH Bangla`, and Hind Siliguri under
 * every mapped family name the slide uses. Only data URLs, so nothing is fetched.
 */
export function fontEmbedCss(fonts: StudioFont[], families: Iterable<string>): string {
    const data = new Map(fonts.map((font) => [font, `data:font/woff2;base64,${base64(font.bytes)}`]));
    const used = [...new Set([...families].filter((family) => MAPPED.has(family.toLowerCase())))];
    const rule = (family: string, font: StudioFont) =>
        `@font-face{font-family:"${family.replace(/["\\]/g, '')}";font-style:normal;font-weight:${font.weight};` +
        `src:url(${data.get(font)}) format("woff2");unicode-range:${font.subset === 'bengali' ? BENGALI_RANGE : LATIN_RANGE};}`;

    return [
        ...fonts.filter((font) => font.subset === 'bengali').map((font) => rule(BANGLA_FALLBACK, font)),
        ...used.flatMap((family) => fonts.map((font) => rule(family, font))),
    ].join('\n');
}

// ——— Containment ———

/** Removes every relationship whose target lives outside the file. Returns the XML unchanged when it has none. */
export function stripExternalRelationships(xml: string): string {
    if (!/TargetMode\s*=\s*["']external["']/i.test(xml)) {
        return xml;
    }

    const document = new DOMParser().parseFromString(xml, 'application/xml');

    if (document.getElementsByTagName('parsererror').length > 0) {
        // Unreadable relationships: the renderer gets none rather than a partly read list.
        return '<?xml version="1.0" encoding="UTF-8"?><Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"/>';
    }

    for (const relationship of Array.from(document.getElementsByTagNameNS('*', 'Relationship'))) {
        if ((relationship.getAttribute('TargetMode') ?? '').trim().toLowerCase() === 'external') {
            relationship.remove();
        }
    }

    return new XMLSerializer().serializeToString(document);
}

/** An `sRGB` colour as OOXML writes it: exactly six hex digits. */
const HEX_COLOUR = /^[0-9A-Fa-f]{6}$/;
/** A colour name (`prstClr`, `schemeClr`, `sysClr`): letters and digits only. */
const COLOUR_NAME = /^[A-Za-z][A-Za-z0-9]{0,39}$/;

/**
 * The colour attributes the renderer copies into CSS as written (`srgbClr/@val` becomes `#val` inside
 * `linear-gradient(…)`, set with `style.background`), with the pattern each must match and the value that
 * replaces anything else. `sysClr/@lastClr` is always given, so the renderer never falls back to `@val`.
 */
const COLOUR_ATTRIBUTES: Record<string, { name: string; valid: RegExp; fallback: (element: Element) => string }[]> = {
    srgbClr: [{ name: 'val', valid: HEX_COLOUR, fallback: () => '000000' }],
    sysClr: [
        { name: 'val', valid: COLOUR_NAME, fallback: () => 'windowText' },
        {
            name: 'lastClr',
            valid: HEX_COLOUR,
            fallback: (element) => (element.getAttribute('val') === 'window' ? 'FFFFFF' : '000000'),
        },
    ],
    prstClr: [{ name: 'val', valid: COLOUR_NAME, fallback: () => 'black' }],
    schemeClr: [{ name: 'val', valid: COLOUR_NAME, fallback: () => 'tx1' }],
};

/**
 * Keeps one plain attribute of this local name, if valid; drops every other (a prefixed `x:val` too, which
 * the renderer reads when there is no plain one). Returns whether anything changed.
 */
function normaliseAttribute(element: Element, check: (typeof COLOUR_ATTRIBUTES)[string][number]): boolean {
    let kept = false;
    let changed = false;

    for (const attribute of Array.from(element.attributes)) {
        if (attribute.localName !== check.name) {
            continue;
        }

        if (!kept && attribute.namespaceURI === null && check.valid.test(attribute.value)) {
            kept = true;
            continue;
        }

        element.removeAttributeNode(attribute);
        changed = true;
    }

    if (!kept && (changed || check.name === 'lastClr')) {
        element.setAttribute(check.name, check.fallback(element));
        changed = true;
    }

    return changed;
}

/**
 * Makes every colour in an XML part a plain colour before the renderer reads it: a `srgbClr` value that is
 * not six hex digits (`000000 0%), url(https://…), linear-gradient(#000, #000` would otherwise become a
 * remote background layer) is replaced, and so are colour names that are not simple words. Returns the XML
 * unchanged when it has no colour to fix (or does not parse: the renderer, with the same parser, then
 * draws nothing from it).
 */
export function normaliseColours(xml: string): string {
    // An element's name is never escaped, so a part without the text "Clr" has no colour element at all.
    if (!xml.includes('Clr')) {
        return xml;
    }

    const document = new DOMParser().parseFromString(xml, 'application/xml');

    if (document.getElementsByTagName('parsererror').length > 0) {
        return xml;
    }

    let changed = false;

    for (const [localName, checks] of Object.entries(COLOUR_ATTRIBUTES)) {
        for (const element of Array.from(document.getElementsByTagNameNS('*', localName))) {
            for (const check of checks) {
                changed = normaliseAttribute(element, check) || changed;
            }
        }
    }

    return changed ? new XMLSerializer().serializeToString(document) : xml;
}

function isRelationshipPart(key: string): boolean {
    return /rels$/i.test(key);
}

interface PartRelationship {
    id: string;
    type: string;
    target: string;
    external: boolean;
}

/** The relationships a relationships part lists; none when it does not parse (the renderer then gets none). */
function relationshipsIn(xml: string): PartRelationship[] {
    const document = new DOMParser().parseFromString(xml, 'application/xml');

    if (document.getElementsByTagName('parsererror').length > 0) {
        return [];
    }

    return Array.from(document.getElementsByTagNameNS('*', 'Relationship')).map((relationship) => ({
        id: relationship.getAttribute('Id') ?? '',
        type: relationship.getAttribute('Type') ?? '',
        target: relationship.getAttribute('Target') ?? '',
        external: (relationship.getAttribute('TargetMode') ?? '').trim().toLowerCase() === 'external',
    }));
}

/** The elements of a picture that name its picture or its media by relationship. */
const PICTURE_SOURCES = new Set(['blip', 'svgBlip', 'videoFile', 'audioFile', 'wavAudioFile', 'quickTimeFile']);
/** Of those, the ones the renderer draws the picture from. */
const IMAGE_SOURCES = new Set(['blip', 'svgBlip']);

function ancestorNamed(element: Element, localName: string): boolean {
    for (let parent = element.parentElement; parent !== null; parent = parent.parentElement) {
        if (parent.localName === localName) {
            return true;
        }
    }

    return false;
}

function sourceAttributes(element: Element): Attr[] {
    return Array.from(element.attributes).filter(
        (attribute) => attribute.localName === 'embed' || attribute.localName === 'link',
    );
}

/**
 * Takes out of a part every picture (`p:pic`) whose picture came only through a relationship that is not
 * kept: one with an external target (removed by `stripExternalRelationships`), or one the part does not
 * have. The renderer would otherwise draw its own English placeholder ("Image not found", "Missing image
 * reference") in the picture's place, and that would be rasterised into the slide. A reference that is not
 * kept is dropped from a picture that still has another source. Returns the part (unchanged when there was
 * nothing to take out) and how many pictures from outside the file were taken out.
 */
export function removeOutsidePictures(
    xml: string,
    relationships: PartRelationship[],
): { xml: string; removed: number } {
    // An element's name is never escaped, so a part without the text "pic" has no picture at all.
    if (!/pic[\s>/]/.test(xml)) {
        return { xml, removed: 0 };
    }

    const document = new DOMParser().parseFromString(xml, 'application/xml');

    if (document.getElementsByTagName('parsererror').length > 0) {
        return { xml, removed: 0 };
    }

    const kept = new Set(relationships.filter((relationship) => !relationship.external).map(({ id }) => id));
    const outside = new Set(relationships.filter((relationship) => relationship.external).map(({ id }) => id));
    let removed = 0;
    let changed = false;

    for (const picture of Array.from(document.getElementsByTagNameNS('*', 'pic'))) {
        if (!document.documentElement.contains(picture)) {
            continue;
        }

        const sources = Array.from(picture.getElementsByTagNameNS('*', '*')).filter((element) =>
            PICTURE_SOURCES.has(element.localName),
        );
        let dropped = false;
        let fromOutside = false;

        for (const element of sources) {
            for (const attribute of sourceAttributes(element)) {
                const id = attribute.value.trim();

                if (!kept.has(id)) {
                    fromOutside ||= outside.has(id);
                    element.removeAttributeNode(attribute);
                    dropped = true;
                    changed = true;
                }
            }
        }

        const drawable = sources.some(
            (element) => IMAGE_SOURCES.has(element.localName) && sourceAttributes(element).length > 0,
        );

        if (dropped && !drawable) {
            // A picture written twice (mc:AlternateContent) is one picture on the slide.
            const fallback = ancestorNamed(picture, 'Fallback');
            picture.remove();
            removed += fromOutside && !fallback ? 1 : 0;
        }
    }

    return { xml: changed ? new XMLSerializer().serializeToString(document) : xml, removed };
}

/** The elements of a slide's shape tree that are shapes (and so carry `p:cNvPr`). */
const SHAPE_ELEMENTS = new Set(['sp', 'pic', 'cxnSp', 'graphicFrame', 'grpSp']);

/**
 * Takes out of a slide every shape that is hidden in PowerPoint's Selection Pane and sits inside a group
 * (`hidden="1"` on its `p:cNvPr`; the shapes of a group inside it go with it). The renderer ignores that flag
 * and would draw such a shape with its group, so a hint or an answer the author hid there would reach the
 * child's picture. A hidden shape of the slide's own tree is not touched: the scene converter leaves it out of the
 * pictures itself, by its place among the slide's shapes (a group's hidden members have none). The group's box
 * and its members' places do not depend on the members that are taken out. Returns the part unchanged when it
 * has no such shape or does not parse.
 */
export function removeHiddenInGroups(xml: string): string {
    // An attribute's name is never escaped, so a part without the text "hidden" holds no hidden shape.
    if (!/hidden/.test(xml)) {
        return xml;
    }

    const document = new DOMParser().parseFromString(xml, 'application/xml');

    if (document.getElementsByTagName('parsererror').length > 0) {
        return xml;
    }

    const hidden: Element[] = [];

    for (const properties of Array.from(document.getElementsByTagNameNS('*', 'cNvPr'))) {
        const flag = (properties.getAttribute('hidden') ?? '').trim();
        const shape = properties.parentElement?.parentElement ?? null;

        if ((flag !== '1' && flag !== 'true') || shape === null || !SHAPE_ELEMENTS.has(shape.localName)) {
            continue;
        }

        if (ancestorNamed(shape, 'grpSp')) {
            hidden.push(shape);
        }
    }

    hidden.forEach((shape) => shape.remove());

    return hidden.length > 0 ? new XMLSerializer().serializeToString(document) : xml;
}

/** The internal part a part names with a relationship of this type (the first one), if any. */
function relatedPart(path: string, type: string, relationships: Map<string, PartRelationship[]>): string | null {
    const found = relationships
        .get(relsPathOf(path))
        ?.find((relationship) => !relationship.external && relationship.type.endsWith(type));

    return found === undefined ? null : resolvePart(path, found.target);
}

/**
 * Makes the renderer's parsed package safe to build a model from: every picture drawn only from outside the
 * file is taken out of the slides, layouts and masters (`removeOutsidePictures`), every relationship with an
 * external target is removed from the relationship parts, and every colour in every other XML part
 * (presentation, slides, layouts, masters, themes, charts, diagrams, table styles) is normalised.
 *
 * Returns, by slide part, how many pictures from outside the file were taken out of what that slide shows
 * (its own, its layout's and its master's), for slides that lost any.
 */
export function containFiles(files: RendererFiles): Map<string, number> {
    const relationships = new Map<string, PartRelationship[]>();
    const removedIn = new Map<string, number>();

    // The relationships as the file wrote them, external ones included, before any is removed.
    for (const [key, value] of Object.entries(files)) {
        if (!isRelationshipPart(key)) {
            continue;
        }

        if (typeof value === 'string' && key === 'presentationRels') {
            relationships.set('ppt/_rels/presentation.xml.rels', relationshipsIn(value));
        } else if (value instanceof Map) {
            value.forEach((part: unknown, path) => {
                if (typeof part === 'string' && typeof path === 'string') {
                    relationships.set(path, relationshipsIn(part));
                }
            });
        }
    }

    const contain = (key: string, path: string | null, part: string): string => {
        if (isRelationshipPart(key)) {
            return stripExternalRelationships(part);
        }

        const own = path === null ? undefined : relationships.get(relsPathOf(path));

        if (own !== undefined) {
            const result = removeOutsidePictures(part, own);
            part = result.xml;

            if (result.removed > 0) {
                removedIn.set(path!, result.removed);
            }
        }

        if (key === 'slides') {
            part = removeHiddenInGroups(part);
        }

        return normaliseColours(part);
    };

    for (const [key, value] of Object.entries(files)) {
        if (typeof value === 'string') {
            files[key] = contain(key, null, value);
        } else if (value instanceof Map) {
            value.forEach((part: unknown, path) => {
                if (typeof part === 'string') {
                    value.set(path, contain(key, typeof path === 'string' ? path : null, part));
                }
            });
        }
    }

    const perSlide = new Map<string, number>();

    if (files.slides instanceof Map) {
        for (const path of files.slides.keys()) {
            if (typeof path !== 'string') {
                continue;
            }

            const layout = relatedPart(path, '/slideLayout', relationships);
            const master = layout === null ? null : relatedPart(layout, '/slideMaster', relationships);
            const count = [path, layout, master].reduce(
                (total, part) => total + (part === null ? 0 : (removedIn.get(part) ?? 0)),
                0,
            );

            if (count > 0) {
                perSlide.set(path, count);
            }
        }
    }

    return perSlide;
}

function forgetExternal(relationships: Relationships | undefined): void {
    relationships?.forEach((relationship, id) => {
        if ((relationship.targetMode ?? '').trim().toLowerCase() === 'external') {
            relationships.delete(id);
        }
    });
}

/** And again from the built model, in case a relationship reached it another way. */
export function containPresentation(presentation: RendererPresentation): void {
    presentation.slides.forEach((slide) => forgetExternal(slide.rels));
    presentation.layouts?.forEach((layout) => forgetExternal(layout.rels));
    presentation.masters?.forEach((master) => forgetExternal(master.rels));
}

const REMOVED_ELEMENTS = new Set([
    'script',
    'noscript',
    'style',
    'link',
    'meta',
    'base',
    'iframe',
    'frame',
    'frameset',
    'object',
    'embed',
    'applet',
    'portal',
    'form',
    'input',
    'button',
    'textarea',
    'select',
    'option',
    'audio',
    'source',
    'track',
    'template',
    'slot',
    'dialog',
    'foreignobject',
    'set',
    'animate',
    'animatemotion',
    'animatetransform',
    'discard',
]);
const DROPPED_ATTRIBUTES = new Set([
    'srcset',
    'action',
    'formaction',
    'ping',
    'target',
    'download',
    'rel',
    'contenteditable',
    'tabindex',
    'autofocus',
    'draggable',
    'title',
]);
const URL_ATTRIBUTES = new Set(['href', 'src', 'poster', 'data', 'background', 'lowsrc']);
const IMAGE_ELEMENTS = new Set(['img', 'image']);
const CSS_URL = /url\(\s*(['"]?)(.*?)\1\s*\)/gi;

/** A URL the slide may keep: a `#fragment`, or, on a picture, a `blob:` or `data:image/` URL from the file. */
export function isSafeSlideUrl(value: string, picture: boolean): boolean {
    const url = value.trim();

    if (url.startsWith('#')) {
        return true;
    }

    return picture && (/^blob:/i.test(url) || /^data:image\/(png|jpeg|gif|webp|bmp|svg\+xml)[;,]/i.test(url));
}

function cssIsSafe(value: string): boolean {
    if (/image-set\(|@import|expression\(/i.test(value)) {
        return false;
    }

    return [...value.matchAll(CSS_URL)].every((match) => isSafeSlideUrl(match[2] ?? '', true));
}

function unwrap(element: Element): void {
    element.replaceWith(...Array.from(element.childNodes));
}

function fontList(value: string): string {
    return value.toLowerCase().includes(BANGLA_FALLBACK.toLowerCase()) ? value : `${value}, "${BANGLA_FALLBACK}"`;
}

function familiesOf(value: string): string[] {
    return value
        .split(',')
        .map((family) => family.trim().replace(/^["']|["']$/g, ''))
        .filter((family) => family !== '');
}

/**
 * Makes a rendered slide inert before it is attached anywhere: links unwrapped (their text stays), media,
 * frames, forms, scripts and styles removed (a video leaves its poster picture), event attributes dropped,
 * and only `#fragment`, `blob:` and `data:image` URLs kept in attributes and inline styles. Every font list
 * ends with `VTH Bangla`. Returns the font families the slide names.
 */
export function sanitizeSlideDom(root: HTMLElement): Set<string> {
    const families = new Set<string>();

    for (const element of [root, ...Array.from(root.querySelectorAll('*'))]) {
        if (element !== root && !root.contains(element)) {
            continue;
        }

        const name = element.localName.toLowerCase();

        if (name === 'video') {
            const poster = element.getAttribute('poster') ?? '';

            if (isSafeSlideUrl(poster, true) && poster !== '') {
                const image = element.ownerDocument.createElement('img');
                image.setAttribute('src', poster);
                image.setAttribute('alt', '');
                image.setAttribute('style', 'width:100%;height:100%;object-fit:contain;display:block');
                element.replaceWith(image);
            } else {
                element.remove();
            }

            continue;
        }

        if (REMOVED_ELEMENTS.has(name)) {
            element.remove();
            continue;
        }

        for (const attribute of Array.from(element.attributes)) {
            const local = attribute.localName.toLowerCase();

            if (
                local.startsWith('on') ||
                DROPPED_ATTRIBUTES.has(local) ||
                (local === 'role' && attribute.value === 'link') ||
                (URL_ATTRIBUTES.has(local) && !isSafeSlideUrl(attribute.value, IMAGE_ELEMENTS.has(name))) ||
                (local !== 'style' && /url\(|image-set\(/i.test(attribute.value) && !cssIsSafe(attribute.value))
            ) {
                element.removeAttributeNode(attribute);
            }
        }

        const style = (element as HTMLElement | SVGElement).style as CSSStyleDeclaration | undefined;

        if (style !== undefined) {
            for (const property of Array.from(style)) {
                if (!cssIsSafe(style.getPropertyValue(property))) {
                    style.removeProperty(property);
                }
            }

            // What the style parser could not take apart (it keeps an unknown value as written) goes whole.
            if (!cssIsSafe(element.getAttribute('style') ?? '')) {
                element.removeAttribute('style');
            }

            if (style.fontFamily) {
                familiesOf(style.fontFamily).forEach((family) => families.add(family));
                style.fontFamily = fontList(style.fontFamily);
            }
        }

        const fontAttribute = element.getAttribute('font-family');

        if (fontAttribute) {
            familiesOf(fontAttribute).forEach((family) => families.add(family));
            element.setAttribute('font-family', fontList(fontAttribute));
        }
    }

    // Links last, so their children were checked above; their text stays, without the link.
    for (const link of Array.from(root.querySelectorAll('a'))) {
        unwrap(link);
    }

    return families;
}

/**
 * Attaches a sanitised slide inside a closed shadow root of an off-screen, inert host (page styles never
 * reach it, and nobody can focus or click it), for as long as it is being rasterised.
 */
export function mountOffscreen(element: HTMLElement, width: number, height: number): () => void {
    const host = document.createElement('div');
    host.setAttribute('aria-hidden', 'true');
    host.inert = true;
    host.setAttribute(
        'style',
        `all:initial;position:fixed;left:-100000px;top:0;width:${width}px;height:${height}px;overflow:hidden;` +
            `pointer-events:none;contain:strict;font-family:"${BANGLA_FALLBACK}",sans-serif;color:#000`,
    );
    const shadow = host.attachShadow({ mode: 'closed' });
    shadow.append(element);
    document.body.append(host);

    return () => host.remove();
}

// ——— Opening and drawing ———

export interface PptxDeps {
    loadRenderer: () => Promise<PptxRendererApi>;
    loadRasterizer: () => Promise<HtmlToImageApi>;
    loadFonts: LoadFonts;
    inflateRaw: InflateRaw;
    /** Turns a finished canvas into a file (injectable: jsdom has no canvas). */
    toBlob: (canvas: HTMLCanvasElement, type: string, quality?: number) => Promise<Blob>;
    mount: (element: HTMLElement, width: number, height: number) => () => void;
    /** Waits until the renderer's own re-measuring (two animation frames) is done. */
    settle: () => Promise<void>;
    /** Reads a picture's `blob:` URL (made from the file by the renderer) as a `data:` URL. */
    readPicture: (url: string) => Promise<string>;
}

/** Two animation frames, or 300 ms when frames are not running (a hidden tab). */
function twoFrames(): Promise<void> {
    return new Promise((resolve) => {
        const timer = setTimeout(resolve, 300);
        requestAnimationFrame(() =>
            requestAnimationFrame(() => {
                clearTimeout(timer);
                resolve();
            }),
        );
    });
}

function canvasBlob(canvas: HTMLCanvasElement, type: string, quality?: number): Promise<Blob> {
    return new Promise((resolve, reject) => {
        canvas.toBlob((blob) => (blob === null ? reject(new Error('toBlob')) : resolve(blob)), type, quality);
    });
}

async function blobAsDataUrl(url: string): Promise<string> {
    if (!/^blob:/i.test(url)) {
        throw new Error('not a blob: URL');
    }

    const blob = await (await fetch(url)).blob();

    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => resolve(String(reader.result));
        reader.onerror = () => reject(reader.error ?? new Error('read'));
        reader.readAsDataURL(blob);
    });
}

export const browserDeps: PptxDeps = {
    loadRenderer: loadPptxRenderer,
    loadRasterizer: loadHtmlToImage,
    loadFonts: loadStudioFonts,
    inflateRaw: browserInflateRaw,
    toBlob: canvasBlob,
    mount: mountOffscreen,
    settle: twoFrames,
    readPicture: blobAsDataUrl,
};

const BLOB_IN_CSS = /url\(\s*(['"]?)(blob:[^'")\s]*)\1\s*\)/gi;

/**
 * Replaces every `blob:` picture URL in a sanitised slide (in URL attributes, `url(…)` in other attributes
 * and in inline styles) with a `data:` URL read for this slide alone. html-to-image keeps every URL it
 * fetches, as base64, in a cache of its own that is never emptied; it never fetches a `data:` URL, so the
 * slide's pictures are released with the slide. A picture that cannot be read becomes a transparent pixel.
 */
export async function inlinePictures(root: HTMLElement, readPicture: (url: string) => Promise<string>): Promise<void> {
    const read = new Map<string, Promise<string>>();
    const dataOf = (url: string): Promise<string> => {
        let data = read.get(url);

        if (data === undefined) {
            data = readPicture(url).then(
                (value) => (/^data:[^,]*,/i.test(value) ? value : TRANSPARENT_PIXEL),
                () => TRANSPARENT_PIXEL,
            );
            read.set(url, data);
        }

        return data;
    };
    const inCss = async (value: string): Promise<string> => {
        const urls = [...value.matchAll(BLOB_IN_CSS)].map((match) => match[2]!);
        const data = new Map(await Promise.all(urls.map(async (url) => [url, await dataOf(url)] as const)));

        return value.replace(BLOB_IN_CSS, (_match, _quote, url: string) => `url("${data.get(url)}")`);
    };

    for (const element of [root, ...Array.from(root.querySelectorAll('*'))]) {
        for (const attribute of Array.from(element.attributes)) {
            const local = attribute.localName.toLowerCase();
            const value = attribute.value.trim();

            if (local === 'style') {
                continue;
            }

            if (URL_ATTRIBUTES.has(local) && /^blob:/i.test(value)) {
                element.setAttributeNS(attribute.namespaceURI, attribute.name, await dataOf(value));
            } else if (/url\(\s*['"]?blob:/i.test(value)) {
                element.setAttributeNS(attribute.namespaceURI, attribute.name, await inCss(attribute.value));
            }
        }

        const style = (element as HTMLElement | SVGElement).style as CSSStyleDeclaration | undefined;

        for (const property of style === undefined ? [] : Array.from(style)) {
            const value = style!.getPropertyValue(property);

            if (/url\(\s*['"]?blob:/i.test(value)) {
                style!.setProperty(property, await inCss(value), style!.getPropertyPriority(property));
            }
        }
    }
}

export interface OpenedPptx {
    /** The slide size in CSS pixels, as the renderer lays it out. */
    width: number;
    height: number;
    /** Every slide, hidden ones included, in show order. */
    slides: PptxSlideInfo[];
    /** The slides that can be imported (not hidden), in show order. */
    visible: PptxSlideInfo[];
    renderer: PptxRendererApi;
    presentation: RendererPresentation;
    fonts: StudioFont[];
    faces: FontFaceConfig[];
    mediaUrls: Map<string, string>;
    /** By slide part: how many pictures linked from outside the file were taken out of that slide. */
    outsidePictures: Map<string, number>;
    /** Releases the slides' picture URLs; never throws. */
    close(): void;
}

function refusalOf(error: unknown): PptxDeckError {
    if (error instanceof PptxDeckError) {
        return error;
    }

    if (error instanceof PptxPackageError) {
        return new PptxDeckError(
            error.reason === 'legacy'
                ? 'PptxLegacy'
                : error.reason === 'not_pptx'
                  ? 'PptxNotPptx'
                  : error.reason === 'cancelled'
                    ? 'PptxCancelled'
                    : 'PptxUnreadable',
        );
    }

    return new PptxDeckError('PptxUnreadable');
}

/**
 * Opens a `.pptx` of at most 30 MB: refuses a legacy `.ppt`, reads the slide order, text, notes and fonts,
 * then parses the package with `RECOMMENDED_ZIP_LIMITS` and lazy media and builds the slide model with
 * every external relationship removed. Nothing is drawn yet.
 */
export async function openPptx(
    data: ArrayBuffer,
    deps: PptxDeps = browserDeps,
    signal?: AbortSignal,
): Promise<OpenedPptx> {
    if (data.byteLength > PPTX_MAX_BYTES) {
        throw new PptxDeckError('PptxTooLarge');
    }

    if (isLegacyPpt(data)) {
        throw new PptxDeckError('PptxLegacy');
    }

    // Opening takes seconds on a large deck: once the author has stopped (or left the page), it stops at
    // its next step.
    const stillWanted = () => {
        if (signal?.aborted) {
            throw abortError();
        }
    };

    try {
        stillWanted();
        const info = await readPptxPackage(data, { inflateRaw: deps.inflateRaw }, signal);
        stillWanted();
        const visible = info.slides.filter((slide) => !slide.hidden);

        if (visible.length === 0) {
            throw new PptxDeckError('PptxNoSlides');
        }

        const [renderer, fonts] = await Promise.all([deps.loadRenderer(), deps.loadFonts()]);
        stillWanted();
        const files = await renderer.parseZipLazyMedia(data, renderer.RECOMMENDED_ZIP_LIMITS);
        stillWanted();
        const outsidePictures = containFiles(files);
        const presentation = renderer.buildPresentation(files, { lazySlides: true });
        containPresentation(presentation);
        const mediaUrls = new Map<string, string>();

        return {
            width: presentation.width,
            height: presentation.height,
            slides: info.slides,
            visible,
            renderer,
            presentation,
            fonts,
            faces: fontFacesFor(fonts),
            mediaUrls,
            outsidePictures,
            close() {
                mediaUrls.forEach((url) => {
                    try {
                        URL.revokeObjectURL(url);
                    } catch {
                        // Already released.
                    }
                });
                mediaUrls.clear();
            },
        };
    } catch (error) {
        throw refusalOf(error);
    }
}

/** How many slides one import may take: the deck's room (at most 30), and never more than the file has. */
export function slideLimit(visibleSlides: number, cap: number): number {
    return Math.max(0, Math.min(visibleSlides, cap));
}

export interface RenderedSlide {
    /** The slide's number in the presentation. */
    number: number;
    width: number;
    height: number;
    blob: Blob;
    /** The notes, cleaned; the caption is at most 250 characters of them. */
    notes: string;
    caption: string;
    captionCut: boolean;
    text: string;
    legacyFonts: string[];
    notesLegacyFonts: string[];
    /** How many pictures linked from outside the file were left out of this slide (the author is told). */
    outsidePictures: number;
}

export function abortError(): PptxDeckError {
    return new PptxDeckError('PptxCancelled');
}

/** Runs `work` for at most 20 seconds, and no longer than the author waits (`signal`). */
export function withinTime<T>(work: () => Promise<T>, slide: number, signal?: AbortSignal): Promise<T> {
    return new Promise<T>((resolve, reject) => {
        if (signal?.aborted) {
            reject(abortError());

            return;
        }

        const onAbort = () => finish(() => reject(abortError()));
        const timer = setTimeout(
            () => finish(() => reject(new PptxDeckError('PptxSlideTimeout', slide))),
            SLIDE_TIMEOUT_MS,
        );
        let done = false;

        function finish(settle: () => void): void {
            if (done) {
                return;
            }

            done = true;
            clearTimeout(timer);
            signal?.removeEventListener('abort', onAbort);
            settle();
        }

        signal?.addEventListener('abort', onAbort, { once: true });
        work().then(
            (value) => finish(() => resolve(value)),
            (error: unknown) =>
                finish(() =>
                    reject(error instanceof PptxDeckError ? error : new PptxDeckError('PptxSlideFailed', slide)),
                ),
        );
    });
}

/** The picture size of a slide: its longer side is 1600 px. */
export function pictureSize(width: number, height: number): { width: number; height: number; ratio: number } {
    const ratio = SLIDE_LONG_SIDE / Math.max(width, height, 1);

    return { width: Math.round(width * ratio), height: Math.round(height * ratio), ratio };
}

/** Draws one slide, sanitises it, rasterises it off-screen, and releases everything it used. */
export async function renderSlide(
    opened: OpenedPptx,
    info: PptxSlideInfo,
    deps: PptxDeps = browserDeps,
    signal?: AbortSignal,
): Promise<RenderedSlide> {
    const slide = opened.presentation.slides.find((candidate) => candidate.slidePath === info.path);

    if (slide === undefined) {
        throw new PptxDeckError('PptxSlideFailed', info.number);
    }

    const size = pictureSize(opened.width, opened.height);
    let handle: RendererSlideHandle | null = null;
    let unmount: (() => void) | null = null;
    // Set once this slide is settled (done, timed out or cancelled): drawing still under way then stops
    // at its next step and releases what it made.
    let settled = false;
    const release = () => {
        unmount?.();
        unmount = null;
        handle?.dispose();
        handle = null;
    };
    const stillWanted = () => {
        if (settled || signal?.aborted) {
            release();
            throw abortError();
        }
    };

    try {
        const blob = await withinTime(
            async () => {
                const rasterizer = await deps.loadRasterizer();
                stillWanted();
                const current = opened.renderer.renderSlide(opened.presentation, slide, {
                    mediaUrlCache: opened.mediaUrls,
                    fontFaces: opened.faces,
                    pdfjs: false,
                    onNodeError: () => undefined,
                });
                handle = current;
                // Two frames after drawing, the renderer measures its text boxes again, and a box it finds
                // detached from the page is taken out of the slide. So the slide goes into its off-screen host
                // at once, sanitised first; pictures that arrive later come only from inside the file.
                const families = sanitizeSlideDom(current.element);
                unmount = deps.mount(current.element, opened.width, opened.height);
                await current.ready;
                stillWanted();
                sanitizeSlideDom(current.element).forEach((family) => families.add(family));
                await document.fonts?.ready;
                await deps.settle();
                stillWanted();
                await inlinePictures(current.element, deps.readPicture);
                stillWanted();
                const canvas = await rasterizer.toCanvas(current.element, {
                    width: opened.width,
                    height: opened.height,
                    pixelRatio: size.ratio,
                    backgroundColor: '#ffffff',
                    fontEmbedCSS: fontEmbedCss(opened.fonts, families),
                    cacheBust: false,
                    skipAutoScale: true,
                    imagePlaceholder: TRANSPARENT_PIXEL,
                });
                stillWanted();
                const png = await deps.toBlob(canvas, 'image/png');

                return png.size <= PNG_MAX_BYTES ? png : deps.toBlob(canvas, 'image/jpeg', JPEG_QUALITY);
            },
            info.number,
            signal,
        );
        const { caption, cut } = captionOf(info.notes);

        return {
            number: info.number,
            width: size.width,
            height: size.height,
            blob,
            notes: info.notes,
            caption,
            captionCut: cut,
            text: info.text,
            legacyFonts: info.legacyFonts,
            notesLegacyFonts: info.notesLegacyFonts,
            outsidePictures: opened.outsidePictures.get(slide.slidePath) ?? 0,
        };
    } finally {
        settled = true;
        release();
    }
}

/** Draws the chosen slides one after another, reporting progress; stops at once when cancelled. */
export async function renderSlides(
    opened: OpenedPptx,
    slides: PptxSlideInfo[],
    deps: PptxDeps = browserDeps,
    onSlide: (done: number, total: number) => void = () => undefined,
    signal?: AbortSignal,
): Promise<RenderedSlide[]> {
    const rendered: RenderedSlide[] = [];

    for (const info of slides) {
        if (signal?.aborted) {
            throw abortError();
        }

        rendered.push(await renderSlide(opened, info, deps, signal));
        onSlide(rendered.length, slides.length);
    }

    return rendered;
}

/** A 1 × 1 transparent PNG, drawn in place of a picture the rasteriser cannot read. */
export const TRANSPARENT_PIXEL =
    'data:image/png;base64,iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=';
