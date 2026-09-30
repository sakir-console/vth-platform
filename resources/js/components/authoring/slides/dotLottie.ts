/**
 * Opens a `.lottie` archive in the author's browser (D-189, §5.10), so the
 * server never parses a ZIP: it finds the archive's single animation and
 * returns its JSON, which the Studio then uploads as `<name>.json` for the
 * server's Lottie validator to decide on. No package is used: the ZIP
 * structures are read by `zipReader.ts`, and deflated entries are inflated
 * by the browser's own `DecompressionStream('deflate-raw')` (injectable,
 * because jsdom has no dependable one). Everything is bounded: the archive
 * (5 MiB), the search for the end record (the last 65 557 bytes), the number
 * of entries (100), `manifest.json` (64 KiB) and the animation (1 MiB), each
 * checked while decompressing. Encrypted entries, ZIP64 and any method but
 * store (0) and deflate (8) are refused.
 */
import { browserInflateRaw, extract, type InflateRaw, readEntries, type ZipEntry, ZipError } from './zipReader';

export type { InflateRaw } from './zipReader';

export const DOT_LOTTIE_MAX_BYTES = 5 * 1024 * 1024;
export const MANIFEST_MAX_BYTES = 64 * 1024;
export const ANIMATION_MAX_BYTES = 1024 * 1024;
const MAX_ENTRIES = 100;

/** Why an archive was refused; each reason has a message under `authoring.slides.dotLottie`. */
export const DOT_LOTTIE_REASONS = [
    'too_large',
    'not_zip',
    'zip64',
    'too_many_entries',
    'encrypted',
    'method',
    'manifest_missing',
    'manifest_too_large',
    'manifest_invalid',
    'animations',
    'animation_missing',
    'animation_too_large',
    'invalid_json',
] as const;
export type DotLottieReason = (typeof DOT_LOTTIE_REASONS)[number];

export class DotLottieError extends Error {
    constructor(public readonly reason: DotLottieReason) {
        super(`.lottie refused: ${reason}`);
        this.name = 'DotLottieError';
    }
}

export interface DotLottieDeps {
    inflateRaw: InflateRaw;
}

/** The archive's structure refusals keep their names; an entry past its limit is refused with `tooLarge`. */
function refusal(error: unknown, tooLarge: DotLottieReason): DotLottieError {
    if (error instanceof ZipError) {
        return new DotLottieError(error.reason === 'too_large' ? tooLarge : error.reason);
    }

    return error instanceof DotLottieError ? error : new DotLottieError('not_zip');
}

async function read(
    bytes: Uint8Array,
    entry: ZipEntry,
    limit: number,
    tooLarge: DotLottieReason,
    deps: DotLottieDeps,
): Promise<Uint8Array> {
    try {
        return await extract(bytes, entry, limit, deps.inflateRaw);
    } catch (error) {
        throw refusal(error, tooLarge);
    }
}

function parseJson(data: Uint8Array, reason: DotLottieReason): { text: string; value: unknown } {
    try {
        const text = new TextDecoder('utf-8', { fatal: true }).decode(data);

        return { text, value: JSON.parse(text) as unknown };
    } catch {
        throw new DotLottieError(reason);
    }
}

/**
 * The single animation of a `.lottie` archive: its id (used as the file name) and its JSON text. dotLottie 1
 * keeps it at `animations/<id>.json`, dotLottie 2 at `a/<id>.json`.
 */
export async function readDotLottie(
    bytes: ArrayBuffer,
    deps: DotLottieDeps = { inflateRaw: browserInflateRaw },
): Promise<{ name: string; json: string }> {
    if (bytes.byteLength > DOT_LOTTIE_MAX_BYTES) {
        throw new DotLottieError('too_large');
    }

    const archive = new Uint8Array(bytes);
    let entries: ZipEntry[];

    try {
        entries = readEntries(archive, MAX_ENTRIES);
    } catch (error) {
        throw refusal(error, 'too_large');
    }

    const manifestEntry = entries.find((entry) => entry.name === 'manifest.json');

    if (manifestEntry === undefined) {
        throw new DotLottieError('manifest_missing');
    }

    const manifest = parseJson(
        await read(archive, manifestEntry, MANIFEST_MAX_BYTES, 'manifest_too_large', deps),
        'manifest_invalid',
    ).value;
    const animations =
        typeof manifest === 'object' && manifest !== null
            ? (manifest as { animations?: unknown }).animations
            : undefined;

    if (!Array.isArray(animations)) {
        throw new DotLottieError('manifest_invalid');
    }

    if (animations.length !== 1) {
        throw new DotLottieError('animations');
    }

    const first = animations[0] as { id?: unknown } | null;
    const id = typeof first === 'object' && first !== null ? first.id : undefined;

    if (typeof id !== 'string' || !/^[\w.\- ]{1,120}$/u.test(id) || id.includes('..')) {
        throw new DotLottieError('manifest_invalid');
    }

    const entry = entries.find(
        (candidate) => candidate.name === `animations/${id}.json` || candidate.name === `a/${id}.json`,
    );

    if (entry === undefined) {
        throw new DotLottieError('animation_missing');
    }

    const { text } = parseJson(
        await read(archive, entry, ANIMATION_MAX_BYTES, 'animation_too_large', deps),
        'invalid_json',
    );

    return { name: id, json: text };
}
