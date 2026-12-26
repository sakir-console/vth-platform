/**
 * SHA-256 of a picture's bytes (owner decision O-16: identical pictures are made once and shared). The
 * browser's own `crypto.subtle` does the work where it exists (it does not on a page served over plain http);
 * otherwise this file's own implementation does, so the converter never depends on it.
 */

/** The first 32 bits of the fractional parts of the cube roots of the first 64 primes. */
const K = new Uint32Array(64);
/** The first 32 bits of the fractional parts of the square roots of the first 8 primes. */
const H0 = new Uint32Array(8);

(() => {
    const primes: number[] = [];

    for (let candidate = 2; primes.length < 64; candidate++) {
        if (primes.every((prime) => candidate % prime !== 0)) {
            primes.push(candidate);
        }
    }

    const fraction = (value: number) => Math.floor((value - Math.floor(value)) * 2 ** 32);

    primes.forEach((prime, index) => {
        K[index] = fraction(Math.cbrt(prime));

        if (index < 8) {
            H0[index] = fraction(Math.sqrt(prime));
        }
    });
})();

const rotr = (value: number, bits: number) => (value >>> bits) | (value << (32 - bits));

/** SHA-256 in plain code (lower-case hex). */
export function sha256Pure(data: Uint8Array): string {
    const length = data.length;
    const padded = new Uint8Array(((length + 9 + 63) >> 6) << 6);
    padded.set(data);
    padded[length] = 0x80;
    const view = new DataView(padded.buffer);
    view.setUint32(padded.length - 8, Math.floor((length * 8) / 2 ** 32));
    view.setUint32(padded.length - 4, (length * 8) >>> 0);

    const state = Uint32Array.from(H0);
    const w = new Uint32Array(64);

    for (let block = 0; block < padded.length; block += 64) {
        for (let index = 0; index < 16; index++) {
            w[index] = view.getUint32(block + index * 4);
        }

        for (let index = 16; index < 64; index++) {
            const a = w[index - 15]!;
            const b = w[index - 2]!;
            const s0 = rotr(a, 7) ^ rotr(a, 18) ^ (a >>> 3);
            const s1 = rotr(b, 17) ^ rotr(b, 19) ^ (b >>> 10);
            w[index] = (w[index - 16]! + s0 + w[index - 7]! + s1) | 0;
        }

        let [a, b, c, d, e, f, g, h] = state as unknown as number[] as [
            number,
            number,
            number,
            number,
            number,
            number,
            number,
            number,
        ];

        for (let index = 0; index < 64; index++) {
            const s1 = rotr(e, 6) ^ rotr(e, 11) ^ rotr(e, 25);
            const choice = (e & f) ^ (~e & g);
            const first = (h + s1 + choice + K[index]! + w[index]!) | 0;
            const s0 = rotr(a, 2) ^ rotr(a, 13) ^ rotr(a, 22);
            const majority = (a & b) ^ (a & c) ^ (b & c);
            const second = (s0 + majority) | 0;

            h = g;
            g = f;
            f = e;
            e = (d + first) | 0;
            d = c;
            c = b;
            b = a;
            a = (first + second) | 0;
        }

        state[0] = (state[0]! + a) | 0;
        state[1] = (state[1]! + b) | 0;
        state[2] = (state[2]! + c) | 0;
        state[3] = (state[3]! + d) | 0;
        state[4] = (state[4]! + e) | 0;
        state[5] = (state[5]! + f) | 0;
        state[6] = (state[6]! + g) | 0;
        state[7] = (state[7]! + h) | 0;
    }

    return Array.from(state, (word) => (word >>> 0).toString(16).padStart(8, '0')).join('');
}

/** SHA-256 (lower-case hex): the browser's, when it has one. */
export async function sha256(data: Uint8Array): Promise<string> {
    const subtle = globalThis.crypto?.subtle;

    if (subtle !== undefined) {
        try {
            const digest = await subtle.digest('SHA-256', data as Uint8Array<ArrayBuffer>);

            return Array.from(new Uint8Array(digest), (byte) => byte.toString(16).padStart(2, '0')).join('');
        } catch {
            // Fall through to the plain implementation.
        }
    }

    return sha256Pure(data);
}

/** A file's bytes (jsdom's Blob has no `arrayBuffer()`, so a FileReader is the fallback). */
export async function bytesOfBlob(blob: Blob): Promise<Uint8Array> {
    if (typeof blob.arrayBuffer === 'function') {
        return new Uint8Array(await blob.arrayBuffer());
    }

    return new Promise((resolve, reject) => {
        const reader = new FileReader();
        reader.onload = () => resolve(new Uint8Array(reader.result as ArrayBuffer));
        reader.onerror = () => reject(reader.error ?? new Error('read'));
        reader.readAsArrayBuffer(blob);
    });
}

export async function hashBlob(blob: Blob): Promise<string> {
    return sha256(await bytesOfBlob(blob));
}
