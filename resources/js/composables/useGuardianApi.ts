import { api } from '@/api';
import { createGuardianApi, type GuardianApi } from '@/api/guardians';

let current: GuardianApi | null = null;

/** Tests may replace the API used by guardian, student and student-onboarding pages. */
export function setGuardianApi(replacement: GuardianApi | null): void {
    current = replacement;
}

export function useGuardianApi(): GuardianApi {
    current ??= createGuardianApi(api);

    return current;
}
