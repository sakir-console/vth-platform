/**
 * Uploads the pictures a scene conversion made (owner decision O-16) through the Studio's existing media
 * route, and says which media asset each local picture id became. The caller gives the upload function (the
 * Studio's `useSlideUpload`, so every picture also lands in the editor's media index); this file only decides
 * how: each distinct picture once (pictures with the same bytes are one), a few at a time, stopping at the first
 * failure or when the author stops it, and remembering what is already stored.
 *
 * Stored pictures are remembered for the page session, by the SHA-256 of their bytes (the caller keeps the
 * `session` map; see `pictureSession` in ../uploads.ts): a deck that failed at picture 80, or was stopped, is
 * chosen again and only the missing pictures are sent, so a retry does not spend the hourly upload limit a
 * second time and leaves no second copy in the media library.
 */
import type { SceneImageDraft } from '@/components/slides/scene/types';

import { SceneConvertError } from './errors';
import { hashBlob } from './hash';

export { SceneConvertError } from './errors';

/** The SHA-256 (hex) of a picture's bytes → the media asset that stores it. */
export type SceneUploadSession = Map<string, string>;
/** The SHA-256 (hex) of a picture's bytes → the upload of it that is on its way (see `SceneUploadOptions.inflight`). */
export type SceneUploadInflight = Map<string, Promise<string>>;

export interface SceneUploadOptions {
    signal?: AbortSignal;
    /** Called after each picture is stored (`done` of `total`); a picture that was already stored counts too. */
    onProgress?: (done: number, total: number) => void;
    /** How many pictures are sent at the same time (default 3). */
    concurrency?: number;
    /** The media label of a picture (default "স্লাইডের ছবি N"); the Studio's upload clips it to its own limit. */
    label?: (image: SceneImageDraft, index: number) => string;
    /** What is already stored; every picture stored from now on is added to it. */
    session?: SceneUploadSession;
    /**
     * The uploads on their way, kept by the caller next to `session` for as long as it keeps the session: a run that
     * failed leaves the pictures already on their way to finish by themselves, and a retry that starts before they
     * have arrived waits for them instead of sending them a second time. Each entry leaves the map when its upload
     * settles. By default only this run's own uploads are kept.
     */
    inflight?: SceneUploadInflight;
    /** SHA-256 (hex) of a picture's bytes; the converter's own hashing by default. */
    hash?: (blob: Blob) => Promise<string>;
}

const DEFAULT_UPLOAD_CONCURRENCY = 3;

/** A request that was cancelled through its signal. */
const isAbort = (reason: unknown): boolean => (reason as { name?: unknown } | null)?.name === 'AbortError';

/**
 * Uploads every distinct picture once (pictures with the same local id, or the same bytes, are one) and returns
 * the local picture id → media asset id map, in the order of `images`. Pictures already in `options.session`
 * are not sent, and one that is still on its way from an earlier run (`options.inflight`) is waited for. The first
 * upload that fails rejects with its own error and no further picture is started (those already on their way finish
 * on their own and are remembered); once a run has settled it reports nothing more, not even a picture that arrives
 * later. Stopping through `signal` rejects at once with `SceneCancelled`, aborts the requests under way (the upload
 * function receives the signal) and starts nothing more.
 */
export async function uploadSceneImages(
    images: SceneImageDraft[],
    upload: (blob: Blob, label: string, signal?: AbortSignal) => Promise<string>,
    options: SceneUploadOptions = {},
): Promise<Map<string, string>> {
    const { signal, onProgress, session } = options;
    const labelOf = options.label ?? ((_image: SceneImageDraft, index: number) => `স্লাইডের ছবি ${index + 1}`);
    const hashOf = options.hash ?? hashBlob;
    const distinct = [...new Map(images.map((image) => [image.id, image])).values()];
    const workers = Math.max(
        1,
        Math.min(Math.floor(options.concurrency ?? DEFAULT_UPLOAD_CONCURRENCY), distinct.length),
    );
    const mediaOf = new Map<string, string>();
    /** This run's own uploads, by the bytes they carry: a second picture with the same bytes waits for it. */
    const mine = new Map<string, Promise<string>>();
    /** Every upload on its way, also those of an earlier run; an upload leaves it when it has settled. */
    const sending = options.inflight ?? new Map<string, Promise<string>>();
    let next = 0;
    let failed = false;
    let done = 0;

    const stopped = () => {
        if (signal?.aborted) {
            throw new SceneConvertError('SceneCancelled');
        }
    };

    // Stopping settles this promise, so a request that ignores the signal cannot keep the author waiting.
    let release = (): void => undefined;
    const aborted = new Promise<never>((_resolve, reject) => {
        const onAbort = () => reject(new SceneConvertError('SceneCancelled'));
        signal?.addEventListener('abort', onAbort, { once: true });
        release = () => signal?.removeEventListener('abort', onAbort);
    });
    aborted.catch(() => undefined);

    /** Starts the upload of one picture and keeps it, until it settles, where a later run can find it. */
    const send = (hash: string, image: SceneImageDraft, index: number): Promise<string> => {
        const pending = upload(image.blob, labelOf(image, index), signal);
        const leave = () => {
            if (sending.get(hash) === pending) {
                sending.delete(hash);
            }
        };

        mine.set(hash, pending);
        sending.set(hash, pending);
        // A picture that arrives after the run has ended is stored all the same: remember it.
        pending.then((id) => {
            session?.set(hash, id);
            leave();
        }, leave);

        return pending;
    };

    /** The media asset of one picture: the one stored before, the one on its way, or a new upload. */
    const store = async (image: SceneImageDraft, index: number): Promise<string> => {
        const hash = await Promise.race([hashOf(image.blob), aborted]);
        stopped();
        const stored = session?.get(hash);

        if (stored !== undefined) {
            return stored;
        }

        const own = mine.get(hash);

        if (own !== undefined) {
            return Promise.race([own, aborted]);
        }

        const onItsWay = sending.get(hash);

        if (onItsWay === undefined) {
            return Promise.race([send(hash, image, index), aborted]);
        }

        try {
            return await Promise.race([onItsWay, aborted]);
        } catch (reason) {
            stopped();

            // That upload belonged to a run the author stopped (its request was cancelled): this run sends its own.
            if (isAbort(reason)) {
                return Promise.race([send(hash, image, index), aborted]);
            }

            throw reason;
        }
    };

    const worker = async (): Promise<void> => {
        while (!failed) {
            stopped();
            const index = next++;
            const image = distinct[index];

            if (image === undefined) {
                return;
            }

            try {
                const media = await store(image, index);

                // The run has settled while this picture was on its way. It is remembered (see `send`), but nobody
                // is told about it any more.
                if (failed) {
                    return;
                }

                mediaOf.set(image.id, media);
            } catch (error) {
                failed = true;

                throw signal?.aborted ? new SceneConvertError('SceneCancelled') : error;
            }

            done++;
            onProgress?.(done, distinct.length);
        }
    };

    try {
        stopped();
        await Promise.all(Array.from({ length: workers }, worker));
    } catch (error) {
        failed = true;
        throw error;
    } finally {
        release();
    }

    // In the order the pictures were made, whichever finished first.
    return new Map(distinct.map((image) => [image.id, mediaOf.get(image.id)!]));
}
