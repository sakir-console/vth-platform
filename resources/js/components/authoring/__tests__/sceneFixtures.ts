/**
 * Small scenes and converter results for the Studio's PowerPoint specs (O-16). The shapes follow
 * `components/slides/scene/types.ts`; only what the Studio reads (keys, pictures, alt text, counts) varies.
 */
import type { EditorSlide } from '@/api/content';
import type {
    ConversionNote,
    Scene,
    SceneConversion,
    SceneImageDraft,
    SceneSlide,
} from '@/components/slides/scene/types';
import { fixtureId } from '@/test-utils/library';

export interface SceneOptions {
    /** How many slides; the keys are `s1`… like the converter's. */
    slides?: number;
    /** The picture of a slide's base, by slide number (default: a fixture media id). */
    base?: (slide: number) => string;
    alt?: (slide: number) => string;
    /** The key the scene opens on (default: the first slide). */
    start?: string;
}

export const baseOf = (slide: number): string => fixtureId('SCB', slide);

export function makeSceneSlide(number: number, options: SceneOptions = {}): SceneSlide {
    return {
        key: `s${number}`,
        alt: options.alt?.(number) ?? `স্লাইড ${number}-এর বর্ণনা`,
        altAuto: true,
        base: options.base?.(number) ?? baseOf(number),
        layers: [],
        hotspots: [],
        animations: [],
        onEnter: [],
    };
}

export function makeScene(options: SceneOptions = {}): Scene {
    const count = options.slides ?? 3;
    const slides = Array.from({ length: count }, (_, index) => makeSceneSlide(index + 1, options));

    return { v: 1, size: { w: 1280, h: 720 }, start: options.start ?? 's1', slides };
}

/** A scene whose second slide has two tappable areas and one animation, and whose third slide has none. */
export function makeBusyScene(): Scene {
    const scene = makeScene({ slides: 3 });
    const second = scene.slides[1]!;

    second.layers.push({
        key: 'l1',
        media: fixtureId('SCY', 1),
        x: 4,
        y: 600,
        w: 400,
        h: 50,
        label: 'আবার চেষ্টা',
        hidden: true,
    });
    second.hotspots.push(
        { key: 'h1', x: 200, y: 500, w: 110, h: 64, label: '৭৭৮', jump: { to: 's3' }, steps: [], layer: null },
        {
            key: 'h2',
            x: 500,
            y: 500,
            w: 110,
            h: 64,
            label: '৭৬৮',
            jump: null,
            steps: [{ at: 0, op: 'show', layer: 'l1' }],
            layer: null,
        },
    );
    second.animations.push({
        layer: 'l1',
        effect: { kind: 'scale', by: [1.05, 1.05], dur: 500, autoRev: true, repeat: 'indefinite', delay: 0 },
    });

    return scene;
}

/** What the converter hands over: a draft scene whose pictures are local ids, and the pictures themselves. */
export function makeConversion(options: SceneOptions & { notes?: ConversionNote[] } = {}): SceneConversion {
    const count = options.slides ?? 3;
    const draft = makeScene({ ...options, base: (slide) => `p${slide}` });
    const images: SceneImageDraft[] = Array.from({ length: count }, (_, index) => ({
        id: `p${index + 1}`,
        blob: new Blob([new Uint8Array([0x89, 0x50, index])], { type: 'image/png' }),
        mime: 'image/png',
        width: 1280,
        height: 720,
    }));

    return { draft, images, notes: options.notes ?? [] };
}

export const note = (
    code: ConversionNote['code'],
    slide: number | null = null,
    level: ConversionNote['level'] = 'warning',
    subject: string | null = null,
    detail = 'technical detail for support',
): ConversionNote => ({ slide, level, code, detail, subject });

/** A saved scene row of the editor API. */
export function makeSceneRow(n = 1, scene: Scene = makeScene(), english: Scene | null = null): EditorSlide {
    const texts = (value: Scene) => ({
        visual_media_id: value.slides[0]?.base ?? '',
        alt: value.slides[0]?.alt ?? null,
        caption: null,
        transcript: null,
        audio_media_id: null,
        scene: value,
    });

    return {
        id: fixtureId('SSR', n),
        lineage_id: fixtureId('SSRG', n),
        position: n,
        type: 'scene',
        hold_seconds: null,
        loop: false,
        still_frame: null,
        translations: { bn: texts(scene), en: english === null ? null : texts(english) },
    };
}
