/**
 * Reads, as plain data, what the scene converter needs from one slide's XML (owner decision O-16): the
 * animation timing tree, the links, the shapes' own descriptions, and the things a scene cannot carry
 * (transitions, sound, video). The XML is only READ, with the browser's `DOMParser`; nothing in it is ever run
 * and no URL in it is followed. Every lookup goes by local name, so strict and transitional OOXML read alike.
 *
 * Everything here is pure (a string in, data out), so the tests use small XML snippets.
 */

const RELATIONSHIPS_NS = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

// ——— The timing tree ———

/** One behaviour of an effect: what PowerPoint does to a shape (`p:set`, `p:animScale`, `p:animRot`, …). */
export interface TimingBehaviour {
    /** The element's local name. */
    type: string;
    /** The shape it acts on (`p:spTgt/@spid`); null when it targets something else (the slide, a sound). */
    spid: string | null;
    /** The target is a piece of a shape (a paragraph, a chart part, a sub-shape), not the whole shape. */
    partial: boolean;
    /** Milliseconds (0 when absent or `indefinite`). */
    dur: number;
    /** Milliseconds after the effect starts. */
    delay: number;
    autoRev: boolean;
    /** The behaviour's own repeat count, when it has one. */
    repeat: number | 'indefinite' | null;
    attr: string[];
    /** `p:set`: the value it sets (`visible` or `hidden` for `style.visibility`). */
    value: string | null;
    /** `p:animScale`: the factors `[x, y]` (from `p:by`), or null. */
    by: [number, number] | null;
    /** `p:animRot`: the turn in degrees (from `@by`), or null. */
    byDeg: number | null;
    /** `p:animEffect`: the filter (`fade`, `wipe(left)`, …), its direction and its time function. */
    filter: string | null;
    transition: string | null;
    tmFilter: string | null;
}

export type TimingTrigger =
    /** An `interactiveSeq` that starts with a click on a shape. */
    | { on: 'click'; spid: string }
    /** An `interactiveSeq` that starts any other way (hover, bookmark, media event …). */
    | { on: 'other'; evt: string };

export interface TimingEffect {
    id: string;
    /** `entr`, `exit`, `emph`, `path`, `verb`, `mediacall`. */
    presetClass: string;
    presetId: number;
    /** `clickEffect`, `withEffect`, `afterEffect`, … */
    nodeType: string | null;
    /** How often the effect repeats (the effect's own `repeatCount`; 1 when it has none). */
    repeat: number | 'indefinite';
    /** Milliseconds after the trigger (a click on the shape) or after the slide appears: the effect's own delay
     * plus the delays of the groups it sits in. */
    delay: number;
    /** `mainSeq` effect in a group that starts with the slide. */
    startsWithSlide: boolean;
    /**
     * The effect waits for a click: in the main sequence a click on the slide; in a sequence started by a click on a
     * shape, a further click on that shape (a second group, `delay="indefinite"`).
     */
    waitsForClick: boolean;
    /** The id of the sequence the effect belongs to, and its kind. */
    seq: string | null;
    seqType: 'mainSeq' | 'interactiveSeq' | null;
    trigger: TimingTrigger | null;
    behaviours: TimingBehaviour[];
}

export interface TimingModel {
    hasTiming: boolean;
    effects: TimingEffect[];
    /** The timing tree was longer than the converter reads (see TIMING_LIMITS); the rest was left out. */
    truncated: boolean;
}

/**
 * What one slide's timing tree may hold before the rest is left out: an honest slide has a few dozen time nodes,
 * the 24 animations a scene may carry need under 400. A hostile file cannot make the reading take longer.
 */
export const TIMING_LIMITS = { nodes: 5000, effects: 500, behaviours: 2000 } as const;

/**
 * The element children of a node as a plain array. Walked by `firstElementChild`/`nextElementSibling`: reading a
 * live collection (`children`, `getElementsByTagNameNS`) item by item is quadratic in jsdom, which would make a
 * paragraph with thousands of runs slow to read in the tests, and costs nothing here in a browser.
 */
function childrenOf(node: Document | Element): Element[] {
    const found: Element[] = [];

    for (let child = node.firstElementChild; child !== null; child = child.nextElementSibling) {
        found.push(child);
    }

    return found;
}

