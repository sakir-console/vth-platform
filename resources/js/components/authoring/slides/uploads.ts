/**
 * Uploads a file made or chosen by a slide import (a picture, a Lottie JSON
 * or a PDF page) through the Studio's media route, and adds the stored asset
 * to the editor's media index so its label and preview show at once.
 */
import { inject } from 'vue';

import type { MediaAsset } from '@/api/content';
import { useContentApi } from '@/composables/useContentApi';
import { fieldErrorsOf } from '@/utils/apiErrors';
import { studioErrorMessage } from '@/utils/studio';

import { MEDIA_INDEX } from '../media';

type Translate = (key: string, values?: Record<string, unknown>) => string;

/** A media label is 1–120 characters (§6.3 route 30). */
export const LABEL_MAX = 120;

export function useSlideUpload(): (file: File, label: string) => Promise<MediaAsset> {
    const api = useContentApi();
    const index = inject(MEDIA_INDEX, null);

    return async (file, label) => {
        const asset = await api.uploadMedia(file, labelOf(label));
        index?.set(asset.id, asset);

        return asset;
    };
}

/** A label within the limit, cut at a character (never inside a surrogate pair). */
export function labelOf(text: string): string {
    const trimmed = text.trim();

    return [...trimmed].slice(0, LABEL_MAX).join('').trim() || '—';
}

/** A file name without its extension. */
export function baseName(name: string): string {
    const dot = name.lastIndexOf('.');

    return dot > 0 ? name.slice(0, dot) : name;
}

export function extensionOf(name: string): string {
    return name.split('.').pop()?.toLowerCase() ?? '';
}

/** The server's reason for refusing an upload: its message for the file field, else the Studio wording. */
export function uploadRefusal(error: unknown, t: Translate): string {
    const fields = fieldErrorsOf(error);

    return fields.file ?? fields.label ?? studioErrorMessage(error, t);
}
