/**
 * Text the converter writes into a scene (owner decision O-16): a slide's `alt`, a hotspot's or layer's `label`.
 *
 * Everything the converter copies out of a deck goes through `cleanText`, which makes it the plain words the
 * server accepts (`SceneValidator`: texts are cleaned with `PlainText`, then refused when they hold a web address
 * or an ASCII angle bracket, or no visible character), so an honest deck always saves:
 *
 * - control characters, lone surrogates, bidirectional controls and the invisible format characters are removed
 *   (the Bangla joiners U+200C and U+200D stay: the script needs them), whitespace is collapsed, NFC;
 * - web addresses are removed, each up to the next space: `scheme://…`, `www.…`, `javascript:` / `vbscript:` /
 *   `livescript:` / `mailto:` (with what follows), and `data:`, `tel:`, `sms:`, `blob:`, `file:`, `about:`,
 *   `intent:`, `callto:`, `view-source:`, `ms-…:` when text follows the colon directly. These are the server's
 *   patterns, tested on the text without its joiners, so `java<ZWJ>script:` does not hide;
 * - `<` and `>` become the full-width less-than sign (U+FF1C) and greater-than sign (U+FF1E): a maths slide that says `3 < 5` keeps its
 *   meaning, and no tag can be spelled;
 * - a text without a visible character (only spaces, joiners, marks) is "nothing", and the caller falls back to
 *   its fallback text;
 * - at most `max` characters (code points), cut at a whole character (a grapheme where the browser can tell) and
 *   at a word when one lies near the end, with "…".
 *
 * `cleanText` is idempotent: cleaning a cleaned text changes nothing.
 */
import { SCENE_LIMITS } from '@/components/slides/scene/types';

/** Whitespace of any kind (lines included) as single spaces. */
export function oneLine(text: string): string {
    return text
        .normalize('NFC')
        .replace(/[\s\p{Z}]+/gu, ' ')
        .trim();
}

/** The most raw text looked at: far above any limit, so hostile text costs a bounded amount of work. */
const RAW_MAX = 5000;

/** Control characters other than the white-space ones, lone surrogates, bidi controls. */
const DROP = /[\u0000-\u0008\u000e-\u001f\u007f-\u009f؜‎‏‪-‮⁦-⁩]|\p{Cs}/gu;
/** The format characters that draw nothing, except the joiners Bangla is written with, and the Hangul fillers. */
const INVISIBLE = /(?![‌‍])\p{Cf}|[ᅟᅠㅤﾠ]/gu;
const JOINERS = /[‌‍]/;
/** The server's test for "has something to read": a letter, number, mark of punctuation or symbol that draws. */
const VISIBLE = /(?![ᅟᅠ⠀ㅤﾠ\u{1d159}￼])[\p{L}\p{N}\p{P}\p{S}]/u;

/**
 * The web addresses of the server's `SceneValidator::MARKUP`, each taken up to the end of its run of
 * non-space characters (no look-behind, which older browsers lack: the boundary is a captured character).
 */
const ADDRESSES: readonly { pattern: RegExp; skip: number }[] = [
    { pattern: /[a-z][a-z0-9+.-]*:\/\/\S*/giu, skip: 0 },
    { pattern: /(^|[^a-z0-9])(www\.\S*)/giu, skip: 1 },
    { pattern: /(^|[^a-z0-9+.-])((?:javascript|vbscript|livescript|mailto)\s*:\S*)/giu, skip: 1 },
    {
        pattern: /(^|[^a-z0-9+.-])((?:data|tel|sms|blob|file|about|intent|callto|view-source|ms-[a-z0-9-]+):\S\S*)/giu,
        skip: 1,
    },
];

/** The text without its joiners, with the index in the original of every character kept. */
function withoutJoiners(text: string): { view: string; at: number[] } {
    if (!JOINERS.test(text)) {
        return { view: text, at: [] };
    }

    const at: number[] = [];
    let view = '';

    for (let index = 0; index < text.length; index++) {
        const unit = text[index]!;

        if (unit !== '‌' && unit !== '‍') {
            view += unit;
            at.push(index);
        }
    }

    at.push(text.length);

    return { view, at };
}