/** The elements below `root` with this local name ('*' for all of them), in document order (not `root` itself). */
function all(root: Document | Element, localName: string): Element[] {
    const found: Element[] = [];
    let node = root.firstElementChild;

    while (node !== null) {
        if (localName === '*' || node.localName === localName) {
            found.push(node);
        }

        if (node.firstElementChild !== null) {
            node = node.firstElementChild;

            continue;
        }

        // A leaf: on to the next sibling, or to the next sibling of the nearest parent that has one.
        let up: Element | null = node;

        while (up !== null && up !== root && up.nextElementSibling === null) {
            up = up.parentElement;
        }

        node = up === null || up === root ? null : up.nextElementSibling;
    }

    return found;
}

function kids(element: Element, localName: string): Element[] {
    return childrenOf(element).filter((child) => child.localName === localName);
}

function numberOf(value: string | null | undefined, fallback: number): number {
    if (value === null || value === undefined || value.trim() === '') {
        return fallback;
    }

    const parsed = Number(value);

    return Number.isFinite(parsed) ? parsed : fallback;
}

function parse(xml: string): Document | null {
    if (xml.trim() === '') {
        return null;
    }

    const document = new DOMParser().parseFromString(xml, 'application/xml');

    return document.getElementsByTagName('parsererror').length > 0 ? null : document;
}

/** A slide's XML as text, or read already (`parseSlideXml` reads it once for the four readers; null: it did not read). */
type Source = string | Document | null;

const documentOf = (source: Source): Document | null => (typeof source === 'string' ? parse(source) : source);

/** The start delay (ms) a time node's first numeric start condition gives; `indefinite` and none are 0. */
function startDelay(node: Element): number {
    const list = kids(node, 'stCondLst')[0];

    for (const cond of list === undefined ? [] : kids(list, 'cond')) {
        const delay = cond.getAttribute('delay');

        if (delay !== null && delay !== 'indefinite') {
            return Math.max(0, numberOf(delay, 0));
        }
    }

    return 0;
}

/** Whether a start condition list waits for something else: `delay="indefinite"` with no `onBegin` beside it. */
function waitsForTrigger(node: Element): boolean {
    const list = kids(node, 'stCondLst')[0];

    if (list === undefined) {
        return false;
    }

    const conds = kids(list, 'cond');

    return (
        conds.some((cond) => cond.getAttribute('delay') === 'indefinite') &&
        !conds.some((cond) => cond.getAttribute('evt') === 'onBegin')
    );
}

function repeatOf(node: Element): number | 'indefinite' | null {
    const count = node.getAttribute('repeatCount');
    const duration = node.getAttribute('repeatDur');

    if (count === 'indefinite' || duration === 'indefinite') {
        return 'indefinite';
    }

    if (count !== null) {
        // PowerPoint writes repeat counts in thousandths ("4000" is four times).
        return Math.max(0, numberOf(count, 1000) / 1000);
    }

    return null;
}

function behaviourOf(host: Element, cBhvr: Element): TimingBehaviour {
    const target = all(cBhvr, 'spTgt')[0];
    const timeNode = kids(cBhvr, 'cTn')[0];
    const type = host.localName;
    const behaviour: TimingBehaviour = {
        type,
        spid: target?.getAttribute('spid') ?? null,
        partial: target !== undefined && target.firstElementChild !== null,
        dur: timeNode === undefined ? 0 : Math.max(0, numberOf(timeNode.getAttribute('dur'), 0)),
        delay: timeNode === undefined ? 0 : startDelay(timeNode),
        autoRev: timeNode?.getAttribute('autoRev') === '1' || timeNode?.getAttribute('autoRev') === 'true',
        repeat: timeNode === undefined ? null : repeatOf(timeNode),
        attr: all(cBhvr, 'attrName').map((name) => (name.textContent ?? '').trim()),
        value: null,
        by: null,
        byDeg: null,
        filter: null,
        transition: null,
        tmFilter: timeNode?.getAttribute('tmFilter') ?? null,
    };

    if (type === 'set') {
        behaviour.value = all(host, 'strVal')[0]?.getAttribute('val') ?? null;
    } else if (type === 'animScale') {
        const by = kids(host, 'by')[0];

        if (by !== undefined) {
            behaviour.by = [
                numberOf(by.getAttribute('x'), 100_000) / 100_000,
                numberOf(by.getAttribute('y'), 100_000) / 100_000,
            ];
        }
    } else if (type === 'animRot') {
        const by = host.getAttribute('by');

        // Sixty-thousandths of a degree.
        behaviour.byDeg = by === null ? null : numberOf(by, 0) / 60_000;
    } else if (type === 'animEffect') {
        behaviour.filter = host.getAttribute('filter');
        behaviour.transition = host.getAttribute('transition') ?? 'in';
    }

    return behaviour;
}

