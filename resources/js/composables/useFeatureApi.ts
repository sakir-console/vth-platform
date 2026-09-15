import { api } from '@/api';
import { createFeatureApi, type FeatureApi } from '@/api/features';

let current: FeatureApi | null = null;

/** Tests may replace the API used by feature and permission pages. */
export function setFeatureApi(replacement: FeatureApi | null): void {
    current = replacement;
}

export function useFeatureApi(): FeatureApi {
    current ??= createFeatureApi(api);

    return current;
}