/** Removes every web address from a text; false in `removed` when there was none. */
function withoutAddresses(text: string): { text: string; removed: boolean } {
    let current = text;
    let removed = false;

    // One pass removes every address it finds; removing one can leave two halves of another side by side, so look
    // again, a few times at most (each pass shortens the text).
    for (let pass = 0; pass < 6; pass++) {
        const { view, at } = withoutJoiners(current);
        const ranges: [number, number][] = [];

        for (const { pattern, skip } of ADDRESSES) {
            for (const match of view.matchAll(pattern)) {
                const start = match.index + (skip === 0 ? 0 : match[1]!.length);

                ranges.push([start, match.index + match[0].length]);
            }
        }

        if (ranges.length === 0) {
            return { text: current, removed };
        }

        removed = true;
        ranges.sort((a, b) => a[0] - b[0]);
        const original = (index: number) => (at.length === 0 ? index : at[index]!);
        let result = '';
        let from = 0;

        for (const [start, end] of ranges) {
            const last = original(end);

            if (last <= from) {
                continue;
            }

            result += current.slice(from, Math.max(from, original(start)));
            from = last;
        }

        current = result + current.slice(from);
    }

    // Still not clean after all that: there is no honest reading of it.
    return { text: '', removed: true };
}

/** The first `max` characters (code points) of a text, cut at a whole character when the browser can tell. */
function head(text: string, max: number): string {
    if (typeof Intl.Segmenter !== 'function') {
        return [...text].slice(0, max).join('');
    }

    let kept = '';
    let count = 0;

    for (const { segment } of new Intl.Segmenter(undefined, { granularity: 'grapheme' }).segment(text)) {
        const size = [...segment].length;

        if (count + size > max) {
            break;
        }

        kept += segment;
        count += size;
    }

    return kept;
}

/**
 * A word that ends in a colon and would be an address if anything but a space followed it: `data:`, `tel:`,
 * `file:` … ("Data: 123" is plain words, "Data:…" is not). The server's patterns, tested on the text without its
 * joiners.
 */
const ENDS_IN_SCHEME = /(?:^|[^a-z0-9+.-])(?:data|tel|sms|blob|file|about|intent|callto|view-source|ms-[a-z0-9-]+):$/iu;

/**
 * At most `max` characters on one line: cut at a word near the limit, with "…", when longer. The cut never leaves a
 * scheme word with its colon right in front of the "…": that would write an address the server refuses, so the
 * word is dropped with it.
 */
export function clip(text: string, max: number): string {
    const line = oneLine(text);

    if ([...line].length <= max) {
        return line;
    }

    const cut = head(line, max - 1);
    const space = cut.lastIndexOf(' ');
    const cutAt = space >= cut.length - 40 && space > 0 ? space : cut.length;
    let body = cut.slice(0, cutAt).trimEnd();

    // "File: Data:" goes whole; every pass shortens the text.
    while (ENDS_IN_SCHEME.test(body.replace(/[\u200c\u200d]/g, ''))) {
        body = body.replace(/\S*$/u, '').trimEnd();
    }

    return `${body}…`;
}

export interface CleanedText {
    /** The plain words, or '' when nothing readable is left (the caller uses its fallback text). */
    text: string;
    /** A web address was taken out of it (the author is told). */
    removedAddress: boolean;
}

/** Makes text from a deck the plain words a scene may hold, at most `max` characters. See the file header. */
export function cleanText(raw: string, max: number): CleanedText {
    let text = raw.length > RAW_MAX ? raw.slice(0, RAW_MAX) : raw;

    text = text
        .normalize('NFC')
        .replace(/[\t\n\v\f\r\u0085\u2028\u2029]/g, ' ')
        .replace(DROP, '')
        .replace(INVISIBLE, '');

    const stripped = withoutAddresses(text);

    text = oneLine(stripped.text.replace(/</g, '\uff1c').replace(/>/g, '\uff1e'));

    if (!VISIBLE.test(text)) {
        return { text: '', removedAddress: stripped.removed };
    }

    text = clip(text, max).normalize('NFC');

    return { text: VISIBLE.test(text) ? text : '', removedAddress: stripped.removed };
}

