/**
 * Reads the text parts of a PowerPoint `.pptx` in the author's browser
 * (O-10): the slide order, which slides are hidden, each slide's own text,
 * its speaker notes, and whether its text or notes use a legacy Bijoy font.
 * No package is used (the ZIP is read by `zipReader.ts`, the XML by the
 * browser's `DOMParser`, which never runs anything); only XML parts are read,
 * never media, and everything is bounded: 4000 entries, 4 MiB per part and
 * 64 MiB for all parts together, each checked while decompressing.
 *
 * Legacy binary `.ppt` files (and password-protected presentations, which
 * PowerPoint also stores as OLE compound files) are recognised by their
 * signature and refused: they must be saved as `.pptx` first.
 */
import { browserInflateRaw, extract, type InflateRaw, readEntries, type ZipEntry, ZipError } from './zipReader';

export const MAX_ENTRIES = 4000;
export const PART_MAX_BYTES = 4 * 1024 * 1024;
export const PARTS_MAX_BYTES = 64 * 1024 * 1024;
/**
 * A presentation lists at most this many slides. Every slide is a part of its own with its own relationships
 * part, so no deck within MAX_ENTRIES has more; a longer list (or one naming a slide twice) is made up.
 */
export const MAX_SLIDES = MAX_ENTRIES / 2;
/** Reading slides gives the page back at least this often (ms), so the author can stop it. */
const YIELD_EVERY_MS = 16;
/** A slide's own text offered for its description is at most this long (the alt limit). */
export const SLIDE_TEXT_MAX = 600;
/** Speaker notes are kept up to the transcript limit; the caption takes at most CAPTION_MAX of them. */
export const NOTES_MAX = 3000;
export const CAPTION_MAX = 250;

export type PptxPackageReason = 'legacy' | 'not_pptx' | 'unreadable' | 'too_large' | 'cancelled';

export class PptxPackageError extends Error {
    constructor(public readonly reason: PptxPackageReason) {
        super(`.pptx refused: ${reason}`);
        this.name = 'PptxPackageError';
    }
}

export interface PptxSlideInfo {
    /** The slide's position in the presentation, from 1, hidden slides included. */
    number: number;
    /** Its part name, e.g. `ppt/slides/slide1.xml`. */
    path: string;
    hidden: boolean;
    /** The slide's own text, cleaned and at most 600 characters. */
    text: string;
    /** The speaker notes' body text, cleaned (paragraphs on their own lines) and at most 3000 characters. */
    notes: string;
    /** The legacy (Bijoy) fonts its text uses, e.g. `['SutonnyMJ']`. */
    legacyFonts: string[];
    /** The legacy (Bijoy) fonts its notes use. */
    notesLegacyFonts: string[];
}

export interface PptxPackage {
    slides: PptxSlideInfo[];
}

export interface PptxPackageDeps {
    inflateRaw: InflateRaw;
}

/**
 * Unicode Bangla typefaces a deck may name without embedding them; the Studio draws them with its own
 * Hind Siliguri (O-10). Matched without regard to case.
 */
export const UNICODE_BANGLA_FONTS = [
    'Nikosh',
    'NikoshBAN',
    'NikoshLight',
    'NikoshLightBAN',
    'NikoshGrameen',
    'Kalpurush',
    'Kalpurush ANSI',
    'SolaimanLipi',
    'Siyam Rupali',
    'Siyam Rupali ANSI',
    'Vrinda',
    'Nirmala UI',
    'Nirmala UI Semilight',
    'Nirmala Text',
    'Shonar Bangla',
    'Hind Siliguri',
    'Noto Sans Bengali',
    'Noto Serif Bengali',
    'Noto Sans Bengali UI',
    'Mukti',
    'Mukti Narrow',
    'AdorshoLipi',
    'Lohit Bengali',
    'Bangla',
    'Akaash',
    'Mitra Mono',
    'Ekushey Lalsalu',
    'Baloo Da 2',
    'Tiro Bangla',
    'Anek Bangla',
    'Galada',
    'Atma',
] as const;

