import { describe, expect, it, vi } from 'vitest';

import { SceneConvertError, uploadSceneImages } from '@/components/authoring/slides/scene/upload';
import type { SceneImageDraft } from '@/components/slides/scene/types';

/** The bytes of a test picture: its id, unless it is given. Hashing them by hand keeps the timing in the test. */
const bytes = new WeakMap<Blob, string>();

const image = (id: string, content = id): SceneImageDraft => {
    const blob = new Blob([content], { type: 'image/png' });
    bytes.set(blob, content);

    return { id, blob, mime: 'image/png', width: 10, height: 10 };
};

/** SHA-256 stand-in: the content of the picture, at once (the real one takes the browser’s own time). */
const hash = async (blob: Blob): Promise<string> => bytes.get(blob)!;

/** An upload function whose calls are held until the test lets them go, so concurrency can be seen. */
function heldUpload() {
    const started: string[] = [];
    const signals: (AbortSignal | undefined)[] = [];
    const finish = new Map<string, (media: string) => void>();
    const fail = new Map<string, (error: Error) => void>();
    let running = 0;
    let peak = 0;
    const upload = vi.fn(
        (_blob: Blob, label: string, signal?: AbortSignal) =>
            new Promise<string>((resolve, reject) => {
                started.push(label);
                signals.push(signal);
                running++;
                peak = Math.max(peak, running);
                finish.set(label, (media) => {
                    running--;
                    resolve(media);
                });
                fail.set(label, (error) => {
                    running--;
                    reject(error);
                });
            }),
    );

    return { upload, started, signals, finish, fail, peak: () => peak };
}

const tick = () => new Promise<void>((resolve) => setTimeout(resolve, 0));

