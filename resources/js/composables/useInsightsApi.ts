import { api } from '@/api';
import { createInsightsApi, type InsightsApi } from '@/api/insights';

let current: InsightsApi | null = null;

/** Tests may replace the API used by the insight, oversight and weekly summary pages. */
export function setInsightsApi(replacement: InsightsApi | null): void {
    current = replacement;
}

/** The API client only: no response is cached here, so nothing outlives the mounted page (§9.7). */
export function useInsightsApi(): InsightsApi {
    current ??= createInsightsApi(api);

    return current;
}
