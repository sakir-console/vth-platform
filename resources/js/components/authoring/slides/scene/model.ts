/**
 * The seam between drawing a slide (draw.ts, which needs a browser) and building its scene (build.ts, which
 * does not): what the converter learns about each drawn shape and how it takes a picture of it. The builder's
 * tests inject a fake `SlideDrawing`; the end-to-end tests inject a fake renderer instead.
 */
import type { SceneRect } from '@/components/slides/scene/types';

/**
 * The words the converter needs when a deck gives none (a button with no text, a slide with no text), in the
 * author's language. The Studio passes its own i18n strings, so nothing here is fixed in one language.
 */
export interface SceneFallbackTexts {
    /** The name of a button that has nothing to say about itself: "বোতাম" / "Button". */
    button: string;
    /** The name of the button that goes on to the next slide: "পরের স্লাইড" / "Next slide". */
    next: string;
    /** A slide by its number, with the placeholder `{n}`: "স্লাইড {n}" / "Slide {n}". */
    slideNumber: string;
    /** A picture by its number, with the placeholder `{n}`: "ছবি {n}" / "Picture {n}". */
    picture: string;
    /**
     * Optional names for the other jumps of a button without a text of its own; each falls back to `button`.
     * ("আগের স্লাইড" / "Previous slide" is the one worth giving.)
     */
    jumps?: Partial<Record<'previous' | 'first' | 'last' | 'back' | 'end', string>>;
    /** Optional: writes a number in the author's digits ("৫"); default is `String(n)`. */
    formatNumber?: (n: number) => string;
}

/** What is measured about one drawn shape. All boxes are in scene pixels, origin at the slide's top left. */
export interface NodeMetrics {
    /** The shape's drawn box. */
    rect: SceneRect;
    /** The box around the shape's visible text; null when it has none. */
    textRect: SceneRect | null;
    /** The shape's visible text, whitespace collapsed. */
    text: string;
    /** The shape paints something of its own (a coloured button, a picture, an outline). */
    filled: boolean;
    /** How many lines the visible text takes (1 when not measured). */
    lines?: number;
    /** The shape is the renderer's own error box ("Render Error", "Image not found", "Unsupported format"). */
    placeholder?: boolean;
}

/** One shape of the slide model (`slide.nodes[i]`) with what the drawing shows of it. */
export interface DrawnNode {
    /** The model's position in `slide.nodes` (the shape's z-order, back to front). */
    index: number;
    /** PowerPoint's shape id (`p:cNvPr/@id`), as a string. */
    id: string;
    name: string;
    type: string;
    /** The drawn element was found for this shape (the model-to-drawing mapping holds for it). */
    located: boolean;
    metrics: NodeMetrics;
    /**
     * The box the file itself gives the shape (turned shapes: the box around them), in scene pixels; null when the
     * shape inherits its place. The drawn box (`metrics.rect`) can differ from it: a text box that grows with its
     * text is drawn taller than the file says, and the text then sticks out of the box PowerPoint has.
     */
    declared?: SceneRect | null;
    /** The renderer reported an error drawing this shape (it drew its error box instead). */
    failed?: boolean;
}

/** A picture the converter took, before it is given a local id. */
export interface Picture {
    blob: Blob;
    mime: 'image/png' | 'image/jpeg';
    width: number;
    height: number;
}

/**
 * One run of linked words in a shape's text: the words, and how many times those words already occur in the shape's
 * text before this run (from 0; inside earlier runs too, so "৭৮" after "৭৭৮" is the second occurrence).
 */
export interface RunRef {
    text: string;
    occurrence: number;
}

export interface SlideCapture {
    /** A picture of the whole slide without the shapes at these model positions. */
    base(hide: readonly number[]): Promise<Picture>;
    /** A transparent picture of one shape alone, cropped to `box` (scene pixels, whole numbers). */
    layer(index: number, box: SceneRect): Promise<Picture>;
}

/** A slide drawn and ready to measure and photograph; valid only while `draw` is running. */
export interface SlideDrawing {
    /** One entry per shape of the slide model, in the model's order. */
    nodes: DrawnNode[];
    capture: SlideCapture;
    /** The mapping from the model to the drawing did not hold and shapes were looked for by their boxes. */
    mappingRepaired: boolean;
    /**
     * Where the given runs of linked words were drawn inside the shape at this model position (scene pixels), one
     * entry per run; null for a run that could not be found. Only asked for a shape with several different links.
     */
    runBoxes(index: number, runs: readonly RunRef[]): (SceneRect | null)[];
}
