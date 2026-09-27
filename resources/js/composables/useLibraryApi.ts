import { api } from '@/api';
import { createLibraryApi, type LibraryApi } from '@/api/library';

let current: LibraryApi | null = null;

/** Tests may replace the API used by the library pages. */
export function setLibraryApi(replacement: LibraryApi | null): void {
    current = replacement;
}

export function useLibraryApi(): LibraryApi {
    current ??= createLibraryApi(api);

    return current;
}
