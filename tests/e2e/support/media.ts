import { deflateSync } from 'node:zlib';

import type { Page } from '@playwright/test';

/**
 * Synthetic media for the content studio's browser test, built in memory so
 * no binary fixture is committed: a small truecolour PNG with an alpha
 * channel, a baseline JPEG from the browser's own encoder and a silent MP3
 * the server's own inspectors accept; and, for the refusals, files of the
 * formats the Studio does not take: a GIF, a WebP from the browser's own
 * encoder, an SVG and a PCM WAV recording.
 */

const CRC_TABLE = (() => {
    const table = new Uint32Array(256);

    for (let n = 0; n < 256; n++) {
        let c = n;

        for (let k = 0; k < 8; k++) {
            c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
        }

        table[n] = c >>> 0;
    }

    return table;
})();

function crc32(bytes: Buffer): number {
    let crc = 0xffffffff;

    for (const byte of bytes) {
        crc = CRC_TABLE[(crc ^ byte) & 0xff] ^ (crc >>> 8);
    }

    return (crc ^ 0xffffffff) >>> 0;
}

function chunk(type: string, body: Buffer): Buffer {
    const length = Buffer.alloc(4);
    length.writeUInt32BE(body.length);
    const typed = Buffer.concat([Buffer.from(type, 'ascii'), body]);
    const crc = Buffer.alloc(4);
    crc.writeUInt32BE(crc32(typed));

    return Buffer.concat([length, typed, crc]);
}

/**
 * A PNG of the given size, RGBA truecolour (colour type 6, 8 bits per
 * channel), with a simple two-colour pattern so it is visibly an image.
 */
export function pngImage(width = 64, height = 48): Buffer {
    const header = Buffer.alloc(13);
    header.writeUInt32BE(width, 0);
    header.writeUInt32BE(height, 4);
    header.writeUInt8(8, 8); // bit depth
    header.writeUInt8(6, 9); // colour type: truecolour with alpha
    header.writeUInt8(0, 10); // compression
    header.writeUInt8(0, 11); // filter
    header.writeUInt8(0, 12); // interlace

    const rows: Buffer[] = [];

    for (let y = 0; y < height; y++) {
        const row = Buffer.alloc(1 + width * 4); // filter byte 0, then RGBA pixels

        for (let x = 0; x < width; x++) {
            const band = Math.floor(x / 8) % 2 === Math.floor(y / 8) % 2;
            row.set(band ? [0x1f, 0x6f, 0xb2, 0xff] : [0xf4, 0xb4, 0x1a, 0xff], 1 + x * 4);
        }

        rows.push(row);
    }

    return Buffer.concat([
        Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]),
        chunk('IHDR', header),
        chunk('IDAT', deflateSync(Buffer.concat(rows))),
        chunk('IEND', Buffer.alloc(0)),
    ]);
}

/**
 * The same two-colour pattern as pngImage(), drawn on an opaque canvas and
 * encoded by the page's browser with `canvas.toBlob(type)`. A browser that
 * cannot encode the type answers a PNG, which the callers' signature checks
 * refuse.
 */
async function browserEncoded(
    page: Page,
    type: 'image/jpeg' | 'image/webp',
    width: number,
    height: number,
): Promise<Buffer> {
    const bytes = await page.evaluate(
        async ([w, h, mime]) => {
            const canvas = document.createElement('canvas');
            canvas.width = w;
            canvas.height = h;
            const context = canvas.getContext('2d')!;

            for (let y = 0; y < h; y += 8) {
                for (let x = 0; x < w; x += 8) {
                    context.fillStyle = Math.floor(x / 8) % 2 === Math.floor(y / 8) % 2 ? '#1f6fb2' : '#f4b41a';
                    context.fillRect(x, y, 8, 8);
                }
            }

            const blob = await new Promise<Blob | null>((done) => canvas.toBlob(done, mime, 0.92));

            return blob === null ? [] : Array.from(new Uint8Array(await blob.arrayBuffer()));
        },
        [width, height, type] as const,
    );

    return Buffer.from(bytes);
}

