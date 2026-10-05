import { api } from '@/api';
import { type AssessmentsApi, createAssessmentsApi } from '@/api/assessments';

let current: AssessmentsApi | null = null;

/** Tests may replace the API used by the class-check pages. */
export function setAssessmentsApi(replacement: AssessmentsApi | null): void {
    current = replacement;
}

/** The API client only: no response is cached here, so nothing outlives the mounted page (§9.7). */
export function useAssessmentsApi(): AssessmentsApi {
    current ??= createAssessmentsApi(api);

    return current;
}
