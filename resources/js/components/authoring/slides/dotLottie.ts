/**
 * Opens a `.lottie` archive in the author's browser (D-189, §5.10), so the
 * server never parses a ZIP: it finds the archive's single animation and
 * returns its JSON, which the Studio then uploads as `<name>.json` for the
 * server's Lottie validator to decide on. No package is used: the ZIP
 * structures are read here, and deflated entries are inflated by the
 * browser's own `DecompressionStream('deflate-raw')` (injectable, because
 * jsdom has no dependable one). Everything is bounded: the archive
 * (5 MiB), the search for the end record (the last 65 557 bytes), the number
 * of entries (100), `manifest.json` (64 KiB) and the animation (1 MiB), each
 * checked while decompressing. Encrypted entries, ZIP64 and any method but
 * store (0) and deflate (8) are refused.
 */

export const DOT_LOTTIE_MAX_BYTES = 5 * 1024 * 1024;
export const MANIFEST_MAX_BYTES = 64 * 1024;
export const ANIMATION_MAX_BYTES = 1024 * 1024;
const MAX_ENTRIES = 100;
/** The end-of-central-directory record (22 bytes) plus the longest possible archive comment. */
const EOCD_SEARCH = 22 + 65_535;

const SIG_EOCD = 0x06054b50;
const SIG_ZIP64_LOCATOR = 0x07064b50;
const SIG_CENTRAL = 0x02014b50;
const SIG_LOCAL = 0x04034b50;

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

export type InflateRaw = (input: ReadableStream<Uint8Array>) => ReadableStream<Uint8Array>;

export interface DotLottieDeps {
    inflateRaw: InflateRaw;
}

const browserInflateRaw: InflateRaw = (input) =>
    input.pipeThrough(
        new DecompressionStream('deflate-raw') as unknown as ReadableWritablePair<Uint8Array, Uint8Array>,
    );

interface Entry {
    name: string;
    flags: number;
    method: number;
    compressedSize: number;
    uncompressedSize: number;
    localOffset: number;
}

function findEndRecord(view: DataView): number {
    const lowest = Math.max(0, view.byteLength - EOCD_SEARCH);

    for (let offset = view.byteLength - 22; offset >= lowest; offset--) {
        if (view.getUint32(offset, true) === SIG_EOCD) {
            return offset;
        }
    }

    throw new DotLottieError('not_zip');
}

function readEntries(bytes: Uint8Array): Entry[] {
    const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength);

    if (view.byteLength < 22) {
        throw new DotLottieError('not_zip');
    }

    const end = findEndRecord(view);

    if (end >= 20 && view.getUint32(end - 20, true) === SIG_ZIP64_LOCATOR) {
        throw new DotLottieError('zip64');
    }

    const count = view.getUint16(end + 10, true);
    const size = view.getUint32(end + 12, true);
    const start = view.getUint32(end + 16, true);

    if (count === 0xffff || size === 0xffffffff || start === 0xffffffff) {
        throw new DotLottieError('zip64');
    }

    if (count > MAX_ENTRIES) {
        throw new DotLottieError('too_many_entries');
    }

    if (start + size > end) {
        throw new DotLottieError('not_zip');
    }

    const decoder = new TextDecoder();
    const entries: Entry[] = [];
    let offset = start;

    for (let index = 0; index < count; index++) {
        if (offset + 46 > end || view.getUint32(offset, true) !== SIG_CENTRAL) {
            throw new DotLottieError('not_zip');
        }

        const nameLength = view.getUint16(offset + 28, true);
        const extraLength = view.getUint16(offset + 30, true);
        const commentLength = view.getUint16(offset + 32, true);
        const entry: Entry = {
            flags: view.getUint16(offset + 8, true),
            method: view.getUint16(offset + 10, true),
            compressedSize: view.getUint32(offset + 20, true),
            uncompressedSize: view.getUint32(offset + 24, true),
            localOffset: view.getUint32(offset + 42, true),
            name: decoder.decode(bytes.subarray(offset + 46, offset + 46 + nameLength)),
        };

        if (
            entry.compressedSize === 0xffffffff ||
            entry.uncompressedSize === 0xffffffff ||
            entry.localOffset === 0xffffffff ||
            hasZip64Extra(view, offset + 46 + nameLength, extraLength)
        ) {
            throw new DotLottieError('zip64');
        }

        entries.push(entry);
        offset += 46 + nameLength + extraLength + commentLength;
    }

    return entries;
}

function hasZip64Extra(view: DataView, start: number, length: number): boolean {
    let offset = start;

    while (offset + 4 <= start + length) {
        if (view.getUint16(offset, true) === 0x0001) {
            return true;
        }

        offset += 4 + view.getUint16(offset + 2, true);
    }

    return false;
}

function streamOf(data: Uint8Array): ReadableStream<Uint8Array> {
    return new ReadableStream<Uint8Array>({
        start(controller) {
            controller.enqueue(data);
            controller.close();
        },
    });
}

/** Reads an entry's bytes, stopping (and refusing with `reason`) as soon as they pass `limit`. */
async function extract(
    bytes: Uint8Array,
    entry: Entry,
    limit: number,
    reason: DotLottieReason,
    deps: DotLottieDeps,
): Promise<Uint8Array> {
    if (entry.flags & 0x0001) {
        throw new DotLottieError('encrypted');
    }

    if (entry.method !== 0 && entry.method !== 8) {
        throw new DotLottieError('method');
    }

    const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength);

    if (entry.localOffset + 30 > bytes.byteLength || view.getUint32(entry.localOffset, true) !== SIG_LOCAL) {
        throw new DotLottieError('not_zip');
    }

    const dataStart =
        entry.localOffset +
        30 +
        view.getUint16(entry.localOffset + 26, true) +
        view.getUint16(entry.localOffset + 28, true);

    if (dataStart + entry.compressedSize > bytes.byteLength) {
        throw new DotLottieError('not_zip');
    }

    const data = bytes.subarray(dataStart, dataStart + entry.compressedSize);

    if (entry.method === 0) {
        if (data.byteLength > limit) {
            throw new DotLottieError(reason);
        }

        return data;
    }

    const reader = deps.inflateRaw(streamOf(data)).getReader();
    const chunks: Uint8Array[] = [];
    let total = 0;

    try {
        for (;;) {
            const { done, value } = await reader.read();

            if (done) {
                break;
            }

            total += value.byteLength;

            if (total > limit) {
                void reader.cancel().catch(() => undefined);
                throw new DotLottieError(reason);
            }

            chunks.push(value);
        }
    } catch (error) {
        throw error instanceof DotLottieError ? error : new DotLottieError('not_zip');
    }

    const out = new Uint8Array(total);
    let offset = 0;

    for (const chunk of chunks) {
        out.set(chunk, offset);
        offset += chunk.byteLength;
    }

    return out;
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
    const entries = readEntries(archive);
    const manifestEntry = entries.find((entry) => entry.name === 'manifest.json');

    if (manifestEntry === undefined) {
        throw new DotLottieError('manifest_missing');
    }

    const manifest = parseJson(
        await extract(archive, manifestEntry, MANIFEST_MAX_BYTES, 'manifest_too_large', deps),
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
        await extract(archive, entry, ANIMATION_MAX_BYTES, 'animation_too_large', deps),
        'invalid_json',
    );

    return { name: id, json: text };
}
