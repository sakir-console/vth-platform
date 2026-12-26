/**
 * A harness for the scene builder's tests (O-16): shapes described once become both the slide's XML (timing,
 * links, descriptions) and the drawn slide (a fake `SlideDrawing` that records what was photographed), so
 * `buildSlide` runs with no browser.
 */
import {
    buildSlide,
    NoteSink,
    PictureStore,
    type BuildContext,
    type LinkOutcome,
} from '@/components/authoring/slides/scene/build';
import type {
    DrawnNode,
    Picture,
    RunRef,
    SceneFallbackTexts,
    SlideDrawing,
} from '@/components/authoring/slides/scene/model';
import { minLayerSide } from '@/components/authoring/slides/scene/geometry';
import { parseSlideXml, type SlideLink } from '@/components/authoring/slides/scene/slideXml';
import type { PptxSlideInfo } from '@/components/authoring/slides/pptxPackage';
import { slideMotionProblems } from '@/components/slides/scene/sceneMotion';
import type { ConversionNote, SceneJump, SceneRect, SceneSlide } from '@/components/slides/scene/types';

/** The words the tests give the converter where a deck gives none (Bangla, as the Studio's default). */
export const TEXTS: SceneFallbackTexts = {
    button: 'বোতাম',
    next: 'পরের স্লাইড',
    slideNumber: 'স্লাইড {n}',
    picture: 'ছবি {n}',
    jumps: {
        previous: 'আগের স্লাইড',
        first: 'প্রথম স্লাইড',
        last: 'শেষ স্লাইড',
        back: 'আগে দেখা স্লাইড',
        end: 'শেষ',
    },
};

/** The same in English, to show that nothing is fixed in one language. */
export const TEXTS_EN: SceneFallbackTexts = {
    button: 'Button',
    next: 'Next slide',
    slideNumber: 'Slide {n}',
    picture: 'Picture {n}',
    jumps: { previous: 'Previous slide', end: 'Finish' },
};

const NS =
    'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"';

export const target = (spid: string) => `<p:tgtEl><p:spTgt spid="${spid}"/></p:tgtEl>`;

export const setVisibility = (spid: string, value: 'visible' | 'hidden', delay = 0) =>
    `<p:set><p:cBhvr><p:cTn id="9" dur="1" fill="hold"><p:stCondLst><p:cond delay="${delay}"/></p:stCondLst></p:cTn>${target(spid)}` +
    `<p:attrNameLst><p:attrName>style.visibility</p:attrName></p:attrNameLst></p:cBhvr><p:to><p:strVal val="${value}"/></p:to></p:set>`;

export const effect = (attrs: string, inner: string, delay = 0) =>
    `<p:par><p:cTn id="5" ${attrs} fill="hold"><p:stCondLst><p:cond delay="${delay}"/></p:stCondLst><p:childTnLst>${inner}</p:childTnLst></p:cTn></p:par>`;

export const animScale = (spid: string, by = 105_000, dur = 500, extra = '') =>
    `<p:animScale><p:cBhvr><p:cTn id="7" dur="${dur}" autoRev="1" fill="hold">${extra}</p:cTn>${target(spid)}</p:cBhvr><p:by x="${by}" y="${by}"/></p:animScale>`;

export const animFade = (
    spid: string,
    transition: 'in' | 'out' = 'out',
    filter = 'fade',
    tmFilter = '0, 0; .2, .5; .8, .5; 1, 0',
    autoRev = false,
) =>
    `<p:animEffect transition="${transition}" filter="${filter}"><p:cBhvr><p:cTn id="6" dur="1000"${autoRev ? ' autoRev="1"' : ''} tmFilter="${tmFilter}"/>${target(spid)}</p:cBhvr></p:animEffect>`;

export const animRot = (spid: string, by: number, dur: number, delay: number, autoRev = false) =>
    `<p:animRot by="${by}"><p:cBhvr><p:cTn id="8" dur="${dur}"${autoRev ? ' autoRev="1"' : ''} fill="hold"><p:stCondLst><p:cond delay="${delay}"/></p:stCondLst></p:cTn>${target(spid)}` +
    '<p:attrNameLst><p:attrName>r</p:attrName></p:attrNameLst></p:cBhvr></p:animRot>';

