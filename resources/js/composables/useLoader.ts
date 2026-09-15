import { ref, type Ref, shallowRef } from 'vue';

/** Loads data for a page and exposes loading and error state. */
export function useLoader<T>(load: () => Promise<T>) {
    const data = shallowRef<T | null>(null) as Ref<T | null>;
    const loading = ref(true);
    const error = shallowRef<unknown>(null);

    async function run(): Promise<void> {
        loading.value = true;
        error.value = null;

        try {
            data.value = await load();
        } catch (failure) {
            error.value = failure;
        } finally {
            loading.value = false;
        }
    }

    return { data, loading, error, run };
}
