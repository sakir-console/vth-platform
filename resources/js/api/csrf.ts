import type { ApiClient } from './client';
import { ApiError } from './errors';

/**
 * Runs a state-changing request; on a CSRF mismatch (419) refreshes the
 * XSRF cookie and retries once.
 */
export async function withCsrfRetry<T>(client: ApiClient, run: () => Promise<T>): Promise<T> {
    try {
        return await run();
    } catch (error) {
        if (error instanceof ApiError && error.status === 419) {
            await client.ensureCsrfCookie();

            return run();
        }

        throw error;
    }
}