/** A main sequence: each group either starts with the slide (`auto`) or waits for a click on the slide. */
export function mainSequence(groups: { auto: boolean; effects: string }[]): string {
    return (
        '<p:timing><p:tnLst><p:par><p:cTn id="1" dur="indefinite" nodeType="tmRoot"><p:childTnLst>' +
        '<p:seq><p:cTn id="2" dur="indefinite" nodeType="mainSeq"><p:childTnLst>' +
        groups
            .map(
                (group) =>
                    `<p:par><p:cTn id="3" fill="hold"><p:stCondLst><p:cond delay="indefinite"/>${group.auto ? '<p:cond evt="onBegin" delay="0"><p:tn val="2"/></p:cond>' : ''}</p:stCondLst>` +
                    `<p:childTnLst><p:par><p:cTn id="4" fill="hold"><p:stCondLst><p:cond delay="0"/></p:stCondLst><p:childTnLst>${group.effects}</p:childTnLst></p:cTn></p:par></p:childTnLst></p:cTn></p:par>`,
            )
            .join('') +
        '</p:childTnLst></p:cTn></p:seq></p:childTnLst></p:cTn></p:par></p:tnLst></p:timing>'
    );
}

/** An interactive sequence started by an event on a shape. */
export function interactiveSequence(spid: string, effects: string, evt = 'onClick'): string {
    return (
        '<p:timing><p:tnLst><p:par><p:cTn id="1" dur="indefinite" nodeType="tmRoot"><p:childTnLst>' +
        `<p:seq><p:cTn id="2" nodeType="interactiveSeq" fill="hold"><p:stCondLst><p:cond evt="${evt}" delay="0">${target(spid)}</p:cond></p:stCondLst><p:childTnLst>` +
        `<p:par><p:cTn id="3" fill="hold"><p:stCondLst><p:cond delay="0"/></p:stCondLst><p:childTnLst>${effects}</p:childTnLst></p:cTn></p:par>` +
        '</p:childTnLst></p:cTn></p:seq></p:childTnLst></p:cTn></p:par></p:tnLst></p:timing>'
    );
}

/** "Appear" on a click, then "Disappear" `after` ms later, as PowerPoint writes a click-to-reveal. */
export const clickToReveal = (trigger: string, shown: string, after = 1500) =>
    interactiveSequence(
        trigger,
        effect('presetID="1" presetClass="entr" nodeType="clickEffect"', setVisibility(shown, 'visible')) +
            effect('presetID="1" presetClass="exit" nodeType="afterEffect"', setVisibility(shown, 'hidden'), after),
    );

export interface ShapeSpec {
    id: string;
    name?: string;
    descr?: string;
    /** Box in pixels. */
    rect?: [number, number, number, number];
    text?: string;
    /** The visible text's box (default: the middle of the shape). */
    textRect?: [number, number, number, number] | null;
    filled?: boolean;
    /** The renderer did not draw it where the model puts it. */
    located?: boolean;
    inGroup?: boolean;
    /**
     * The id of the group this shape lies in. The group is another shape of the list (the one node of the drawn slide,
     * as the renderer makes it), the XML nests the shapes, and a shape in a group is no node of its own.
     */
    group?: string;
    /** A link on the shape: the action, and its relationship id. */
    shapeLink?: [action: string, rId: string];
    /** A link on a run of the shape's text. */
    textLink?: [action: string, rId: string];
    /** More links on other runs of the same text. */
    moreTextLinks?: [action: string, rId: string][];
    tooltip?: string;
    /** Hidden in PowerPoint's Selection Pane. */
    hidden?: boolean;
    /** A picture (`p:pic`). */
    picture?: boolean;
    /** The renderer drew its error box in place of this shape (measured as a placeholder). */
    placeholder?: boolean;
    /** The renderer reported an error for this shape. */
    failed?: boolean;
    /** How many lines the text takes. */
    lines?: number;
    /** The box the file gives the shape, when it is not the drawn one (a text box that grew with its text). */
    declared?: [number, number, number, number];
}