/** The most code points of a shape's name kept in a note: the Studio shows 40 of them, so this is only a bound. */
export const SUBJECT_MAX = 200;

/**
 * A name from the file (a shape's or an effect's) as a note holds it: the Studio prints it among its own words, so
 * the characters that would reorder or hide the text around it are removed - control characters, lone surrogates,
 * bidirectional controls (an unclosed right-to-left override would reorder the rest of the line) and the invisible
 * format characters, with the same classes `cleanText` removes (the Bangla joiners stay) - whitespace is collapsed,
 * and at most `SUBJECT_MAX` code points are kept. Null when nothing readable is left. A name is not a description:
 * web addresses and angle brackets are left alone (the Studio prints it as text, never as markup).
 */
export function cleanSubject(raw: string): string | null {
    // Looked at: far fewer characters than a hostile name may have, so that a huge name costs a bounded amount of work.
    const text = oneLine(
        (raw.length > RAW_MAX ? raw.slice(0, RAW_MAX) : raw)
            .normalize('NFC')
            .replace(/[\t\n\v\f\r\u0085\u2028\u2029]/g, ' ')
            .replace(DROP, '')
            .replace(INVISIBLE, ''),
    );

    if (text === '') {
        return null;
    }

    const points = [...text];

    return points.length > SUBJECT_MAX ? points.slice(0, SUBJECT_MAX).join('').trimEnd() : text;
}

/** The first of these that holds readable text, cleaned; null when none does. */
export function firstText(candidates: Iterable<string>, max: number): { text: string; removedAddress: boolean } | null {
    for (const candidate of candidates) {
        const cleaned = cleanText(candidate, max);

        if (cleaned.text !== '') {
            return cleaned;
        }
    }

    return null;
}

export const labelOf = (text: string): string => cleanText(text, SCENE_LIMITS.labelChars).text;

/** A text template with `{n}` filled in. */
export function withNumber(template: string, number: string): string {
    return template.replace(/\{n\}/g, number);
}

/** One shape's contribution to a slide's description. */
export interface AltShape {
    /** PowerPoint's own description of the shape ("alt text"), '' when none. */
    descr: string;
    /** The shape's own text. */
    text: string;
}

export interface AltInput {
    /** The shapes that are on the slide when it appears, in document order (not hidden, not revealed later). */
    shapes: readonly AltShape[];
    /** The slide's text is in a legacy (Bijoy) font: Latin letters that only look like Bangla, so never used. */
    textUnreliable?: boolean;
    /** The words for a slide that has nothing to say about itself ("স্লাইড ৩"), already with its number. */
    fallback: string;
}

export interface DerivedAlt {
    alt: string;
    /** Always true: the converter derived it (the reviewer sees it under the slide in the preview). */
    altAuto: true;
    /** Where it came from: what the slide shows, or the numbered fallback. */
    source: 'content' | 'number';
    /** A web address was taken out of it. */
    removedAddress: boolean;
}

/**
 * A slide's text for screen readers: what is on it when it appears (the descriptions PowerPoint holds for its
 * shapes and the shapes' text, in document order, each once), else the numbered fallback; at most 600 characters.
 * Never the speaker notes (they are for the teacher and may hold the answers), never text of a shape that starts
 * hidden. A legacy-font text is never used: it would be read out as gibberish.
 */
export function deriveAlt(input: AltInput): DerivedAlt {
    const seen = new Set<string>();
    const pieces: string[] = [];

    for (const shape of input.shapes) {
        for (const piece of [shape.descr, input.textUnreliable ? '' : shape.text]) {
            const line = oneLine(piece);

            if (line !== '' && !seen.has(line)) {
                seen.add(line);
                pieces.push(line);
            }
        }
    }

    const cleaned = cleanText(pieces.join(' '), SCENE_LIMITS.altChars);

    if (cleaned.text !== '') {
        return { alt: cleaned.text, altAuto: true, source: 'content', removedAddress: cleaned.removedAddress };
    }

    const fallback = cleanText(input.fallback, SCENE_LIMITS.altChars).text;

    return {
        alt: fallback === '' ? '…' : fallback,
        altAuto: true,
        source: 'number',
        removedAddress: cleaned.removedAddress,
    };
}
