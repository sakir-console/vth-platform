import { api } from '@/api';
import { createInstructorApi, type InstructorApi } from '@/api/instructors';

let current: InstructorApi | null = null;

/** Tests may replace the API used by instructor pages. */
export function setInstructorApi(replacement: InstructorApi | null): void {
    current = replacement;
}

export function useInstructorApi(): InstructorApi {
    current ??= createInstructorApi(api);

    return current;
}
