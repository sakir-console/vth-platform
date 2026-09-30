/**
 * A small, bounded ZIP reader for archives opened in the author's browser
 * (`.lottie`, §5.10, and the text parts of a `.pptx`, O-10). No package is
 * used: the ZIP structures are read here, and deflated entries are inflated
 * by the browser's own `DecompressionStream('deflate-raw')` (injectable,
 * because jsdom has no dependable one). The caller bounds the number of
 * entries and each entry's decompressed size, checked while decompressing.
 * Encrypted entries, ZIP64 and any method but store (0) and deflate (8) are
 * refused.
 */

/** The end-of-central-directory record (22 bytes) plus the longest possible archive comment. */
const EOCD_SEARCH = 22 + 65_535;

const SIG_EOCD = 0x06054b50;
const SIG_ZIP64_LOCATOR = 0x07064b50;
const SIG_CENTRAL = 0x02014b50;
const SIG_LOCAL = 0x04034b50;

export type ZipReason = 'not_zip' | 'zip64' | 'too_many_entries' | 'encrypted' | 'method' | 'too_large';

/** Why an archive or one of its entries was refused. */
export class ZipError extends Error {
    constructor(public readonly reason: ZipReason) {
        super(`ZIP refused: ${reason}`);
        this.name = 'ZipError';
    }
}

export type InflateRaw = (input: ReadableStream<Uint8Array>) => ReadableStream<Uint8Array>;

export const browserInflateRaw: InflateRaw = (input) =>
    input.pipeThrough(
        new DecompressionStream('deflate-raw') as unknown as ReadableWritablePair<Uint8Array, Uint8Array>,
    );

export interface ZipEntry {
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

    throw new ZipError('not_zip');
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

/** The central directory: at most `maxEntries` entries, never ZIP64. */
export function readEntries(bytes: Uint8Array, maxEntries: number): ZipEntry[] {
    const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength);

    if (view.byteLength < 22) {
        throw new ZipError('not_zip');
    }

    const end = findEndRecord(view);

    if (end >= 20 && view.getUint32(end - 20, true) === SIG_ZIP64_LOCATOR) {
        throw new ZipError('zip64');
    }

    const count = view.getUint16(end + 10, true);
    const size = view.getUint32(end + 12, true);
    const start = view.getUint32(end + 16, true);

    if (count === 0xffff || size === 0xffffffff || start === 0xffffffff) {
        throw new ZipError('zip64');
    }

    if (count > maxEntries) {
        throw new ZipError('too_many_entries');
    }

    if (start + size > end) {
        throw new ZipError('not_zip');
    }

    const decoder = new TextDecoder();
    const entries: ZipEntry[] = [];
    let offset = start;

    for (let index = 0; index < count; index++) {
        if (offset + 46 > end || view.getUint32(offset, true) !== SIG_CENTRAL) {
            throw new ZipError('not_zip');
        }

        const nameLength = view.getUint16(offset + 28, true);
        const extraLength = view.getUint16(offset + 30, true);
        const commentLength = view.getUint16(offset + 32, true);
        const entry: ZipEntry = {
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
            throw new ZipError('zip64');
        }

        entries.push(entry);
        offset += 46 + nameLength + extraLength + commentLength;
    }

    return entries;
}

function streamOf(data: Uint8Array): ReadableStream<Uint8Array> {
    return new ReadableStream<Uint8Array>({
        start(controller) {
            controller.enqueue(data);
            controller.close();
        },
    });
}

/** Reads an entry's bytes, stopping (and refusing with `too_large`) as soon as they pass `limit`. */
export async function extract(
    bytes: Uint8Array,
    entry: ZipEntry,
    limit: number,
    inflateRaw: InflateRaw,
): Promise<Uint8Array> {
    if (entry.flags & 0x0001) {
        throw new ZipError('encrypted');
    }

    if (entry.method !== 0 && entry.method !== 8) {
        throw new ZipError('method');
    }

    const view = new DataView(bytes.buffer, bytes.byteOffset, bytes.byteLength);

    if (entry.localOffset + 30 > bytes.byteLength || view.getUint32(entry.localOffset, true) !== SIG_LOCAL) {
        throw new ZipError('not_zip');
    }

    const dataStart =
        entry.localOffset +
        30 +
        view.getUint16(entry.localOffset + 26, true) +
        view.getUint16(entry.localOffset + 28, true);

    if (dataStart + entry.compressedSize > bytes.byteLength) {
        throw new ZipError('not_zip');
    }

    const data = bytes.subarray(dataStart, dataStart + entry.compressedSize);

    if (entry.method === 0) {
        if (data.byteLength > limit) {
            throw new ZipError('too_large');
        }

        return data;
    }

    const reader = inflateRaw(streamOf(data)).getReader();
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
                throw new ZipError('too_large');
            }

            chunks.push(value);
        }
    } catch (error) {
        throw error instanceof ZipError ? error : new ZipError('not_zip');
    }

    const out = new Uint8Array(total);
    let offset = 0;

    for (const chunk of chunks) {
        out.set(chunk, offset);
        offset += chunk.byteLength;
    }

    return out;
}
