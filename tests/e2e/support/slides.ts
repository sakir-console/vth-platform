import { deflateRawSync, inflateRawSync } from 'node:zlib';

/**
 * Synthetic slide media for the Phase 4 browser flow (D-175), built in memory
 * so no binary fixture is committed: a Lottie animation the server's
 * validator accepts (or refuses for its expression), a `.lottie` archive
 * around it (its entries stored, or deflated as real archives usually are),
 * a deflated copy of any ZIP package (such as the PowerPoint fixture), and a
 * small hand-written PDF whose pages the Studio turns into pictures in the
 * browser.
 */

export interface LottieOptions {
    /** Frames at 30 fps; the default 60 frames last 2 seconds. */
    frames?: number;
    /** Adds an expression string (key `x`), which the validator refuses with `expressions`. */
    expression?: boolean;
}

const still = (value: unknown) => ({ a: 0, k: value });

/**
 * A 200 × 200 composition at 30 fps with one shape layer: a filled circle
 * that moves from left to right. No expressions (unless asked for), effects,
 * assets, text, fonts or external references; nothing flashes.
 */
export function lottieJson(options: LottieOptions = {}): string {
    const frames = options.frames ?? 60;
    const position = {
        a: 1,
        k: [
            { t: 0, s: [50, 100, 0], i: { x: [0.5], y: [1] }, o: { x: [0.5], y: [0] } },
            { t: frames, s: [150, 100, 0] },
        ],
        ...(options.expression ? { x: 'var $bm_rt = time * 10; $bm_rt = [$bm_rt, 100];' } : {}),
    };

    return JSON.stringify({
        v: '5.7.4',
        fr: 30,
        ip: 0,
        op: frames,
        w: 200,
        h: 200,
        nm: 'VTH moving circle',
        ddd: 0,
        assets: [],
        layers: [
            {
                ddd: 0,
                ind: 1,
                ty: 4,
                nm: 'circle',
                sr: 1,
                ks: {
                    o: still(100),
                    r: still(0),
                    p: position,
                    a: still([0, 0, 0]),
                    s: still([100, 100, 100]),
                },
                ao: 0,
                shapes: [
                    {
                        ty: 'gr',
                        nm: 'group',
                        it: [
                            { ty: 'el', nm: 'ellipse', p: still([0, 0]), s: still([60, 60]) },
                            { ty: 'fl', nm: 'fill', c: still([0.12, 0.44, 0.7, 1]), o: still(100), r: 1 },
                            {
                                ty: 'tr',
                                p: still([0, 0]),
                                a: still([0, 0]),
                                s: still([100, 100]),
                                r: still(0),
                                o: still(100),
                            },
                        ],
                    },
                ],
                ip: 0,
                op: frames,
                st: 0,
                bm: 0,
            },
        ],
        markers: [],
    });
}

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
        crc = CRC_TABLE[(crc ^ byte) & 0xff]! ^ (crc >>> 8);
    }

    return (crc ^ 0xffffffff) >>> 0;
}

export interface ZipFile {
    name: string;
    data: Buffer;
}

/** ZIP compression methods: 0 stores an entry as it is, 8 deflates it. */
export type ZipMethod = 0 | 8;

/**
 * A ZIP archive with a correct central directory, every entry stored (method 0) or deflated (method 8, raw
 * DEFLATE from node:zlib), with its sizes and CRC-32 in the local header (no data descriptor).
 */
function zipArchive(entries: ZipFile[], method: ZipMethod): Buffer {
    const locals: Buffer[] = [];
    const centrals: Buffer[] = [];
    let offset = 0;

    for (const entry of entries) {
        const name = Buffer.from(entry.name, 'utf8');
        const crc = crc32(entry.data);
        const body = method === 8 ? deflateRawSync(entry.data, { level: 9 }) : entry.data;
        const local = Buffer.alloc(30);
        local.writeUInt32LE(0x04034b50, 0);
        local.writeUInt16LE(20, 4); // version needed
        local.writeUInt16LE(0x0800, 6); // UTF-8 names
        local.writeUInt16LE(method, 8);
        local.writeUInt16LE(0, 10); // time
        local.writeUInt16LE(0x21, 12); // date: 1980-01-01
        local.writeUInt32LE(crc, 14);
        local.writeUInt32LE(body.length, 18);
        local.writeUInt32LE(entry.data.length, 22);
        local.writeUInt16LE(name.length, 26);
        local.writeUInt16LE(0, 28);
        locals.push(local, name, body);

        const central = Buffer.alloc(46);
        central.writeUInt32LE(0x02014b50, 0);
        central.writeUInt16LE(20, 4); // version made by
        central.writeUInt16LE(20, 6); // version needed
        central.writeUInt16LE(0x0800, 8);
        central.writeUInt16LE(method, 10);
        central.writeUInt16LE(0, 12);
        central.writeUInt16LE(0x21, 14);
        central.writeUInt32LE(crc, 16);
        central.writeUInt32LE(body.length, 20);
        central.writeUInt32LE(entry.data.length, 24);
        central.writeUInt16LE(name.length, 28);
        central.writeUInt16LE(0, 30); // extra
        central.writeUInt16LE(0, 32); // comment
        central.writeUInt16LE(0, 34); // disk
        central.writeUInt16LE(0, 36); // internal attributes
        central.writeUInt32LE(0, 38); // external attributes
        central.writeUInt32LE(offset, 42);
        centrals.push(central, name);

        offset += local.length + name.length + body.length;
    }

    const directory = Buffer.concat(centrals);
    const end = Buffer.alloc(22);
    end.writeUInt32LE(0x06054b50, 0);
    end.writeUInt16LE(0, 4);
    end.writeUInt16LE(0, 6);
    end.writeUInt16LE(entries.length, 8);
    end.writeUInt16LE(entries.length, 10);
    end.writeUInt32LE(directory.length, 12);
    end.writeUInt32LE(offset, 16);
    end.writeUInt16LE(0, 20);

    return Buffer.concat([...locals, directory, end]);
}