/**
 * Reads the animation rules of one slide into plain data: every effect (`p:cTn` with a `presetClass`), what it
 * does to which shape and when, and how it starts. It only reads; deciding what a scene can carry is the
 * builder's job.
 */
export function parseTiming(xml: Source): TimingModel {
    const document = documentOf(xml);
    const timing = document === null ? undefined : all(document, 'timing')[0];

    if (timing === undefined) {
        return { hasTiming: false, effects: [], truncated: false };
    }

    const nodes = all(timing, 'cTn');
    let truncated = nodes.length > TIMING_LIMITS.nodes;
    const effectNodes: Element[] = [];

    for (const node of nodes.slice(0, TIMING_LIMITS.nodes)) {
        if (!node.getAttribute('presetClass')) {
            continue;
        }

        if (effectNodes.length >= TIMING_LIMITS.effects) {
            truncated = true;
            break;
        }

        effectNodes.push(node);
    }

    // Each behaviour belongs to the nearest effect around it (an honest file never nests effects, and a hostile
    // one cannot make every behaviour count for every effect around it).
    const known = new Set(effectNodes);
    const behavioursOf = new Map<Element, TimingBehaviour[]>();
    const behaviours = all(timing, 'cBhvr');

    truncated ||= behaviours.length > TIMING_LIMITS.behaviours;

    for (const cBhvr of behaviours.slice(0, TIMING_LIMITS.behaviours)) {
        for (let parent = cBhvr.parentElement; parent !== null; parent = parent.parentElement) {
            if (parent.localName === 'cTn' && parent.getAttribute('presetClass')) {
                if (known.has(parent)) {
                    behavioursOf.set(parent, [
                        ...(behavioursOf.get(parent) ?? []),
                        behaviourOf(cBhvr.parentElement!, cBhvr),
                    ]);
                }

                break;
            }
        }
    }

    const effects: TimingEffect[] = [];

    for (const node of effectNodes) {
        const presetClass = node.getAttribute('presetClass')!;

        // Walk up to the sequence the effect belongs to, adding the delays of the groups on the way.
        let seqRoot: Element | null = null;
        let delay = startDelay(node);
        let waits = false;

        for (let parent = node.parentElement; parent !== null; parent = parent.parentElement) {
            if (parent.localName !== 'cTn') {
                continue;
            }

            const nodeType = parent.getAttribute('nodeType');

            if (nodeType === 'interactiveSeq' || nodeType === 'mainSeq') {
                seqRoot = parent;
                break;
            }

            delay += startDelay(parent);
            waits ||= waitsForTrigger(parent);
        }

        const seqType =
            seqRoot?.getAttribute('nodeType') === 'interactiveSeq'
                ? 'interactiveSeq'
                : seqRoot === null
                  ? null
                  : 'mainSeq';
        let trigger: TimingTrigger | null = null;

        if (seqRoot !== null && seqType === 'interactiveSeq') {
            const list = kids(seqRoot, 'stCondLst')[0];
            const cond = list === undefined ? undefined : kids(list, 'cond')[0];
            const target = cond === undefined ? undefined : all(cond, 'spTgt')[0];

            trigger =
                cond?.getAttribute('evt') === 'onClick' && target?.getAttribute('spid')
                    ? { on: 'click', spid: target.getAttribute('spid')! }
                    : { on: 'other', evt: cond?.getAttribute('evt') ?? 'none' };
        }

        effects.push({
            id: node.getAttribute('id') ?? '',
            presetClass,
            presetId: numberOf(node.getAttribute('presetID'), 0),
            nodeType: node.getAttribute('nodeType'),
            repeat: repeatOf(node) ?? 1,
            delay,
            startsWithSlide: seqType === 'mainSeq' && !waits && node.getAttribute('nodeType') !== 'clickEffect',
            // In the main sequence a click effect waits for a click on the slide; in a sequence started by a click
            // on a shape, only a group that waits for a further click does (a second tap on the same shape).
            waitsForClick: seqType === 'mainSeq' ? waits || node.getAttribute('nodeType') === 'clickEffect' : waits,
            seq: seqRoot?.getAttribute('id') ?? null,
            seqType,
            trigger,
            behaviours: behavioursOf.get(node) ?? [],
        });
    }

    return { hasTiming: true, effects, truncated };
}

