import { api } from '@/api';
import { createInstituteApi, type InstituteApi } from '@/api/institutes';

let current: InstituteApi | null = null;

/** Tests may replace the API used by institute pages. */
export function setInstituteApi(replacement: InstituteApi | null): void {
    current = replacement;
}

export function useInstituteApi(): InstituteApi {
    current ??= createInstituteApi(api);

    return current;
}
