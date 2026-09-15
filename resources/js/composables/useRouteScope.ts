import { useRoute } from 'vue-router';

/**
 * The record a page shows, from the named route parameters (for example the
 * institute and application). Vue Router keeps the page mounted when only
 * these change, so loaders watch this key. It is `null` once another route is
 * active, so a page that is being left never loads.
 */
export function useRouteScope(...params: string[]): () => string | null {
    const route = useRoute();
    const name = route.name;

    return () => {
        if (route.name !== name) {
            return null;
        }

        const values = params.map((param) => route.params[param]);

        return values.every((value): value is string => typeof value === 'string' && value !== '')
            ? values.join('/').toLowerCase()
            : null;
    };
}