/**
 * Whether a typeface is a legacy, non-Unicode Bangla font (Bijoy and its relatives): SutonnyMJ,
 * SutonnyOMJ and any font whose name ends in "MJ", or any font named after Bijoy. Text typed with them
 * is Latin letters that only look like Bangla in that font.
 */
export function isBijoyFont(typeface: string): boolean {
    const name = typeface.trim();

    return /mj$/i.test(name) || /bijoy/i.test(name);
}

/** The OLE compound file signature of legacy `.ppt` files (and of encrypted Office files). */
const OLE_SIGNATURE = [0xd0, 0xcf, 0x11, 0xe0, 0xa1, 0xb1, 0x1a, 0xe1];

export function isLegacyPpt(bytes: ArrayBuffer): boolean {
    const head = new Uint8Array(bytes, 0, Math.min(bytes.byteLength, OLE_SIGNATURE.length));

    return head.length === OLE_SIGNATURE.length && OLE_SIGNATURE.every((byte, index) => head[index] === byte);
}

const TYPE = {
    officeDocument: '/officeDocument',
    slide: '/slide',
    notesSlide: '/notesSlide',
    slideLayout: '/slideLayout',
    slideMaster: '/slideMaster',
    notesMaster: '/notesMaster',
    theme: '/theme',
};

/** Placeholders of a notes page that are not the notes themselves. */
const NOT_NOTES = new Set(['sldImg', 'sldNum', 'hdr', 'ftr', 'dt', 'title', 'ctrTitle', 'subTitle']);

interface Relationship {
    type: string;
    target: string;
    external: boolean;
}

/** Elements by local name, in any namespace (transitional and strict OOXML alike). */
function all(root: Document | Element, localName: string): Element[] {
    return Array.from(root.getElementsByTagNameNS('*', localName));
}

function children(element: Element, localName: string): Element[] {
    return Array.from(element.children).filter((child) => child.localName === localName);
}

/** The `r:id` of an element (the relationships namespace, whichever prefix it has). */
function relationshipId(element: Element): string | null {
    for (const attribute of Array.from(element.attributes)) {
        if (attribute.localName === 'id' && (attribute.namespaceURI ?? '').includes('relationships')) {
            return attribute.value;
        }
    }

    return null;
}

/** A part's directory, e.g. `ppt/slides` for `ppt/slides/slide1.xml`. */
function directoryOf(path: string): string {
    const slash = path.lastIndexOf('/');

    return slash >= 0 ? path.slice(0, slash) : '';
}

