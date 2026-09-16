import { api } from '@/api';
import { type AcademicApi, createAcademicApi } from '@/api/academics';

let current: AcademicApi | null = null;

/** Tests may replace the API used by academic pages. */
export function setAcademicApi(replacement: AcademicApi | null): void {
    current = replacement;
}

export function useAcademicApi(): AcademicApi {
    current ??= createAcademicApi(api);

    return current;
}