// ——— Links ———

export interface SlideLink {
    /** The shape that carries the link (`p:cNvPr/@id`), or null when it cannot be found. */
    spid: string | null;
    /** On the shape itself (`p:cNvPr`) or on a run of its text (`a:rPr`). */
    level: 'shape' | 'text';
    /** `ppaction://hlinksldjump`, `ppaction://hlinkshowjump?jump=nextslide`, … or '' for a plain hyperlink. */
    action: string;
    /** The relationship id (`r:id`), '' when empty. */
    rId: string;
    /** The linked words (text links). */
    text: string;
    /**
     * How many times these words occur in the shape's text before this run, from 0 (text links; inside earlier runs
     * too, linked or not, and overlapping): the drawn words are looked for by their text, the nth time they
     * occur, so a run is told from the same words earlier in the shape by its place.
     */
    occurrence: number;
    tooltip: string;
    /** PowerPoint draws the linked words in the text's own colour, not the theme's link colour (`hlinkClr val="tx"`). */
    colourFromText: boolean;
}

const SHAPE_ELEMENTS = new Set(['sp', 'pic', 'cxnSp', 'graphicFrame', 'grpSp']);

/** The words of one run (`a:r`). */
function runText(run: Element): string {
    return kids(run, 't')
        .map((node) => node.textContent ?? '')
        .join('');
}

/** The shape (or picture, connector, table, group) a node of the slide belongs to, the nearest around it. */
function shapeAround(node: Element): Element | null {
    let shape: Element | null = node.parentElement;

    while (shape !== null && !SHAPE_ELEMENTS.has(shape.localName)) {
        shape = shape.parentElement;
    }

    return shape;
}

function ownerId(shape: Element): string | null {
    for (const child of childrenOf(shape)) {
        if (child.localName.startsWith('nv')) {
            return kids(child, 'cNvPr')[0]?.getAttribute('id') ?? null;
        }
    }

    return null;
}

/**
 * What one shape's text runs say laid end to end, as the drawing's text nodes are (`browserLocateRuns` looks the
 * linked words up in that), and where each run starts in it. Built once per shape, in one pass.
 */
interface ShapeRuns {
    flat: string;
    starts: Map<Element, number>;
}

/** Every kind of space as a plain one, one for one, so a position in the text stays a position in the shape. */
const plainSpaces = (text: string) => text.replace(/[\s\u00a0]/g, ' ');

function runsOf(shape: Element, cache: Map<Element, ShapeRuns>): ShapeRuns {
    const known = cache.get(shape);

    if (known !== undefined) {
        return known;
    }

    const starts = new Map<Element, number>();
    const pieces: string[] = [];
    let length = 0;

    // A walk down the shape's own children, in document order, with no list of all its descendants (that list is
    // slow to read in some DOMs, jsdom among them, and grows with the square of the runs). A shape inside it, a
    // group's child for example, has the text of its own, so the walk does not enter it.
    const pending: Element[] = childrenOf(shape).reverse();

    for (let element = pending.pop(); element !== undefined; element = pending.pop()) {
        if (SHAPE_ELEMENTS.has(element.localName)) {
            continue;
        }

        if (element.localName === 'r' || element.localName === 'fld') {
            const text = plainSpaces(runText(element));

            starts.set(element, length);
            pieces.push(text);
            length += text.length;

            continue;
        }

        for (let child = element.lastElementChild; child !== null; child = child.previousElementSibling) {
            pending.push(child);
        }
    }

    const runs: ShapeRuns = { flat: pieces.join(''), starts };
    cache.set(shape, runs);

    return runs;
}

/**
 * What the converter reads of the links of one slide before it stops: more text links than this on one shape, or
 * than this on the slide, are left out (a scene holds 24 tappable areas; an honest slide has a few).
 */
export const LINK_LIMITS = { textPerShape: 100, textPerSlide: 1000 } as const;

export interface LinkReport {
    links: SlideLink[];
    /** Some text links were left out (see LINK_LIMITS). */
    truncated: boolean;
}

/**
 * Every clickable link of a slide, in document order: on a shape (`a:hlinkClick` under `p:cNvPr`) or on a piece
 * of its text (under the `a:rPr` of a run). A link with no action and no relationship is empty and left out. The
 * work is linear in the size of the slide: the text of each shape is read once.
 */
