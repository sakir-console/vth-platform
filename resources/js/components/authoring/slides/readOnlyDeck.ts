/**
 * The pre-made slides of a version that cannot be edited, as the static deck
 * (`SlideDeckView`) shows them: one language at a time, with the Studio media
 * URLs of the version's media list. A slide without a row in that language
 * is left out, as delivery does (§5.5). A PowerPoint scene row (O-16) is delivered as its scene with every picture
 * it names resolved through the version's media list, so a reviewer plays what a child plays.
 */
import type { EditorSlide, MediaAsset } from '@/api/content';
import type { Locale } from '@/api/contentTypes';
import type { DeliveredMedia, DeliveredSlide } from '@/api/library';
import { type DeliveredScene, sceneMediaRefs } from '@/components/slides/scene/types';

function delivered(asset: MediaAsset | undefined, id: string): DeliveredMedia {
    return {
        id,
        kind: asset?.kind ?? 'image',
        mime_type: asset?.mime_type ?? 'image/webp',
        size_bytes: asset?.size_bytes ?? 0,
        width: asset?.width ?? null,
        height: asset?.height ?? null,
        duration_ms: asset?.duration_ms ?? null,
        url: asset?.url ?? `/api/v1/admin/media/${id}/file`,
    };
}

export function readOnlyDeck(slides: EditorSlide[], media: MediaAsset[], locale: Locale): DeliveredSlide[] {
    const byId = new Map(media.map((asset) => [asset.id, asset]));
    const rows = [...slides].sort((a, b) => a.position - b.position);
    const deck: DeliveredSlide[] = [];

    for (const slide of rows) {
        const texts = slide.translations[locale];

        if (texts === null) {
            continue;
        }

        if (slide.type === 'scene') {
            // A scene row without its scene (not yet complete) has nothing to show.
            if (texts.scene) {
                const media: DeliveredScene['media'] = {};

                for (const id of sceneMediaRefs(texts.scene)) {
                    media[id] = delivered(byId.get(id), id);
                }

                deck.push({
                    index: deck.length + 1,
                    key: slide.lineage_id,
                    hold_ms: 0,
                    kind: 'scene',
                    alt: texts.alt ?? '',
                    scene: { ...texts.scene, media },
                });
            }

            continue;
        }

        const visual = delivered(byId.get(texts.visual_media_id), texts.visual_media_id);
        const narration =
            texts.audio_media_id === null ? null : delivered(byId.get(texts.audio_media_id), texts.audio_media_id);
        const base = {
            index: deck.length + 1,
            key: slide.lineage_id,
            hold_ms: (slide.hold_seconds ?? 0) * 1000,
            visual,
            alt: texts.alt ?? '',
            caption: texts.caption,
            transcript: texts.transcript,
            narration,
        };

        deck.push(
            slide.type === 'lottie'
                ? { ...base, kind: 'lottie', loop: slide.loop, still_frame: slide.still_frame ?? 'last' }
                : { ...base, kind: 'image' },
        );
    }

    return deck;
}