describe('uploadSceneImages (O-16)', () => {
    it('uploads each distinct picture once and maps the local id to the media id, in the order the pictures were made', async () => {
        const upload = vi.fn(async (blob: Blob) => `media-${await blob.text()}`);
        const result = await uploadSceneImages([image('p1'), image('p2'), image('p1'), image('p3')], upload, { hash });

        expect(upload).toHaveBeenCalledTimes(3);
        expect([...result]).toEqual([
            ['p1', 'media-p1'],
            ['p2', 'media-p2'],
            ['p3', 'media-p3'],
        ]);
    });

    it('answers an empty list with an empty map and uploads nothing', async () => {
        const upload = vi.fn(async () => 'x');
        const onProgress = vi.fn();

        expect((await uploadSceneImages([], upload, { onProgress })).size).toBe(0);
        expect(upload).not.toHaveBeenCalled();
        expect(onProgress).not.toHaveBeenCalled();
    });

    it('names each picture by its place (or by the label function it is given)', async () => {
        const labels: string[] = [];
        const upload = async (_blob: Blob, label: string) => {
            labels.push(label);

            return label;
        };

        await uploadSceneImages([image('a'), image('b')], upload, { concurrency: 1, hash });
        await uploadSceneImages([image('a'), image('b')], upload, {
            concurrency: 1,
            hash,
            label: (picture, index) => `${picture.id}-${index}`,
        });

        expect(labels).toEqual(['স্লাইডের ছবি 1', 'স্লাইডের ছবি 2', 'a-0', 'b-1']);
    });

    it('sends three at a time by default, and as many as asked otherwise', async () => {
        const held = heldUpload();
        const done = uploadSceneImages(
            ['a', 'b', 'c', 'd', 'e'].map((id) => image(id)),
            held.upload,
            {
                hash,
                label: (picture) => picture.id,
            },
        );
        await tick();

        expect(held.started).toEqual(['a', 'b', 'c']);
        held.finish.get('a')!('A');
        await tick();
        expect(held.started).toEqual(['a', 'b', 'c', 'd']);
        ['b', 'c', 'd', 'e'].forEach((label) => {
            held.finish.get(label)?.(label.toUpperCase());
        });
        await tick();
        held.finish.get('e')!('E');
        await done;
        expect(held.peak()).toBe(3);

        const serial = heldUpload();
        const second = uploadSceneImages(
            ['a', 'b'].map((id) => image(id)),
            serial.upload,
            {
                concurrency: 1,
                hash,
                label: (picture) => picture.id,
            },
        );
        await tick();
        expect(serial.started).toEqual(['a']);
        serial.finish.get('a')!('A');
        await tick();
        serial.finish.get('b')!('B');
        await second;
        expect(serial.peak()).toBe(1);

        const wide = heldUpload();
        const third = uploadSceneImages(
            ['a', 'b', 'c', 'd'].map((id) => image(id)),
            wide.upload,
            {
                concurrency: 10,
                hash,
                label: (picture) => picture.id,
            },
        );
        await tick();
        expect(wide.started).toHaveLength(4);
        ['a', 'b', 'c', 'd'].forEach((label) => wide.finish.get(label)!(label));
        await third;
    });

    it('reports how many are stored, after each one', async () => {
        const progress: [number, number][] = [];

        await uploadSceneImages(
            ['a', 'b', 'c'].map((id) => image(id)),
            async () => 'm',
            {
                concurrency: 1,
                hash,
                onProgress: (done, total) => progress.push([done, total]),
            },
        );

        expect(progress).toEqual([
            [1, 3],
            [2, 3],
            [3, 3],
        ]);
    });

    it('rejects with the first failure itself and starts no further picture', async () => {
        const boom = new Error('413 too large');
        const upload = vi.fn(async (_blob: Blob, label: string) => {
            if (label === 'b') {
                throw boom;
            }

            return label;
        });

        await expect(
            uploadSceneImages(
                ['a', 'b', 'c', 'd', 'e'].map((id) => image(id)),
                upload,
                {
                    concurrency: 1,
                    hash,
                    label: (p) => p.id,
                },
            ),
        ).rejects.toBe(boom);
        expect(upload.mock.calls.map((call) => call[1])).toEqual(['a', 'b']);
    });

    it('stops with SceneCancelled when it is stopped before it starts, and starts nothing', async () => {
        const controller = new AbortController();
        controller.abort();
        const upload = vi.fn(async () => 'm');

        await expect(
            uploadSceneImages([image('a')], upload, { signal: controller.signal, hash }),
        ).rejects.toMatchObject({
            kind: 'SceneCancelled',
            slide: null,
        });
        expect(upload).not.toHaveBeenCalled();
    });

    it('stops with SceneCancelled when it is stopped part way, and starts no further picture', async () => {
        const controller = new AbortController();
        const upload = vi.fn(async (_blob: Blob, label: string) => {
            if (label === 'b') {
                controller.abort();
            }

            return label;
        });

        const outcome = uploadSceneImages(
            ['a', 'b', 'c', 'd'].map((id) => image(id)),
            upload,
            {
                concurrency: 1,
                hash,
                signal: controller.signal,
                label: (p) => p.id,
            },
        );

        await expect(outcome).rejects.toBeInstanceOf(SceneConvertError);
        await expect(outcome).rejects.toMatchObject({ kind: 'SceneCancelled' });
        expect(upload.mock.calls.map((call) => call[1])).toEqual(['a', 'b']);
    });

    describe('pictures with the same bytes', () => {
        it('are one upload, whatever their local ids, and every id becomes its media asset', async () => {
            const upload = vi.fn(async (_blob: Blob, label: string) => `media-${label}`);
            const result = await uploadSceneImages(
                [image('p1', 'same'), image('p2', 'other'), image('p3', 'same')],
                upload,
                { hash, label: (picture) => picture.id },
            );

            expect(upload).toHaveBeenCalledTimes(2);
            expect([...result]).toEqual([
                ['p1', 'media-p1'],
                ['p2', 'media-p2'],
                ['p3', 'media-p1'],
            ]);
        });

        it('wait for the upload already on its way instead of sending the bytes a second time', async () => {
            const held = heldUpload();
            const done = uploadSceneImages([image('p1', 'same'), image('p2', 'same')], held.upload, {
                hash,
                label: (picture) => picture.id,
            });
            await tick();

            expect(held.started).toEqual(['p1']);
            held.finish.get('p1')!('M1');

            expect([...(await done)]).toEqual([
                ['p1', 'M1'],
                ['p2', 'M1'],
            ]);
        });

        it('are found with the real SHA-256 too, when no hashing is given', async () => {
            const upload = vi.fn(async (_blob: Blob, label: string) => `media-${label}`);
            const result = await uploadSceneImages(
                [image('p1', 'same bytes'), image('p2', 'other bytes'), image('p3', 'same bytes')],
                upload,
                { label: (picture) => picture.id },
            );

            expect(upload).toHaveBeenCalledTimes(2);
            expect(result.get('p3')).toBe('media-p1');
        });
    });

    describe('what is already stored in the page session (a retry after a failure or a stop)', () => {
        it('is not sent again, and every picture stored is remembered at once', async () => {
            const session = new Map<string, string>();
            const upload = vi.fn(async (_blob: Blob, label: string) => `media-${label}`);
            const pictures = ['a', 'b', 'c'].map((id) => image(id));

            await uploadSceneImages(pictures, upload, { hash, session, label: (picture) => picture.id });
            expect([...session]).toEqual([
                ['a', 'media-a'],
                ['b', 'media-b'],
                ['c', 'media-c'],
            ]);

            const progress: [number, number][] = [];
            const again = await uploadSceneImages(pictures, upload, {
                hash,
                session,
                onProgress: (done, total) => progress.push([done, total]),
            });

            // The second run sends nothing, and still says all three are stored.
            expect(upload).toHaveBeenCalledTimes(3);
            expect([...again]).toEqual([
                ['a', 'media-a'],
                ['b', 'media-b'],
                ['c', 'media-c'],
            ]);
            expect(progress.at(-1)).toEqual([3, 3]);
        });

        it('lets a failed run be repeated by sending only the pictures it did not store', async () => {
            const session = new Map<string, string>();
            const sent: string[] = [];
            let failing = true;
            const upload = vi.fn(async (_blob: Blob, label: string) => {
                sent.push(label);

                if (failing && label === 'c') {
                    throw new Error('network');
                }

                return `media-${label}`;
            });
            const pictures = ['a', 'b', 'c', 'd', 'e'].map((id) => image(id));
            const options = { concurrency: 1, hash, session, label: (picture: SceneImageDraft) => picture.id };

            await expect(uploadSceneImages(pictures, upload, options)).rejects.toThrow('network');
            expect(sent).toEqual(['a', 'b', 'c']);

            failing = false;
            const result = await uploadSceneImages(pictures, upload, options);

            // 5 pictures cost 5 stored uploads and one failed try: the first two were not sent again.
            expect(sent).toEqual(['a', 'b', 'c', 'c', 'd', 'e']);
            expect([...result.values()]).toEqual(['a', 'b', 'c', 'd', 'e'].map((id) => `media-${id}`));
        });

        it('remembers a picture that arrives after the run has failed', async () => {
            const session = new Map<string, string>();
            const held = heldUpload();
            const run = uploadSceneImages(
                ['a', 'b', 'c'].map((id) => image(id)),
                held.upload,
                {
                    hash,
                    session,
                    label: (picture) => picture.id,
                },
            );
            await tick();
            expect(held.started).toEqual(['a', 'b', 'c']);

            held.fail.get('c')!(new Error('413'));
            await expect(run).rejects.toThrow('413');
            expect(session.size).toBe(0);

            // The pictures that were on their way finish on their own, and are not lost.
            held.finish.get('a')!('A');
            held.finish.get('b')!('B');
            await tick();
            expect([...session]).toEqual([
                ['a', 'A'],
                ['b', 'B'],
            ]);
        });

        it('does not remember a picture whose upload failed', async () => {
            const session = new Map<string, string>();
            const upload = vi.fn(async () => {
                throw new Error('no');
            });

            await expect(uploadSceneImages([image('a')], upload, { hash, session })).rejects.toThrow('no');
            expect(session.size).toBe(0);
        });
    });

    describe('once the run has settled', () => {
        it('reports no progress for a picture that arrives after the run failed, but still remembers it', async () => {
            const session = new Map<string, string>();
            const held = heldUpload();
            const progress: [number, number][] = [];
            const run = uploadSceneImages(
                ['a', 'b', 'c'].map((id) => image(id)),
                held.upload,
                {
                    hash,
                    session,
                    label: (picture) => picture.id,
                    onProgress: (done, total) => progress.push([done, total]),
                },
            );
            await tick();
            held.finish.get('a')!('A');
            await tick();
            expect(progress).toEqual([[1, 3]]);

            held.fail.get('b')!(new Error('500'));
            await expect(run).rejects.toThrow('500');
            held.finish.get('c')!('C');
            await tick();

            // Nobody is told about the picture that arrived after the failure, and it is not lost.
            expect(progress).toEqual([[1, 3]]);
            expect([...session]).toEqual([
                ['a', 'A'],
                ['c', 'C'],
            ]);
        });

        it('reports no progress after it was stopped either', async () => {
            const controller = new AbortController();
            const held = heldUpload();
            const onProgress = vi.fn();
            const run = uploadSceneImages(
                ['a', 'b'].map((id) => image(id)),
                held.upload,
                { hash, signal: controller.signal, label: (picture) => picture.id, onProgress },
            );
            await tick();

            controller.abort();
            await expect(run).rejects.toMatchObject({ kind: 'SceneCancelled' });
            held.finish.get('a')!('A');
            held.finish.get('b')!('B');
            await tick();

            expect(onProgress).not.toHaveBeenCalled();
        });
    });

    describe('uploads on their way from an earlier run (a quick retry)', () => {
        const label = (picture: SceneImageDraft) => picture.id;

        it('waits for a picture that is still on its way instead of sending it a second time', async () => {
            const session = new Map<string, string>();
            const inflight = new Map<string, Promise<string>>();
            const held = heldUpload();
            const options = { hash, session, inflight, label };
            const pictures = ['a', 'b', 'c'].map((id) => image(id));

            const first = uploadSceneImages(pictures, held.upload, options);
            await tick();
            held.fail.get('c')!(new Error('500'));
            await expect(first).rejects.toThrow('500');
            // a and b are still on their way; the failed one is not kept.
            expect([...inflight.keys()]).toEqual(['a', 'b']);

            const second = uploadSceneImages(pictures, held.upload, options);
            await tick();
            // Only the picture that failed is sent again.
            expect(held.started).toEqual(['a', 'b', 'c', 'c']);

            held.finish.get('a')!('A');
            held.finish.get('b')!('B');
            held.finish.get('c')!('C');
            const result = await second;

            expect([...result.values()]).toEqual(['A', 'B', 'C']);
            expect(held.upload).toHaveBeenCalledTimes(4);
            expect(inflight.size).toBe(0);
            expect([...session]).toEqual([
                ['a', 'A'],
                ['b', 'B'],
                ['c', 'C'],
            ]);
        });

        it('sends its own when the upload it would wait for was cancelled together with the run that started it', async () => {
            const controller = new AbortController();
            const session = new Map<string, string>();
            const inflight = new Map<string, Promise<string>>();
            const held = heldUpload();
            const first = uploadSceneImages([image('a')], held.upload, {
                hash,
                session,
                inflight,
                label,
                signal: controller.signal,
            });
            await tick();

            controller.abort();
            await expect(first).rejects.toMatchObject({ kind: 'SceneCancelled' });

            // The file is chosen again before the browser has finished cancelling the first request.
            const second = uploadSceneImages([image('a')], held.upload, { hash, session, inflight, label });
            await tick();
            expect(held.started).toEqual(['a']);

            held.fail.get('a')!(new DOMException('Aborted', 'AbortError'));
            await tick();
            expect(held.started).toEqual(['a', 'a']);

            held.finish.get('a')!('A');
            expect([...(await second).values()]).toEqual(['A']);
            expect(inflight.size).toBe(0);
        });

        it('fails with the refusal of the earlier upload it was waiting for, without sending the picture again', async () => {
            const inflight = new Map<string, Promise<string>>();
            const held = heldUpload();
            const first = uploadSceneImages([image('a'), image('b')], held.upload, {
                hash,
                inflight,
                label,
                concurrency: 2,
            });
            await tick();
            held.fail.get('b')!(new Error('413'));
            await expect(first).rejects.toThrow('413');

            const second = uploadSceneImages([image('a')], held.upload, { hash, inflight, label });
            await tick();
            held.fail.get('a')!(new Error('422'));

            await expect(second).rejects.toThrow('422');
            expect(held.upload).toHaveBeenCalledTimes(2);
        });
    });

    describe('when the author stops', () => {
        it('gives every upload the signal, so a request under way can be aborted', async () => {
            const controller = new AbortController();
            const held = heldUpload();
            const run = uploadSceneImages(
                ['a', 'b'].map((id) => image(id)),
                held.upload,
                {
                    hash,
                    signal: controller.signal,
                    label: (picture) => picture.id,
                },
            );
            await tick();

            expect(held.signals).toEqual([controller.signal, controller.signal]);
            controller.abort();
            await expect(run).rejects.toMatchObject({ kind: 'SceneCancelled' });
        });

        it('does not wait for a request that ignores the signal, and remembers it if it arrives', async () => {
            const controller = new AbortController();
            const session = new Map<string, string>();
            const held = heldUpload();
            const run = uploadSceneImages([image('a')], held.upload, {
                hash,
                session,
                signal: controller.signal,
                label: (picture) => picture.id,
            });
            await tick();
            expect(held.started).toEqual(['a']);

            // The upload never settles by itself: stopping still ends the run at once.
            controller.abort();
            await expect(run).rejects.toMatchObject({ kind: 'SceneCancelled' });

            held.finish.get('a')!('A');
            await tick();
            expect([...session]).toEqual([['a', 'A']]);
        });

        it('reports a stop as a stop even when the aborted request rejects with its own error', async () => {
            const controller = new AbortController();
            const upload = vi.fn(
                (_blob: Blob, _label: string, signal?: AbortSignal) =>
                    new Promise<string>((_resolve, reject) => {
                        signal?.addEventListener('abort', () => reject(new DOMException('Aborted', 'AbortError')));
                    }),
            );
            const run = uploadSceneImages([image('a')], upload, { hash, signal: controller.signal });
            await tick();

            controller.abort();

            await expect(run).rejects.toMatchObject({ kind: 'SceneCancelled' });
        });

        it('ends while a picture is still being hashed', async () => {
            const controller = new AbortController();
            const upload = vi.fn(async () => 'm');
            const run = uploadSceneImages([image('a')], upload, {
                signal: controller.signal,
                hash: () => new Promise<string>(() => undefined),
            });
            await tick();

            controller.abort();

            await expect(run).rejects.toMatchObject({ kind: 'SceneCancelled' });
            expect(upload).not.toHaveBeenCalled();
        });
    });
});