export function parseLinkReport(xml: Source): LinkReport {
    const document = documentOf(xml);
    const links: SlideLink[] = [];
    const runs = new Map<Element, ShapeRuns>();
    const perShape = new Map<Element, number>();
    let textLinks = 0;
    let truncated = false;

    for (const link of document === null ? [] : all(document, 'hlinkClick')) {
        const parent = link.parentElement;
        const level =
            parent?.localName === 'cNvPr'
                ? 'shape'
                : parent?.localName === 'rPr' && parent.parentElement?.localName === 'r'
                  ? 'text'
                  : null;

        if (parent === null || level === null) {
            continue;
        }

        const action = (link.getAttribute('action') ?? '').trim();
        const rId = (link.getAttributeNS(RELATIONSHIPS_NS, 'id') ?? link.getAttribute('r:id') ?? '').trim();

        if (action === '' && rId === '') {
            continue;
        }

        let spid: string | null = null;
        let text = '';
        let occurrence = 0;

        if (level === 'shape') {
            spid = parent.getAttribute('id');
        } else {
            const run = parent.parentElement!;
            text = runText(run);
            const shape = shapeAround(run);

            spid = shape === null ? null : ownerId(shape);

            if (shape !== null) {
                const count = (perShape.get(shape) ?? 0) + 1;

                perShape.set(shape, count);

                if (count > LINK_LIMITS.textPerShape || textLinks >= LINK_LIMITS.textPerSlide) {
                    truncated = true;
                    continue;
                }

                // How many times these words already occur in the shape's text before this run (inside earlier
                // runs too, linked or not, and overlapping): the drawn words are looked for by their text, the
                // nth time they occur.
                const { flat, starts } = runsOf(shape, runs);
                const words = plainSpaces(text);
                const trimmed = words.trim();

                if (trimmed !== '') {
                    const at = (starts.get(run) ?? 0) + (words.length - words.trimStart().length);

                    for (
                        let found = flat.indexOf(trimmed);
                        found >= 0 && found < at;
                        found = flat.indexOf(trimmed, found + 1)
                    ) {
                        occurrence++;
                    }
                }
            }

            textLinks++;
        }

        links.push({
            spid,
            level,
            action,
            rId,
            text,
            occurrence,
            tooltip: link.getAttribute('tooltip') ?? '',
            colourFromText: all(link, 'hlinkClr').some((colour) => colour.getAttribute('val') === 'tx'),
        });
    }

    return { links, truncated };
}

export const parseLinks = (xml: Source): SlideLink[] => parseLinkReport(xml).links;

// ——— Shapes ———

export interface ShapeInfo {
    id: string;
    name: string;
    /** PowerPoint's own description of the shape (`descr`, "alt text"); '' when none. */
    descr: string;
    /** The shape's own text, paragraphs joined by a space; '' when it has none. */
    text: string;
    /** The shape lies inside a group, so it is not a node of its own on the slide. */
    inGroup: boolean;
    /**
     * The ids of the groups around the shape, innermost first ([] when it lies on the slide itself). A group that
     * starts hidden is the one node (and layer) of the drawn slide, so everything inside it starts hidden with it.
     */
    groupIds: string[];
    /** The shape is a picture (`p:pic`). */
    isPicture: boolean;
    /** Hidden in PowerPoint's Selection Pane (`hidden="1"`), itself or through a group around it. */
    hidden: boolean;
}

const isHidden = (properties: Element | undefined) =>
    properties?.getAttribute('hidden') === '1' || properties?.getAttribute('hidden') === 'true';

/** The text of one paragraph: runs and fields in order, line breaks as spaces. */
function paragraphText(paragraph: Element): string {
    let text = '';

    for (const child of childrenOf(paragraph)) {
        if (child.localName === 'r' || child.localName === 'fld') {
            text += runText(child);
        } else if (child.localName === 'br') {
            text += ' ';
        }
    }

    return text;
}

/**
 * The slide's shapes (every `p:cNvPr` but the slide's own root group), in document order, each id once, with
 * their own text (the paragraphs whose nearest shape around them is this one).
 */
