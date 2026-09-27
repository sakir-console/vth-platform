import { api } from '@/api';
import { createCurriculumApi, type CurriculumApi } from '@/api/curriculum';

let current: CurriculumApi | null = null;

/** Tests may replace the API used by the curriculum studio pages. */
export function setCurriculumApi(replacement: CurriculumApi | null): void {
    current = replacement;
}

export function useCurriculumApi(): CurriculumApi {
    current ??= createCurriculumApi(api);

    return current;
}
