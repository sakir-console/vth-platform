/**
 * Small ZIP archives built in memory for the `.lottie` tests, with enough
 * control to produce the refusals: stored or deflated entries, the encrypted
 * flag, another method, a ZIP64 marker and many entries.
 */
import type { InflateRaw } from '@/components/authoring/slides/dotLottie';

export interface ZipEntry {
    name: string;
    data: Uint8Array | string;
    /** 0 store (default), 8 deflate, or anything else as written. */
    method?: number;
    flags?: number;
    /** Writes 0xFFFFFFFF sizes, as a ZIP64 archive does. */
    zip64?: boolean;
}

const encoder = new TextEncoder();

function streamOf(data: Uint8Array): ReadableStream<Uint8Array> {
    return new ReadableStream<Uint8Array>({
        start(controller) {
            controller.enqueue(data);
            controller.close();
        },
    });
}

async function collect(stream: ReadableStream<Uint8Array>): Promise<Uint8Array> {
    return new Uint8Array(await new Response(stream).arrayBuffer());
}

/** Raw deflate through the runtime's CompressionStream (Node's, under jsdom). */
async function deflateRaw(data: Uint8Array): Promise<Uint8Array> {
    return collect(
        streamOf(data).pipeThrough(
            new CompressionStream('deflate-raw') as unknown as ReadableWritablePair<Uint8Array, Uint8Array>,
        ),
    );
}

function crc32(data: Uint8Array): number {
    let crc = 0xffffffff;

    for (const byte of data) {
        crc ^= byte;

        for (let bit = 0; bit < 8; bit++) {
            crc = crc & 1 ? (crc >>> 1) ^ 0xedb88320 : crc >>> 1;
        }
    }

    return (crc ^ 0xffffffff) >>> 0;
}

export async function zip(entries: ZipEntry[]): Promise<ArrayBuffer> {
    const locals: Uint8Array[] = [];
    const centrals: Uint8Array[] = [];
    let offset = 0;

    for (const entry of entries) {
        const raw = typeof entry.data === 'string' ? encoder.encode(entry.data) : entry.data;
        const method = entry.method ?? 0;
        const body = method === 8 ? await deflateRaw(raw) : raw;
        const name = encoder.encode(entry.name);
        const crc = crc32(raw);
        const size = (value: number) => (entry.zip64 ? 0xffffffff : value);

        const local = new Uint8Array(30 + name.length + body.length);
        const lv = new DataView(local.buffer);
        lv.setUint32(0, 0x04034b50, true);
        lv.setUint16(4, 20, true);
        lv.setUint16(6, entry.flags ?? 0, true);
        lv.setUint16(8, method, true);
        lv.setUint32(14, crc, true);
        lv.setUint32(18, size(body.length), true);
        lv.setUint32(22, size(raw.length), true);
        lv.setUint16(26, name.length, true);
        local.set(name, 30);
        local.set(body, 30 + name.length);

        const central = new Uint8Array(46 + name.length);
        const cv = new DataView(central.buffer);
        cv.setUint32(0, 0x02014b50, true);
        cv.setUint16(4, 20, true);
        cv.setUint16(6, 20, true);
        cv.setUint16(8, entry.flags ?? 0, true);
        cv.setUint16(10, method, true);
        cv.setUint32(16, crc, true);
        cv.setUint32(20, size(body.length), true);
        cv.setUint32(24, size(raw.length), true);
        cv.setUint16(28, name.length, true);
        cv.setUint32(42, offset, true);
        central.set(name, 46);

        locals.push(local);
        centrals.push(central);
        offset += local.length;
    }

    const centralSize = centrals.reduce((sum, part) => sum + part.length, 0);
    const end = new Uint8Array(22);
    const ev = new DataView(end.buffer);
    ev.setUint32(0, 0x06054b50, true);
    ev.setUint16(8, entries.length, true);
    ev.setUint16(10, entries.length, true);
    ev.setUint32(12, centralSize, true);
    ev.setUint32(16, offset, true);

    const parts = [...locals, ...centrals, end];
    const out = new Uint8Array(parts.reduce((sum, part) => sum + part.length, 0));
    let position = 0;

    for (const part of parts) {
        out.set(part, position);
        position += part.length;
    }

    return out.buffer;
}

export const LOTTIE_TEXT = JSON.stringify({ v: '5.7.0', fr: 30, ip: 0, op: 60, w: 200, h: 200, layers: [{ ty: 4 }] });

/** A dotLottie 1 archive with one animation. */
export function dotLottie(id = 'counting', json = LOTTIE_TEXT, method = 0): Promise<ArrayBuffer> {
    return zip([
        { name: 'manifest.json', data: JSON.stringify({ version: '1', animations: [{ id }] }), method },
        { name: `animations/${id}.json`, data: json, method },
    ]);
}

/**
 * A raw inflate (the runtime's, collected at once) as the injected `inflateRaw`, emitting 64 KiB chunks so a reader can stop part of the way.
 * `emitted` counts the bytes handed out before the reader stopped.
 */
export function fakeInflateRaw(): { inflateRaw: InflateRaw; emitted: () => number; cancelled: () => boolean } {
    let emitted = 0;
    let cancelled = false;

    const inflateRaw: InflateRaw = (input) => {
        let chunks: Uint8Array[] | null = null;

        return new ReadableStream<Uint8Array>({
            async pull(controller) {
                if (chunks === null) {
                    const parts: Uint8Array[] = [];
                    const reader = input.getReader();

                    for (;;) {
                        const { done, value } = await reader.read();

                        if (done) {
                            break;
                        }

                        parts.push(value);
                    }

                    const all = new Uint8Array(parts.reduce((sum, part) => sum + part.length, 0));
                    let at = 0;

                    for (const part of parts) {
                        all.set(part, at);
                        at += part.length;
                    }

                    const inflated = await collect(
                        streamOf(all).pipeThrough(
                            new DecompressionStream('deflate-raw') as unknown as ReadableWritablePair<
                                Uint8Array,
                                Uint8Array
                            >,
                        ),
                    );
                    chunks = [];

                    for (let start = 0; start < inflated.length; start += 65536) {
                        chunks.push(inflated.subarray(start, start + 65536));
                    }
                }

                const next = chunks.shift();

                if (next === undefined) {
                    controller.close();
                } else {
                    emitted += next.length;
                    controller.enqueue(next);
                }
            },
            cancel() {
                cancelled = true;
            },
        });
    };

    return { inflateRaw, emitted: () => emitted, cancelled: () => cancelled };
}