export interface SlideSpec {
    shapes: ShapeSpec[];
    timing?: string;
    transition?: string;
    audio?: boolean;
    /** Where each linked run was drawn (default: side by side along the top of the shape's box). */
    runBoxes?: (index: number, runs: readonly RunRef[]) => (SceneRect | null)[];
    texts?: SceneFallbackTexts;
    nextJump?: SceneJump;
    video?: boolean;
    info?: Partial<PptxSlideInfo>;
    mappingRepaired?: boolean;
    /** Decides what a link leads to (default: a slide link goes to s2, a show-jump to next). */
    resolve?: (link: SlideLink) => LinkOutcome;
    number?: number;
    key?: string;
    /** What the photographs look like, by what is photographed (default: unique bytes). */
    layerBytes?: (node: DrawnNode) => string;
    baseBytes?: (hide: readonly number[]) => string;
    keysOfSlides?: Record<string, number>;
}

const esc = (text: string) =>
    text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');

function slideXml(spec: SlideSpec): string {
    const render = (shape: ShapeSpec): string => {
        const link = shape.shapeLink
            ? `<a:hlinkClick r:id="${shape.shapeLink[1]}" action="${shape.shapeLink[0]}"${shape.tooltip ? ` tooltip="${esc(shape.tooltip)}"` : ''}/>`
            : '';
        const text = shape.text ?? '';
        const run = text
            ? `<a:p>${[shape.textLink, ...(shape.moreTextLinks ?? [])].map((link, n) => `<a:r><a:rPr>${link ? `<a:hlinkClick r:id="${link[1]}" action="${link[0]}"/>` : ''}</a:rPr><a:t>${esc(n === 0 ? text : `${text} ${n}`)}</a:t></a:r>`).join('')}</a:p>`
            : '';
        const properties = `<p:cNvPr id="${shape.id}" name="${esc(shape.name ?? `Shape ${shape.id}`)}"${shape.descr ? ` descr="${esc(shape.descr)}"` : ''}${shape.hidden ? ' hidden="1"' : ''}>${link}</p:cNvPr>`;
        const members = spec.shapes.filter((member) => member.group === shape.id);

        if (members.length > 0) {
            return `<p:grpSp><p:nvGrpSpPr>${properties}</p:nvGrpSpPr>${members.map(render).join('')}</p:grpSp>`;
        }

        const inner = shape.picture
            ? `<p:pic><p:nvPicPr>${properties}</p:nvPicPr></p:pic>`
            : `<p:sp><p:nvSpPr>${properties}</p:nvSpPr><p:txBody>${run}</p:txBody></p:sp>`;

        return shape.inGroup && shape.group === undefined
            ? `<p:grpSp><p:nvGrpSpPr><p:cNvPr id="${900 + Number(shape.id.replace(/\D/g, '') || 0)}" name="Group"/></p:nvGrpSpPr>${inner}</p:grpSp>`
            : inner;
    };
    const shapes = spec.shapes
        .filter((shape) => shape.group === undefined)
        .map(render)
        .join('');

    return (
        `<p:sld ${NS}><p:cSld><p:spTree>${shapes}</p:spTree></p:cSld>` +
        (spec.transition ?? '') +
        (spec.audio ? '<p:extraAudio><a:audioFile r:link="rId8"/></p:extraAudio>' : '') +
        (spec.video ? '<p:extraVideo><a:videoFile r:link="rId9"/></p:extraVideo>' : '') +
        `${spec.timing ?? ''}</p:sld>`
    );
}

const blobOf = (bytes: string): Picture => ({
    blob: new Blob([bytes], { type: 'image/png' }),
    mime: 'image/png',
    width: 10,
    height: 10,
});

export interface BuildRun {
    slide: SceneSlide;
    notes: ConversionNote[];
    cx: BuildContext;
    /** The `hide` lists the base picture was asked for. */
    baseCalls: number[][];
    /** The shapes (by model position) and boxes that layers were photographed for. */
    layerCalls: { index: number; box: { x: number; y: number; w: number; h: number } }[];
}

const defaultResolve = (link: SlideLink): LinkOutcome =>
    /hlinkshowjump/.test(link.action)
        ? { kind: 'jump', jump: { rel: 'next' } }
        : { kind: 'jump', jump: { to: link.rId === 'rId5' ? 's3' : 's2' } };

