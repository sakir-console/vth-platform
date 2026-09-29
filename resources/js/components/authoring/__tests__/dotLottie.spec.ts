import { describe, expect, it } from 'vitest';

import { ANIMATION_MAX_BYTES, DotLottieError, readDotLottie } from '@/components/authoring/slides/dotLottie';

import { dotLottie, fakeInflateRaw, LOTTIE_TEXT, zip } from './zipFixtures';

async function refusal(bytes: ArrayBuffer, deps = fakeInflateRaw()): Promise<string> {
    try {
        await readDotLottie(bytes, { inflateRaw: deps.inflateRaw });
    } catch (error) {
        expect(error).toBeInstanceOf(DotLottieError);

        return (error as DotLottieError).reason;
    }

    throw new Error('not refused');
}

describe('readDotLottie (§5.10)', () => {
    it('extracts the single animation of a stored archive (dotLottie 1)', async () => {
        const inflate = fakeInflateRaw();

        await expect(readDotLottie(await dotLottie('counting'), { inflateRaw: inflate.inflateRaw })).resolves.toEqual({
            name: 'counting',
            json: LOTTIE_TEXT,
        });
        expect(inflate.emitted()).toBe(0);
    });

    it('inflates a deflated archive through the injected inflateRaw, and reads dotLottie 2 paths', async () => {
        const inflate = fakeInflateRaw();
        const archive = await zip([
            { name: 'manifest.json', data: JSON.stringify({ animations: [{ id: 'apples' }] }), method: 8 },
            { name: 'a/apples.json', data: LOTTIE_TEXT, method: 8 },
            { name: 'i/unused.png', data: 'x' },
        ]);

        await expect(readDotLottie(archive, { inflateRaw: inflate.inflateRaw })).resolves.toEqual({
            name: 'apples',
            json: LOTTIE_TEXT,
        });
        expect(inflate.emitted()).toBeGreaterThan(0);
    });

    it('refuses several animations, or none', async () => {
        const several = await zip([
            { name: 'manifest.json', data: JSON.stringify({ animations: [{ id: 'a' }, { id: 'b' }] }) },
            { name: 'animations/a.json', data: LOTTIE_TEXT },
            { name: 'animations/b.json', data: LOTTIE_TEXT },
        ]);
        const none = await zip([{ name: 'manifest.json', data: JSON.stringify({ animations: [] }) }]);

        expect(await refusal(several)).toBe('animations');
        expect(await refusal(none)).toBe('animations');
    });

    it('refuses encrypted entries, ZIP64, other methods and archives that are not ZIPs', async () => {
        const encrypted = await zip([
            { name: 'manifest.json', data: JSON.stringify({ animations: [{ id: 'a' }] }), flags: 1 },
            { name: 'animations/a.json', data: LOTTIE_TEXT },
        ]);
        const zip64 = await zip([
            { name: 'manifest.json', data: JSON.stringify({ animations: [{ id: 'a' }] }), zip64: true },
        ]);
        const bzip = await zip([
            { name: 'manifest.json', data: JSON.stringify({ animations: [{ id: 'a' }] }), method: 12 },
        ]);

        expect(await refusal(encrypted)).toBe('encrypted');
        expect(await refusal(zip64)).toBe('zip64');
        expect(await refusal(bzip)).toBe('method');
        expect(await refusal(new TextEncoder().encode(LOTTIE_TEXT).buffer as ArrayBuffer)).toBe('not_zip');
    });

    it('refuses more than 100 entries and archives over 5 MiB', async () => {
        const entries = Array.from({ length: 101 }, (_, index) => ({ name: `f${index}.txt`, data: 'x' }));

        expect(await refusal(await zip(entries))).toBe('too_many_entries');
        expect(await refusal(new ArrayBuffer(5 * 1024 * 1024 + 1))).toBe('too_large');
    });

    it('stops decompressing a manifest.json over 64 KiB', async () => {
        const inflate = fakeInflateRaw();
        const manifest = JSON.stringify({ animations: [{ id: 'a' }], padding: 'x'.repeat(200 * 1024) });
        const archive = await zip([
            { name: 'manifest.json', data: manifest, method: 8 },
            { name: 'animations/a.json', data: LOTTIE_TEXT },
        ]);

        expect(await refusal(archive, inflate)).toBe('manifest_too_large');
        // Two 64 KiB chunks were read, not the whole 200 KiB manifest.
        expect(inflate.emitted()).toBeLessThan(200 * 1024);
        expect(inflate.cancelled()).toBe(true);
    });

    it('stops decompressing an animation of 1 MiB + 1 byte, and accepts exactly 1 MiB', async () => {
        const inflate = fakeInflateRaw();
        const big = ' '.repeat(ANIMATION_MAX_BYTES - 2);
        const exact = `{}${big}`;

        expect(await refusal(await dotLottie('big', `${exact} `, 8), inflate)).toBe('animation_too_large');
        expect(inflate.cancelled()).toBe(true);
        expect(await refusal(await dotLottie('big', `${exact} `, 0))).toBe('animation_too_large');
        await expect(readDotLottie(await dotLottie('fits', exact, 8), fakeInflateRaw())).resolves.toMatchObject({
            name: 'fits',
        });
    });

    it('refuses a missing manifest or animation, and an animation that is not JSON', async () => {
        expect(await refusal(await zip([{ name: 'animations/a.json', data: LOTTIE_TEXT }]))).toBe('manifest_missing');
        expect(
            await refusal(await zip([{ name: 'manifest.json', data: JSON.stringify({ animations: [{ id: 'a' }] }) }])),
        ).toBe('animation_missing');
        expect(await refusal(await dotLottie('a', '{not json'))).toBe('invalid_json');
        expect(await refusal(await zip([{ name: 'manifest.json', data: '{' }]))).toBe('manifest_invalid');
        expect(await refusal(await dotLottie('../escape'))).toBe('manifest_invalid');
    });
});
