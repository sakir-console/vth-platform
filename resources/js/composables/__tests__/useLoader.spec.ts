import { effectScope, nextTick, ref } from 'vue';
import { describe, expect, it, vi } from 'vitest';

import { apiError } from '@/test-utils/auth';

import { useLoader } from '../useLoader';

function deferred<T>() {
    let resolve!: (value: T) => void;
    let reject!: (reason: unknown) => void;
    const promise = new Promise<T>((done, fail) => {
        resolve = done;
        reject = fail;
    });

    return { promise, resolve, reject };
}

async function settle(): Promise<void> {
    await Promise.resolve();
    await nextTick();
}

/** A loader whose requests stay open until the test answers them, one per scope key. */
function setup() {
    const key = ref<string | null>('a');
    const requests: { key: string | null; signal: AbortSignal; answer: ReturnType<typeof deferred<string>> }[] = [];
    const reset = vi.fn();
    const scope = effectScope();
    const loader = scope.run(() =>
        useLoader(
            (signal) => {
                const answer = deferred<string>();
                requests.push({ key: key.value, signal, answer });

                return answer.promise;
            },
            { scope: () => key.value, reset },
        ),
    )!;

    return { key, requests, reset, scope, loader };
}

describe('useLoader', () => {
    it('clears the previous record at once and ignores its slower answer after switching A → B', async () => {
        const { key, requests, reset, loader } = setup();
        void loader.run();
        requests[0]!.answer.resolve('record A');
        await settle();
        expect(loader.data.value).toBe('record A');

        void loader.run();
        key.value = 'b';

        // Nothing from A remains while B loads, and A's request was cancelled.
        expect(loader.data.value).toBeNull();
        expect(loader.loading.value).toBe(true);
        expect(reset).toHaveBeenCalledTimes(1);
        expect(requests[1]!.signal.aborted).toBe(true);

        requests[2]!.answer.resolve('record B');
        await settle();
        requests[1]!.answer.resolve('late record A');
        await settle();

        expect(requests[2]!.key).toBe('b');
        expect(loader.data.value).toBe('record B');
        expect(loader.loading.value).toBe(false);
        expect(loader.error.value).toBeNull();
    });

    it('ignores a late failure and late loading changes of the previous record', async () => {
        const { key, requests, loader } = setup();
        void loader.run();
        key.value = 'b';

        requests[1]!.answer.resolve('record B');
        await settle();
        requests[0]!.answer.reject(apiError(500, 'server.error'));
        await settle();

        expect(loader.data.value).toBe('record B');
        expect(loader.error.value).toBeNull();
        expect(loader.loading.value).toBe(false);
    });

    it('shows the refusal for an unauthorised record without keeping the previous one', async () => {
        const { key, requests, loader } = setup();
        void loader.run();
        requests[0]!.answer.resolve('record A');
        await settle();

        key.value = 'b';
        const refusal = apiError(403, 'institute.feature_disabled', { feature: 'guardian_links' });
        requests[1]!.answer.reject(refusal);
        await settle();

        expect(loader.data.value).toBeNull();
        expect(loader.error.value).toBe(refusal);
        expect(loader.loading.value).toBe(false);
    });

    it('lets actions detect a scope change, ignores leaving the route and cancels on dispose', async () => {
        const { key, requests, reset, scope, loader } = setup();
        void loader.run();
        const sameRecord = loader.sameScope();
        expect(sameRecord()).toBe(true);

        key.value = null;
        expect(requests).toHaveLength(1);
        expect(reset).not.toHaveBeenCalled();
        expect(sameRecord()).toBe(true);

        key.value = 'b';
        expect(sameRecord()).toBe(false);

        scope.stop();
        expect(requests[1]!.signal.aborted).toBe(true);
        requests[1]!.answer.resolve('after leaving');
        await settle();
        expect(loader.data.value).toBeNull();
    });
});
