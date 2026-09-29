import { api } from '@/api';
import { createLearningApi, type LearningApi } from '@/api/learning';

let current: LearningApi | null = null;

/** Tests may replace the API used by the learner and guardian learning pages. */
export function setLearningApi(replacement: LearningApi | null): void {
    current = replacement;
}

export function useLearningApi(): LearningApi {
    current ??= createLearningApi(api);

    return current;
}
