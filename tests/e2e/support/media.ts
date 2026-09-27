import { deflateSync } from 'node:zlib';

/**
 * Synthetic media for the content studio's browser test, built in memory so
 * no binary fixture is committed: a small truecolour PNG with an alpha
 * channel and a silent MP3 the server's own inspectors accept.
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
 * An MP3 of silent MPEG-1 Layer III frames (128 kbit/s, 44.1 kHz, no
 * padding): each frame is the header FF FB 90 64 and 413 zero bytes, so 20
 * frames are 8,340 bytes. No ID3 tag.
 */
export function silentMp3(frames = 20): Buffer {
    const frame = Buffer.concat([Buffer.from([0xff, 0xfb, 0x90, 0x64]), Buffer.alloc(413)]);

    return Buffer.concat(Array.from({ length: frames }, () => frame));
}
