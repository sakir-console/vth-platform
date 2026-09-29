/**
 * How a Lottie animation reaches the page (D-197, §10.5): the JSON is fetched
 * from its private media URL through one module-level adapter, refused unless
 * the answer is 200 with `Content-Type: application/json` and at most 1 MiB,
 * and only then parsed, freshly for every animation (lottie-web mutates it).
 * A page-wide registry keeps at most one animation playing (WCAG 2.2.2).
 */

export const LOTTIE_MAX_BYTES = 1024 * 1024;

export type LottieFetch = (url: string, init: RequestInit) => Promise<Response>;

export class LottieRefused extends Error {
    constructor(public readonly reason: 'status' | 'type' | 'size' | 'parse') {
        super(`Lottie refused: ${reason}`);
        this.name = 'LottieRefused';
    }
}

const defaultFetch: LottieFetch = (url, init) => window.fetch(url, init);
let lottieFetch: LottieFetch = defaultFetch;

/** A small cache of fetched texts, so the look-ahead of autoplay and the slide share one request. */
const texts = new Map<string, Promise<string>>();
const CACHE_SIZE = 3;

/** Tests replace the network (jsdom has no dependable fetch); `null` restores `window.fetch`. */
export function setLottieFetch(replacement: LottieFetch | null): void {
    lottieFetch = replacement ?? defaultFetch;
    texts.clear();
}

async function fetchText(url: string): Promise<string> {
    const response = await lottieFetch(url, { credentials: 'same-origin', headers: { Accept: 'application/json' } });

    if (response.status !== 200) {
        throw new LottieRefused('status');
    }

    const type = (response.headers.get('Content-Type') ?? '').split(';')[0]!.trim().toLowerCase();

    if (type !== 'application/json') {
        throw new LottieRefused('type');
    }

    const length = response.headers.get('Content-Length');

    if (length !== null && Number(length) > LOTTIE_MAX_BYTES) {
        throw new LottieRefused('size');
    }

    const text = await response.text();

    if (new TextEncoder().encode(text).length > LOTTIE_MAX_BYTES) {
        throw new LottieRefused('size');
    }

    return text;
}

/** Fetches (or reuses) the text of a Lottie; a refusal is not cached, so a later view may try again. */
export function prefetchLottie(url: string): Promise<string> {
    const cached = texts.get(url);

    if (cached !== undefined) {
        return cached;
    }

    const request = fetchText(url);
    texts.set(url, request);
    request.catch(() => texts.delete(url));

    while (texts.size > CACHE_SIZE) {
        texts.delete(texts.keys().next().value!);
    }

    return request;
}

/** The animation data of a Lottie URL: a freshly parsed object on every call. */
export async function fetchLottieData(url: string): Promise<unknown> {
    const text = await prefetchLottie(url);

    try {
        return JSON.parse(text) as unknown;
    } catch {
        throw new LottieRefused('parse');
    }
}

type Stop = () => void;
const live = new Set<Stop>();

/** Called when an animation starts playing: every other live animation on the page stops. */
export function claimLiveAnimation(stop: Stop): void {
    for (const other of [...live]) {
        if (other !== stop) {
            live.delete(other);
            other();
        }
    }

    live.add(stop);
}

export function releaseLiveAnimation(stop: Stop): void {
    live.delete(stop);
}