export function parseShapes(xml: Source): ShapeInfo[] {
    const document = documentOf(xml);
    const shapes = new Map<string, ShapeInfo>();
    const texts = new Map<Element, string[]>();

    for (const paragraph of document === null ? [] : all(document, 'p')) {
        if (!(paragraph.namespaceURI ?? '').includes('drawingml')) {
            continue;
        }

        const shape = shapeAround(paragraph);
        const text = paragraphText(paragraph);

        if (shape !== null && text.trim() !== '') {
            const list = texts.get(shape);

            if (list === undefined) {
                texts.set(shape, [text]);
            } else {
                list.push(text);
            }
        }
    }

    for (const properties of document === null ? [] : all(document, 'cNvPr')) {
        const id = properties.getAttribute('id');
        const owner = properties.parentElement?.parentElement ?? null;

        if (id === null || owner === null || !SHAPE_ELEMENTS.has(owner.localName)) {
            continue;
        }

        let inGroup = false;
        let hidden = isHidden(properties);
        const groupIds: string[] = [];

        for (let parent = owner.parentElement; parent !== null; parent = parent.parentElement) {
            if (parent.localName === 'grpSp') {
                const own = kids(kids(parent, 'nvGrpSpPr')[0] ?? parent, 'cNvPr')[0];
                const groupId = own?.getAttribute('id');

                inGroup = true;
                hidden ||= isHidden(own);

                if (groupId !== null && groupId !== undefined) {
                    groupIds.push(groupId);
                }
            }
        }

        // A picture or shape written twice (mc:AlternateContent) is one shape.
        if (!shapes.has(id)) {
            shapes.set(id, {
                id,
                name: properties.getAttribute('name') ?? '',
                descr: (properties.getAttribute('descr') ?? '').trim(),
                text: (texts.get(owner) ?? []).join(' '),
                inGroup,
                groupIds,
                isPicture: owner.localName === 'pic',
                hidden,
            });
        }
    }

    return [...shapes.values()];
}

// ——— What a scene cannot carry ———

export interface SlideMedia {
    /** The transition's kinds (`fade`, `push`, `vortex`), or null when the slide just cuts. */
    transition: string | null;
    /** The slide advances by itself after this many milliseconds. */
    advanceAfterMs: number | null;
    /**
     * A click moves on to the next slide in a slide show (PowerPoint's "On Mouse Click"; true unless the transition
     * says `advClick="0"`).
     */
    advanceOnClick: boolean;
    /** Recorded narration or any other sound (an audio shape, an audio node in the timing tree, a transition sound). */
    audio: boolean;
    video: boolean;
}

const AUDIO_ELEMENTS = new Set(['audio', 'audioFile', 'wavAudioFile', 'sndAc', 'snd']);
const VIDEO_ELEMENTS = new Set(['video', 'videoFile', 'quickTimeFile']);

export function parseMedia(xml: Source): SlideMedia {
    const document = documentOf(xml);
    const media: SlideMedia = {
        transition: null,
        advanceAfterMs: null,
        advanceOnClick: true,
        audio: false,
        video: false,
    };

    if (document === null) {
        return media;
    }

    const names = new Set<string>();

    for (const transition of all(document, 'transition')) {
        childrenOf(transition)
            .filter((child) => !AUDIO_ELEMENTS.has(child.localName))
            .forEach((child) => names.add(child.localName));

        if (transition.getAttribute('advClick') === '0' || transition.getAttribute('advClick') === 'false') {
            media.advanceOnClick = false;
        }

        const advance = transition.getAttribute('advTm');

        if (advance !== null && media.advanceAfterMs === null) {
            media.advanceAfterMs = Math.max(0, numberOf(advance, 0));
        }
    }

    media.transition = names.size > 0 ? [...names].join(', ') : null;

    for (const element of all(document, '*')) {
        media.audio ||= AUDIO_ELEMENTS.has(element.localName);
        media.video ||= VIDEO_ELEMENTS.has(element.localName);
    }

    return media;
}

export interface ParsedSlide {
    timing: TimingModel;
    links: SlideLink[];
    /** Some text links were left out because the slide had more than the converter reads (LINK_LIMITS). */
    linksTruncated: boolean;
    shapes: ShapeInfo[];
    media: SlideMedia;
}

export function parseSlideXml(xml: string): ParsedSlide {
    // Read once; the four readers only look at it.
    const document = parse(xml);
    const { links, truncated } = parseLinkReport(document);

    return {
        timing: parseTiming(document),
        links,
        linksTruncated: truncated,
        shapes: parseShapes(document),
        media: parseMedia(document),
    };
}
