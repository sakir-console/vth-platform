import { api } from '@/api';
import { type ContentStaffApi, createContentStaffApi } from '@/api/contentStaff';

let current: ContentStaffApi | null = null;

/** Tests may replace the API used by the content staff page. */
export function setContentStaffApi(replacement: ContentStaffApi | null): void {
    current = replacement;
}

export function useContentStaffApi(): ContentStaffApi {
    current ??= createContentStaffApi(api);

    return current;
}