/**
 * A real JPEG of the given size, encoded by the page's browser (Chromium's
 * own JPEG encoder through `canvas.toBlob('image/jpeg')`): the same two-colour
 * pattern as pngImage(), on an opaque canvas. The server decodes it and
 * re-encodes it as WebP, so a file that only looked like a JPEG would fail.
 */
export async function jpegImage(page: Page, width = 64, height = 48): Promise<Buffer> {
    const bytes = await browserEncoded(page, 'image/jpeg', width, height);

    if (bytes.length < 3 || bytes[0] !== 0xff || bytes[1] !== 0xd8 || bytes[2] !== 0xff) {
        throw new Error('The browser did not encode a JPEG.');
    }

    return bytes;
}

/** A real WebP of the given size, encoded by the page's browser (`canvas.toBlob('image/webp')`). */
export async function webpImage(page: Page, width = 40, height = 30): Promise<Buffer> {
    const bytes = await browserEncoded(page, 'image/webp', width, height);

    if (bytes.toString('latin1', 0, 4) !== 'RIFF' || bytes.toString('latin1', 8, 12) !== 'WEBP') {
        throw new Error('The browser did not encode a WebP.');
    }

    return bytes;
}

/**
 * A real GIF89a of one pixel: a global table of two colours (blue, white)
 * and one 1 × 1 image whose LZW data (minimum code size 2, 3-bit codes) is
 * the clear code, colour 0 and the end code, then the trailer.
 */
export function gifImage(): Buffer {
    return Buffer.concat([
        Buffer.from('GIF89a', 'ascii'),
        Buffer.from([0x01, 0x00, 0x01, 0x00, 0x80, 0x00, 0x00]), // 1 × 1, a global table of 2 colours
        Buffer.from([0x1f, 0x6f, 0xb2, 0xff, 0xff, 0xff]),
        Buffer.from([0x2c, 0x00, 0x00, 0x00, 0x00, 0x01, 0x00, 0x01, 0x00, 0x00]), // the image descriptor
        Buffer.from([0x02, 0x02, 0x44, 0x01, 0x00]), // LZW: code size 2; one block: clear, 0, end
        Buffer.from([0x3b]),
    ]);
}

/** An SVG picture of the given size: a blue rectangle. */
export function svgImage(width = 40, height = 30): Buffer {
    return Buffer.from(
        `<svg xmlns="http://www.w3.org/2000/svg" width="${width}" height="${height}" ` +
            `viewBox="0 0 ${width} ${height}"><rect width="${width}" height="${height}" fill="#1f6fb2"/></svg>`,
        'utf8',
    );
}

/** A RIFF/WAVE recording of silence: 16-bit mono PCM at 8 kHz, `milliseconds` long. */
export function wavAudio(milliseconds = 500): Buffer {
    const rate = 8000;
    const data = Buffer.alloc(Math.round((rate * milliseconds) / 1000) * 2);
    const header = Buffer.alloc(44);
    header.write('RIFF', 0, 'ascii');
    header.writeUInt32LE(36 + data.length, 4);
    header.write('WAVE', 8, 'ascii');
    header.write('fmt ', 12, 'ascii');
    header.writeUInt32LE(16, 16); // the fmt chunk's size
    header.writeUInt16LE(1, 20); // PCM
    header.writeUInt16LE(1, 22); // mono
    header.writeUInt32LE(rate, 24);
    header.writeUInt32LE(rate * 2, 28); // bytes a second
    header.writeUInt16LE(2, 32); // block align
    header.writeUInt16LE(16, 34); // bits a sample
    header.write('data', 36, 'ascii');
    header.writeUInt32LE(data.length, 40);

    return Buffer.concat([header, data]);
}

/**
 * An MP3 of silent MPEG-1 Layer III frames (128 kbit/s, 44.1 kHz, no
 * padding): each frame is the header FF FB 90 64 and 413 zero bytes, so 20
 * frames are 8,340 bytes. No ID3 tag.
 */
export function silentMp3(frames = 20): Buffer {
    const frame = Buffer.concat([Buffer.from([0xff, 0xfb, 0x90, 0x64]), Buffer.alloc(413)]);

    return Buffer.concat(Array.from({ length: frames }, () => frame));
}