/**
 * The entries of a ZIP archive (no ZIP64, no encryption), read through its central directory: each one's name,
 * compression method and uncompressed bytes (a deflated entry is inflated with node:zlib and its size checked).
 */
export function zipEntries(archive: Buffer): (ZipFile & { method: number })[] {
    let end = archive.length - 22;

    while (end >= 0 && archive.readUInt32LE(end) !== 0x06054b50) {
        end--;
    }

    if (end < 0) {
        throw new Error('Not a ZIP archive: no end of central directory record.');
    }

    const count = archive.readUInt16LE(end + 10);
    let offset = archive.readUInt32LE(end + 16);
    const entries: (ZipFile & { method: number })[] = [];

    for (let index = 0; index < count; index++) {
        if (archive.readUInt32LE(offset) !== 0x02014b50) {
            throw new Error('Not a ZIP archive: a central directory entry is missing.');
        }

        const method = archive.readUInt16LE(offset + 10);
        const compressed = archive.readUInt32LE(offset + 20);
        const size = archive.readUInt32LE(offset + 24);
        const nameLength = archive.readUInt16LE(offset + 28);
        const local = archive.readUInt32LE(offset + 42);
        const name = archive.toString('utf8', offset + 46, offset + 46 + nameLength);
        const start = local + 30 + archive.readUInt16LE(local + 26) + archive.readUInt16LE(local + 28);
        const body = archive.subarray(start, start + compressed);
        const data = method === 8 ? inflateRawSync(body) : method === 0 ? Buffer.from(body) : null;

        if (data === null || data.length !== size) {
            throw new Error(`Cannot read ZIP entry ${name} (method ${method}).`);
        }

        entries.push({ name, method, data });
        offset += 46 + nameLength + archive.readUInt16LE(offset + 30) + archive.readUInt16LE(offset + 32);
    }

    return entries;
}

/**
 * The same package with every entry deflated (method 8), in the same order and with the same contents, as an
 * archiver such as PowerPoint writes it: the browser must inflate each part it reads.
 */
export function deflatedCopy(archive: Buffer): Buffer {
    return zipArchive(
        zipEntries(archive).map(({ name, data }) => ({ name, data })),
        8,
    );
}

/**
 * A dotLottie 1 archive: `manifest.json` naming one animation, and `animations/<id>.json`, both stored (method 0)
 * or both deflated (method 8, as real `.lottie` files usually are).
 */
export function dotLottie(json: string, id = 'circle', method: ZipMethod = 0): Buffer {
    const manifest = JSON.stringify({
        version: '1.0',
        generator: 'vth-e2e',
        author: 'VTH',
        animations: [{ id, speed: 1, loop: false, autoplay: false }],
    });

    return zipArchive(
        [
            { name: 'manifest.json', data: Buffer.from(manifest, 'utf8') },
            { name: `animations/${id}.json`, data: Buffer.from(json, 'utf8') },
        ],
        method,
    );
}

/**
 * A hand-written PDF 1.4 of the given number of landscape pages (400 × 300
 * points), each with a filled rectangle and the Helvetica text "Test page N",
 * and a correct cross-reference table.
 */
export function pdfDocument(pages: number): Buffer {
    const objects: string[] = [];
    const pageIds: number[] = [];
    // 1 catalog, 2 page tree, 3 font; then a page and its content stream per page.
    objects[1] = '<< /Type /Catalog /Pages 2 0 R >>';
    objects[3] = '<< /Type /Font /Subtype /Type1 /BaseFont /Helvetica /Encoding /WinAnsiEncoding >>';

    for (let n = 1; n <= pages; n++) {
        const pageId = 2 + n * 2;
        const contentId = pageId + 1;
        const stream = [
            '0.12 0.44 0.70 rg',
            '40 40 320 110 re f',
            'BT /F1 28 Tf 0 0 0 rg 60 210 Td (Test page ' + n + ') Tj ET',
        ].join('\n');
        objects[pageId] =
            `<< /Type /Page /Parent 2 0 R /MediaBox [0 0 400 300] /Resources << /Font << /F1 3 0 R >> >> /Contents ${contentId} 0 R >>`;
        objects[contentId] = `<< /Length ${Buffer.byteLength(stream, 'latin1')} >>\nstream\n${stream}\nendstream`;
        pageIds.push(pageId);
    }

    objects[2] = `<< /Type /Pages /Kids [${pageIds.map((id) => `${id} 0 R`).join(' ')}] /Count ${pages} >>`;

    let body = '%PDF-1.4\n%\xe2\xe3\xcf\xd3\n';
    const offsets: number[] = [];

    for (let id = 1; id < objects.length; id++) {
        offsets[id] = Buffer.byteLength(body, 'latin1');
        body += `${id} 0 obj\n${objects[id]}\nendobj\n`;
    }

    const xref = Buffer.byteLength(body, 'latin1');
    body += `xref\n0 ${objects.length}\n0000000000 65535 f \n`;

    for (let id = 1; id < objects.length; id++) {
        body += `${String(offsets[id]).padStart(10, '0')} 00000 n \n`;
    }

    body += `trailer\n<< /Size ${objects.length} /Root 1 0 R >>\nstartxref\n${xref}\n%%EOF\n`;

    return Buffer.from(body, 'latin1');
}
