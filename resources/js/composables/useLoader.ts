import { getCurrentScope, onScopeDispose, ref, type Ref, shallowRef, watch } from 'vue';

export interface LoaderOptions {
    /**
     * Identifies the record the page shows, usually its route identifiers
     * (see useRouteScope). When it changes, the previous record and error are
     * cleared at once, `reset` clears page state that belonged to it, and the
     * new record loads. `null` means the page is being left: nothing loads.
     */
    scope?: () => string | null;
    reset?: () => void;
    /** Loads the new record after a scope change, when the page does more than `run` (defaults to `run`). */
    reload?: () => Promise<void>;
}

/**
 * Loads data for a page and exposes loading and error state. Every run aborts
 * the previous request, and only the latest run may change data, error or
 * loading, so a slow answer for a record the page has left (or its failure)
 * can never replace what the page shows now.
 */
export function useLoader<T>(load: (signal: AbortSignal) => Promise<T>, options: LoaderOptions = {}) {
    const data = shallowRef<T | null>(null) as Ref<T | null>;
    const loading = ref(true);
    const error = shallowRef<unknown>(null);
    let controller: AbortController | null = null;
    let generation = 0;
    let scopeVersion = 0;

    async function run(): Promise<void> {
        controller?.abort();
        const current = new AbortController();
        const mine = ++generation;
        controller = current;
        loading.value = true;
        error.value = null;

        try {
            const result = await load(current.signal);

            if (mine === generation) {
                data.value = result;
            }
        } catch (failure) {
            if (mine === generation) {
                error.value = failure;
            }
        } finally {
            if (mine === generation) {
                loading.value = false;
                controller = null;
            }
        }
    }

    /**
     * A check that stays true while the page still shows the record it was
     * taken for. Actions check it before applying their result.
     */
    function sameScope(): () => boolean {
        const version = scopeVersion;

        return () => version === scopeVersion;
    }

    if (options.scope !== undefined) {
        const scope = options.scope;
        let key = scope();

        watch(
            scope,
            (next) => {
                if (next === null || next === key) {
                    return;
                }

                key = next;
                scopeVersion++;
                data.value = null;
                error.value = null;
                options.reset?.();
                void (options.reload ?? run)();
            },
            // Clear before the next render so the previous record is never shown under the new address.
            { flush: 'sync' },
        );
    }

    if (getCurrentScope() !== undefined) {
        onScopeDispose(() => {
            generation++;
            scopeVersion++;
            controller?.abort();
        });
    }

    return { data, loading, error, run, sameScope };
}
