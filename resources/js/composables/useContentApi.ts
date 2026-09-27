import { api } from '@/api';
import { type ContentApi, createContentApi } from '@/api/content';

let current: ContentApi | null = null;

/** Tests may replace the API used by the lesson studio pages and components. */
export function setContentApi(replacement: ContentApi | null): void {
    current = replacement;
}

export function useContentApi(): ContentApi {
    current ??= createContentApi(api);

    return current;
}