/** Resolves a relationship target against the directory of its source part. */
export function resolvePart(sourcePath: string, target: string): string {
    let clean = target.split(/[?#]/)[0] ?? '';

    try {
        clean = decodeURIComponent(clean);
    } catch {
        // Keep the target as written.
    }

    const parts = clean.startsWith('/') ? [] : directoryOf(sourcePath).split('/').filter(Boolean);

    for (const segment of clean.replace(/\\/g, '/').split('/')) {
        if (segment === '..') {
            parts.pop();
        } else if (segment !== '' && segment !== '.') {
            parts.push(segment);
        }
    }

    return parts.join('/');
}

/** The relationships part of a part, e.g. `ppt/slides/_rels/slide1.xml.rels`. */
export function relsPathOf(path: string): string {
    const directory = directoryOf(path);
    const name = path.slice(directory.length === 0 ? 0 : directory.length + 1);

    return `${directory === '' ? '' : `${directory}/`}_rels/${name}.rels`;
}

/** Cleans extracted text: NFC, control characters out (Bangla's joiners stay), spaces and lines collapsed. */
export function cleanText(text: string, max: number): string {
    const lines = text
        .normalize('NFC')
        .replace(/\r\n?/g, '\n')
        // Control characters go (line breaks stay); format characters such as Bangla's joiners stay.
        .replace(/[\u0000-\u0009\u000b-\u001f\u007f-\u009f]/g, ' ')
        .split('\n')
        .map((line) => line.replace(/[\s ]+/gu, ' ').trim())
        .filter((line) => line !== '');

    return [...lines.join('\n')].slice(0, max).join('').trim();
}

/**
 * Speaker notes as a caption: one line, at most 250 characters. A longer note is cut at a word boundary
 * near the limit and ends with "…"; `cut` says so.
 */
export function captionOf(notes: string): { caption: string; cut: boolean } {
    const text = notes.replace(/\s*\n\s*/g, ' ').trim();
    const characters = [...text];

    if (characters.length <= CAPTION_MAX) {
        return { caption: text, cut: false };
    }

    const head = characters.slice(0, CAPTION_MAX - 1).join('');
    const space = head.lastIndexOf(' ');
    const cutAt = space >= head.length - 40 && space > 0 ? space : head.length;

    return { caption: `${head.slice(0, cutAt).trimEnd()}…`, cut: true };
}

/** The text of one paragraph: runs and fields in order, line breaks kept. */
function paragraphText(paragraph: Element): string {
    let text = '';

    for (const child of Array.from(paragraph.children)) {
        if (child.localName === 'r' || child.localName === 'fld') {
            text += children(child, 't')
                .map((node) => node.textContent ?? '')
                .join('');
        } else if (child.localName === 'br') {
            text += '\n';
        }
    }

    return text;
}

function textOf(root: Element | Document): string {
    return all(root, 'p')
        .filter((paragraph) => (paragraph.namespaceURI ?? '').includes('drawingml'))
        .map(paragraphText)
        .join('\n');
}

/** The typefaces a text body names (runs, paragraph defaults and list styles), and whether a run names none. */
function typefacesOf(body: Element): { named: string[]; inherits: boolean } {
    const named: string[] = [];
    let inherits = false;

    for (const element of all(body, '*')) {
        if (['latin', 'ea', 'cs', 'sym'].includes(element.localName)) {
            const typeface = element.getAttribute('typeface');

            if (typeface) {
                named.push(typeface);
            }
        }
    }

    for (const run of [...all(body, 'r'), ...all(body, 'fld')]) {
        const text = children(run, 't')
            .map((node) => node.textContent ?? '')
            .join('');

        if (text.trim() === '') {
            continue;
        }

        const properties = children(run, 'rPr')[0];
        const latin = properties === undefined ? undefined : children(properties, 'latin')[0];

        if (!latin?.getAttribute('typeface')) {
            inherits = true;
        }
    }

    return { named, inherits };
}

class PackageReader {
    private readonly entries = new Map<string, ZipEntry>();
    private readonly lowerCase = new Map<string, ZipEntry>();
    private readonly xml = new Map<string, Document | null>();
    private readonly relationships = new Map<string, Map<string, Relationship>>();
    private budget = PARTS_MAX_BYTES;

    constructor(
        private readonly bytes: Uint8Array,
        private readonly deps: PptxPackageDeps,
    ) {
        for (const entry of readEntries(bytes, MAX_ENTRIES)) {
            const name = entry.name.replace(/^\/+/, '');
            this.entries.set(name, entry);
            this.lowerCase.set(name.toLowerCase(), entry);
        }
    }

    has(path: string): boolean {
        return this.entries.has(path) || this.lowerCase.has(path.toLowerCase());
    }

    /** A part parsed as XML, or null when it is missing or not well-formed. */
    async document(path: string): Promise<Document | null> {
        if (this.xml.has(path)) {
            return this.xml.get(path) ?? null;
        }

        const entry = this.entries.get(path) ?? this.lowerCase.get(path.toLowerCase());
        let document: Document | null = null;

        if (entry !== undefined) {
            const data = await extract(this.bytes, entry, Math.min(PART_MAX_BYTES, this.budget), this.deps.inflateRaw);
            this.budget -= data.byteLength;
            const parsed = new DOMParser().parseFromString(new TextDecoder().decode(data), 'application/xml');
            document = parsed.getElementsByTagName('parsererror').length > 0 ? null : parsed;
        }

        this.xml.set(path, document);

        return document;
    }

    async relationshipsOf(path: string): Promise<Map<string, Relationship>> {
        const cached = this.relationships.get(path);

        if (cached !== undefined) {
            return cached;
        }

        const map = new Map<string, Relationship>();
        const document = await this.document(relsPathOf(path));

        for (const element of document === null ? [] : all(document, 'Relationship')) {
            const id = element.getAttribute('Id');
            const target = element.getAttribute('Target');

            if (id !== null && target !== null) {
                map.set(id, {
                    type: element.getAttribute('Type') ?? '',
                    target,
                    external: (element.getAttribute('TargetMode') ?? '').toLowerCase() === 'external',
                });
            }
        }

        this.relationships.set(path, map);

        return map;
    }

    /** The internal part a part relates to with a relationship of this type (the first one). */
    async related(path: string, type: string): Promise<string | null> {
        for (const relationship of (await this.relationshipsOf(path)).values()) {
            if (!relationship.external && relationship.type.endsWith(type)) {
                return resolvePart(path, relationship.target);
            }
        }

        return null;
    }
}

/** The theme's fonts, for `+mj-lt`-style references and for text that names no font of its own. */
function themeFonts(theme: Document | null): Map<string, string> {
    const fonts = new Map<string, string>();

    for (const [scheme, prefix] of [
        ['majorFont', '+mj'],
        ['minorFont', '+mn'],
    ] as const) {
        const element = theme === null ? undefined : all(theme, scheme)[0];

        for (const [script, suffix] of [
            ['latin', 'lt'],
            ['ea', 'ea'],
            ['cs', 'cs'],
        ] as const) {
            const typeface = element === undefined ? undefined : children(element, script)[0]?.getAttribute('typeface');

            if (typeface) {
                fonts.set(`${prefix}-${suffix}`, typeface);
            }
        }
    }

    return fonts;
}

/**
 * The fonts text on a part inherits when it names none: the theme's fonts and the fonts named by the
 * master's text styles (slide → layout → master → theme; notes page → notes master → theme).
 */
async function inheritedFonts(
    reader: PackageReader,
    path: string,
): Promise<{ theme: Map<string, string>; named: string[] }> {
    let part: string | null = path;
    const named: string[] = [];

    for (let hop = 0; hop < 4 && part !== null; hop++) {
        const theme = await reader.related(part, TYPE.theme);

        if (theme !== null) {
            const document = await reader.document(part);

            for (const styles of document === null
                ? []
                : [...all(document, 'txStyles'), ...all(document, 'notesStyle')]) {
                named.push(...typefacesOf(styles).named);
            }

            return { theme: themeFonts(await reader.document(theme)), named };
        }

        part =
            (await reader.related(part, TYPE.slideLayout)) ??
            (await reader.related(part, TYPE.slideMaster)) ??
            (await reader.related(part, TYPE.notesMaster));
    }

    return { theme: new Map(), named };
}

/** The legacy fonts text bodies with text use, names resolved through the theme. */
async function legacyFontsOf(reader: PackageReader, path: string, bodies: Element[]): Promise<string[]> {
    const found = new Set<string>();
    let inherited: { theme: Map<string, string>; named: string[] } | null = null;

    for (const body of bodies) {
        if (textOf(body).trim() === '') {
            continue;
        }

        const { named, inherits } = typefacesOf(body);
        let candidates = named;

        if (inherits || named.some((typeface) => typeface.startsWith('+'))) {
            inherited ??= await inheritedFonts(reader, path);
            candidates = [
                ...named,
                ...(inherits
                    ? [...inherited.named, inherited.theme.get('+mn-lt') ?? '', inherited.theme.get('+mj-lt') ?? '']
                    : []),
            ].map((typeface) => (typeface.startsWith('+') ? (inherited!.theme.get(typeface) ?? typeface) : typeface));
        }

        candidates
            .filter((typeface) => typeface !== '' && isBijoyFont(typeface))
            .forEach((typeface) => found.add(typeface));
    }

    return [...found].sort();
}

/** The body placeholders of a notes page: its notes, never the slide image, number, header, footer or date. */
function notesBodies(notes: Document): Element[] {
    const shapes = all(notes, 'sp').filter((shape) => children(shape, 'txBody').length > 0);
    const placeholderOf = (shape: Element) => all(shape, 'ph')[0];
    const bodies = shapes.filter((shape) => placeholderOf(shape)?.getAttribute('type') === 'body');
    const chosen =
        bodies.length > 0
            ? bodies
            : shapes.filter((shape) => !NOT_NOTES.has(placeholderOf(shape)?.getAttribute('type') ?? 'body'));

    return chosen.flatMap((shape) => children(shape, 'txBody'));
}

async function readSlide(reader: PackageReader, path: string, number: number): Promise<PptxSlideInfo> {
    const slide = await reader.document(path);

    if (slide === null) {
        throw new PptxPackageError('unreadable');
    }

    const root = slide.documentElement;
    const notesPath = await reader.related(path, TYPE.notesSlide);
    const notes = notesPath === null ? null : await reader.document(notesPath);
    const notesBody = notes === null ? [] : notesBodies(notes);

    return {
        number,
        path,
        hidden: root.getAttribute('show') === '0' || root.getAttribute('show') === 'false',
        text: cleanText(textOf(root), SLIDE_TEXT_MAX),
        notes: cleanText(notesBody.map((body) => textOf(body)).join('\n'), NOTES_MAX),
        legacyFonts: await legacyFontsOf(reader, path, all(root, 'txBody')),
        notesLegacyFonts: notesPath === null ? [] : await legacyFontsOf(reader, notesPath, notesBody),
    };
}

/** Gives the page back for a moment (a task, not a microtask), so a click on Stop can run. */
function yieldToPage(): Promise<void> {
    return new Promise((resolve) => setTimeout(resolve, 0));
}

/**
 * The presentation's slides in their show order, with their text, notes and legacy-font findings. A list of
 * more than MAX_SLIDES slides, or one that names a slide part twice, is refused before any slide is read;
 * reading stops (`cancelled`) once `signal` is aborted.
 */
export async function readPptxPackage(
    bytes: ArrayBuffer,
    deps: PptxPackageDeps = { inflateRaw: browserInflateRaw },
    signal?: AbortSignal,
): Promise<PptxPackage> {
    if (isLegacyPpt(bytes)) {
        throw new PptxPackageError('legacy');
    }

    try {
        const reader = new PackageReader(new Uint8Array(bytes), deps);
        const presentationPath = (await reader.related('', TYPE.officeDocument)) ?? 'ppt/presentation.xml';
        const presentation = reader.has(presentationPath) ? await reader.document(presentationPath) : null;

        if (presentation === null || presentation.documentElement.localName !== 'presentation') {
            throw new PptxPackageError('not_pptx');
        }

        const relationships = await reader.relationshipsOf(presentationPath);
        const listed = all(presentation, 'sldId');

        if (listed.length > MAX_SLIDES) {
            throw new PptxPackageError('unreadable');
        }

        const paths = listed.map((element) => {
            const relationship = relationships.get(relationshipId(element) ?? '');

            if (relationship === undefined || relationship.external || !relationship.type.endsWith(TYPE.slide)) {
                throw new PptxPackageError('unreadable');
            }

            return resolvePart(presentationPath, relationship.target);
        });

        // Parts are found without regard to case, so two spellings of one path are one slide too.
        if (new Set(paths.map((path) => path.toLowerCase())).size !== paths.length) {
            throw new PptxPackageError('unreadable');
        }

        const slides: PptxSlideInfo[] = [];
        let lastYield = Date.now();

        for (const [position, path] of paths.entries()) {
            if (Date.now() - lastYield >= YIELD_EVERY_MS) {
                await yieldToPage();
                lastYield = Date.now();
            }

            if (signal?.aborted) {
                throw new PptxPackageError('cancelled');
            }

            slides.push(await readSlide(reader, path, position + 1));
        }

        return { slides };
    } catch (error) {
        if (error instanceof PptxPackageError) {
            throw error;
        }

        if (error instanceof ZipError) {
            throw new PptxPackageError(error.reason === 'too_large' ? 'too_large' : 'unreadable');
        }

        throw new PptxPackageError('unreadable');
    }
}
