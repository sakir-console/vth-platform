/**
 * The images and audio the editor knows by id: the assets a version already
 * references (`ContentVersionDetail.media`) plus any the author picks or
 * uploads while editing. Shared with the block fields through provide/inject,
 * so a chosen file shows its label and preview wherever it is used.
 */
import { type InjectionKey, reactive } from 'vue';

import type { MediaAsset } from '@/api/content';

export type MediaIndex = Map<string, MediaAsset>;

export const MEDIA_INDEX: InjectionKey<MediaIndex> = Symbol('authoring-media-index');

export function createMediaIndex(assets: MediaAsset[] = []): MediaIndex {
    return reactive(new Map(assets.map((asset) => [asset.id, asset]))) as MediaIndex;
}
