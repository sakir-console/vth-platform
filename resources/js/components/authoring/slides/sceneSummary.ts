/**
 * What the Studio tells the author (and the four-eyes reviewer) about a converted PowerPoint scene
 * (O-16, docs/interactive-slides.md): one line per slide with its picture, how many areas can be tapped,
 * how many things move, whether PowerPoint hides the slide, and the text a screen reader will say; and the
 * converter's notes, grouped so that a note that repeats on thirty slides is one line. Pure functions over the
 * scene and the notes, so the strip and its tests share one rule.
 */
import { SCENE_NEXT_HOTSPOT_KEY, type ConversionNote, type Scene } from '@/components/slides/scene/types';

export interface SceneSlideSummary {
    key: string;
    /** 1-based place in the scene. */
    position: number;
    /** The slide's number in the PowerPoint file when its key says so (`s7`), else its place. Notes use this one. */
    number: number;
    base: string;
    /** What a screen reader says for the slide. */
    alt: string;
    altAuto: boolean;
    /** Tappable areas. */
    clickable: number;
    /** Looping or repeating effects. */
    animated: number;
    /** Hidden in PowerPoint but kept because another slide links to it (said by the converter's notes). */
    hidden: boolean;
}

/** The slide number a converter key stands for: `s7` is slide 7 of the file. */
export function keyNumber(key: string): number | null {
    const match = /^s(\d{1,4})$/.exec(key);

    return match === null ? null : Number(match[1]);
}

export function summariseScene(scene: Scene, notes: readonly ConversionNote[] = []): SceneSlideSummary[] {
    const hiddenKept = new Set(
        notes.filter((note) => note.code === 'hidden_slide_kept' && note.slide !== null).map((note) => note.slide),
    );

    return scene.slides.map((slide, index) => {
        const number = keyNumber(slide.key) ?? index + 1;

        return {
            key: slide.key,
            position: index + 1,
            number,
            base: slide.base,
            alt: slide.alt,
            altAuto: slide.altAuto,
            clickable: slide.hotspots.filter((hotspot) => hotspot.key !== SCENE_NEXT_HOTSPOT_KEY).length,
            animated: slide.animations.length,
            hidden: hiddenKept.has(number),
        };
    });
}

const LEVEL_ORDER: Record<ConversionNote['level'], number> = { unsupported: 0, warning: 1, info: 2 };

/** The notes worst first (left out, then to check, then to know), each group in the converter's order. */
export function sortNotes(notes: readonly ConversionNote[]): ConversionNote[] {
    return notes
        .map((note, order) => ({ note, order }))
        .sort((a, b) => LEVEL_ORDER[a.note.level] - LEVEL_ORDER[b.note.level] || a.order - b.order)
        .map(({ note }) => note);
}

/** What the author knows a note's shape or effect by (its name in PowerPoint's Selection Pane), and where it is. */
export interface NoteSubject {
    slide: number | null;
    subject: string;
}

/** Every note of one kind (same level and code) in one place: the slides it happened on, and the names it names. */
export interface NoteGroup {
    level: ConversionNote['level'];
    code: ConversionNote['code'];
    /** The slides it happened on, ascending, each once; empty when it is about the whole file. */
    slides: number[];
    /** The shapes or effects it names, in the order the converter found them, each once. */
    subjects: NoteSubject[];
}

/** The longest name shown for a shape: a file may name a shape with a sentence. */
const SUBJECT_CHARS = 40;

function shortSubject(subject: string): string {
    const text = subject.replace(/\s+/g, ' ').trim();
    const chars = [...text];

    return chars.length > SUBJECT_CHARS ? `${chars.slice(0, SUBJECT_CHARS - 1).join('')}…` : text;
}

/**
 * The notes as lines for the author: one per kind, worst first (left out, then to check, then to know), with the
 * slide numbers collected and the names of the shapes involved. The converter's `detail` (English technical text
 * for tests and support) is never part of it. A note about the whole file is a line of its own.
 */
export function groupNotes(notes: readonly ConversionNote[]): NoteGroup[] {
    const groups = new Map<string, NoteGroup>();

    for (const note of sortNotes(notes)) {
        const key = `${note.level}|${note.code}|${note.slide === null ? 'file' : 'slides'}`;
        let group = groups.get(key);

        if (group === undefined) {
            group = { level: note.level, code: note.code, slides: [], subjects: [] };
            groups.set(key, group);
        }

        if (note.slide !== null && !group.slides.includes(note.slide)) {
            group.slides.push(note.slide);
        }

        const subject = note.subject === null || note.subject === undefined ? '' : shortSubject(note.subject);

        if (
            subject !== '' &&
            !group.subjects.some((known) => known.slide === note.slide && known.subject === subject)
        ) {
            group.subjects.push({ slide: note.slide, subject });
        }
    }

    for (const group of groups.values()) {
        group.slides.sort((a, b) => a - b);
        // By slide, so the author can walk through the file; the converter's order inside a slide.
        group.subjects = group.subjects
            .map((subject, order) => ({ subject, order }))
            .sort((a, b) => (a.subject.slide ?? 0) - (b.subject.slide ?? 0) || a.order - b.order)
            .map(({ subject }) => subject);
    }

    return [...groups.values()];
}

/** Slide numbers as runs: 1, 2, 3, 5, 8, 9 → [[1, 3], [5, 5], [8, 9]]. */
function slideRuns(slides: readonly number[]): [number, number][] {
    const runs: [number, number][] = [];

    for (const slide of [...new Set(slides)].sort((a, b) => a - b)) {
        const last = runs[runs.length - 1];

        if (last !== undefined && slide === last[1] + 1) {
            last[1] = slide;
        } else {
            runs.push([slide, slide]);
        }
    }

    return runs;
}

/** Slide numbers in words for a person: "1–3, 5, 8–9" (a run of two is "8, 9"). */
export function formatSlideList(slides: readonly number[], formatInteger: (value: number) => string): string {
    return slideRuns(slides)
        .map(([from, to]) =>
            to - from >= 2
                ? `${formatInteger(from)}–${formatInteger(to)}`
                : to === from
                  ? formatInteger(from)
                  : `${formatInteger(from)}, ${formatInteger(to)}`,
        )
        .join(', ');
}
