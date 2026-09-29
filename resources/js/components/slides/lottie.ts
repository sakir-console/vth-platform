/**
 * The only importer of `lottie-web` (D-197): its light build, which has no
 * expression engine, so an animation file can never run code. It is loaded
 * lazily, the first time a Lottie is shown (or, in autoplay, is next), and
 * only `LottieView.vue` calls `loadAnimation`, always with `animationData`
 * and the SVG renderer. The types below are the small part of lottie-web's
 * API the application uses, declared here so no other file names the package.
 */

export type LottieEvent = 'DOMLoaded' | 'data_failed' | 'complete' | 'error';

export interface LottieAnimation {
    readonly totalFrames: number;
    readonly isLoaded: boolean;
    play(): void;
    pause(): void;
    stop(): void;
    destroy(): void;
    goToAndStop(value: number, isFrame?: boolean): void;
    goToAndPlay(value: number, isFrame?: boolean): void;
    setSubframe(useSubFrames: boolean): void;
    addEventListener(name: LottieEvent, callback: () => void): () => void;
}

export interface LottieLoadParams {
    container: Element;
    renderer: 'svg';
    loop: boolean;
    autoplay: false;
    animationData: unknown;
    rendererSettings?: { progressiveLoad?: boolean; hideOnTransparent?: boolean; focusable?: boolean };
}

export interface LottiePlayer {
    loadAnimation(params: LottieLoadParams): LottieAnimation;
}

let player: Promise<LottiePlayer> | null = null;

/** The light player, imported once per page; a failed import may be tried again. */
export function loadLottie(): Promise<LottiePlayer> {
    player ??= import('lottie-web/build/player/lottie_light')
        .then((module) => module.default as unknown as LottiePlayer)
        .catch((error: unknown) => {
            player = null;
            throw error;
        });

    return player;
}
