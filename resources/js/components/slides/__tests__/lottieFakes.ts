import { vi } from 'vitest';

import type { LottieAnimation, LottieEvent, LottieLoadParams, LottiePlayer } from '@/components/slides/lottie';
import { setLottieFetch } from '@/components/slides/lottieData';

/** A small but complete Lottie document: 60 frames at 30 fps. */
export const LOTTIE_JSON = JSON.stringify({ v: '5.7.0', fr: 30, ip: 0, op: 60, w: 64, h: 64, layers: [] });

export type FakeAnimation = LottieAnimation & {
    [Method in 'play' | 'pause' | 'stop' | 'destroy' | 'goToAndStop' | 'goToAndPlay' | 'setSubframe']: ReturnType<
        typeof vi.fn
    >;
} & { fire(event: LottieEvent): void; params: LottieLoadParams };

/** A lottie-web stand-in: `loadAnimation` records its parameters and draws an empty SVG, like the SVG renderer. */
export function fakeLottiePlayer(totalFrames = 60) {
    const animations: FakeAnimation[] = [];
    const loadAnimation = vi.fn((params: LottieLoadParams): LottieAnimation => {
        const listeners = new Map<LottieEvent, () => void>();
        params.container.appendChild(document.createElementNS('http://www.w3.org/2000/svg', 'svg'));
        const animation = {
            totalFrames,
            isLoaded: false,
            params,
            play: vi.fn(),
            pause: vi.fn(),
            stop: vi.fn(),
            destroy: vi.fn(),
            goToAndStop: vi.fn(),
            goToAndPlay: vi.fn(),
            setSubframe: vi.fn(),
            addEventListener: vi.fn((event: LottieEvent, callback: () => void) => {
                listeners.set(event, callback);

                return () => listeners.delete(event);
            }),
            fire(event: LottieEvent) {
                listeners.get(event)?.();
            },
        } as unknown as FakeAnimation;
        animations.push(animation);

        return animation;
    });
    const player: LottiePlayer = { loadAnimation };

    return { player, loadAnimation, animations };
}

export interface FetchReply {
    status?: number;
    type?: string;
    body?: string;
    length?: string;
}

/** Replaces the Lottie network through the pinned seam; returns the recorded requests. */
export function fakeLottieFetch(reply: FetchReply = {}) {
    const calls: { url: string; init: RequestInit }[] = [];
    setLottieFetch(async (url, init) => {
        calls.push({ url, init });
        const headers: Record<string, string> = { 'Content-Type': reply.type ?? 'application/json' };

        if (reply.length !== undefined) {
            headers['Content-Length'] = reply.length;
        }

        return new Response(reply.body ?? LOTTIE_JSON, { status: reply.status ?? 200, headers });
    });

    return calls;
}

/** `prefers-reduced-motion` that a test can switch while a slide is shown. */
export function fakeReducedMotion(initial = false) {
    let matches = initial;
    const listeners = new Set<(event: { matches: boolean }) => void>();
    vi.stubGlobal(
        'matchMedia',
        vi.fn((media: string) => ({
            media,
            get matches() {
                return media.includes('reduce') ? matches : false;
            },
            addEventListener: (_type: string, listener: (event: { matches: boolean }) => void) =>
                listeners.add(listener),
            removeEventListener: (_type: string, listener: (event: { matches: boolean }) => void) =>
                listeners.delete(listener),
        })),
    );

    return {
        set(value: boolean) {
            matches = value;
            listeners.forEach((listener) => listener({ matches: value }));
        },
        listenerCount: () => listeners.size,
    };
}