export async function runBuild(spec: SlideSpec, shared?: { cx: BuildContext }): Promise<BuildRun> {
    const xml = slideXml(spec);
    const parsed = parseSlideXml(xml);
    // A shape in a group is no node of the drawn slide: the group is.
    const placed = spec.shapes.filter((shape) => shape.group === undefined);
    const nodes: DrawnNode[] = placed.map((shape, index) => {
        const rect = shape.rect ?? [100, 100, 200, 80];
        const box = { x: rect[0], y: rect[1], w: rect[2], h: rect[3] };
        const textRect =
            shape.textRect === undefined
                ? shape.text
                    ? { x: box.x + box.w / 2 - 30, y: box.y + box.h / 2 - 15, w: 60, h: 30 }
                    : null
                : shape.textRect === null
                  ? null
                  : { x: shape.textRect[0], y: shape.textRect[1], w: shape.textRect[2], h: shape.textRect[3] };

        return {
            index,
            id: shape.id,
            name: shape.name ?? `Shape ${shape.id}`,
            type: 'shape',
            located: shape.located ?? true,
            metrics: {
                rect: box,
                textRect,
                text: shape.text ?? '',
                filled: shape.filled ?? false,
                lines: shape.lines ?? 1,
                placeholder: shape.placeholder ?? false,
            },
            ...(shape.declared === undefined
                ? {}
                : {
                      declared: {
                          x: shape.declared[0],
                          y: shape.declared[1],
                          w: shape.declared[2],
                          h: shape.declared[3],
                      },
                  }),
            failed: shape.failed ?? false,
        };
    });
    const sequentialRuns = (index: number, runs: readonly RunRef[]): (SceneRect | null)[] => {
        const home = nodes[index]!.metrics.rect;

        return runs.map((_, n) => ({ x: home.x + n * 120, y: home.y, w: 100, h: 30 }));
    };
    const baseCalls: number[][] = [];
    const layerCalls: BuildRun['layerCalls'] = [];
    const drawing: SlideDrawing = {
        nodes,
        mappingRepaired: spec.mappingRepaired ?? false,
        runBoxes: spec.runBoxes ?? sequentialRuns,
        capture: {
            base: async (hide) => {
                baseCalls.push([...hide]);

                return blobOf(spec.baseBytes?.(hide) ?? `base ${spec.number ?? 1} ${hide.join(',')}`);
            },
            layer: async (index, box) => {
                layerCalls.push({ index, box });

                return blobOf(
                    spec.layerBytes?.(nodes[index]!) ?? `layer ${spec.number ?? 1} ${index} ${JSON.stringify(box)}`,
                );
            },
        },
    };
    const cx: BuildContext = shared?.cx ?? {
        size: { w: 1280, h: 720 },
        notes: new NoteSink(),
        pictures: new PictureStore(async (blob) => blob.text()),
        texts: spec.texts ?? TEXTS,
        // 1280 px wide slide: pictures are 1600 px wide, 1.25 canvas pixels per scene pixel.
        minLayerSide: minLayerSide(1.25),
    };
    const number = spec.number ?? 1;
    const slide = await buildSlide(
        {
            number,
            key: spec.key ?? `s${number}`,
            info: {
                number,
                path: `ppt/slides/slide${number}.xml`,
                hidden: false,
                text: '',
                notes: '',
                legacyFonts: [],
                notesLegacyFonts: [],
                ...spec.info,
            },
            parsed,
            drawing,
            resolve: spec.resolve ?? defaultResolve,
            slideNumberOfKey: (key) => spec.keysOfSlides?.[key] ?? (/^s\d+$/.test(key) ? Number(key.slice(1)) : null),
            nextJump: spec.nextJump ?? { to: `s${number + 1}` },
        },
        cx,
    );

    // Every slide any converter test builds is held to the motion rule the server enforces (D-248): a test that builds a
    // slide which flashes or shakes too fast fails here, whatever it was written to check.
    const motion = slideMotionProblems(slide);

    if (motion.length > 0) {
        throw new Error(
            `The builder made a slide the server's motion rule refuses: ${motion.map((problem) => `${problem.code} at ${problem.path}`).join(', ')}`,
        );
    }

    return { slide, notes: cx.notes.list, cx, baseCalls, layerCalls };
}
