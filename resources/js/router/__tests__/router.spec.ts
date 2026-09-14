import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory } from 'vue-router';

import { createAppRouter } from '..';

describe('router', () => {
    beforeEach(() => {
        // jsdom does not implement scrolling; scrollBehavior calls it on navigation.
        vi.stubGlobal('scrollTo', vi.fn());
    });

    it('serves the temporary foundation page at the root', async () => {
        const router = createAppRouter(createMemoryHistory());

        await router.push('/');

        expect(router.currentRoute.value.name).toBe('foundation');
        expect(router.currentRoute.value.meta.titleKey).toBe('foundation.title');
    });

    it('resolves unknown deep links to the not-found page', async () => {
        const router = createAppRouter(createMemoryHistory());

        await router.push('/some/deep/link?x=1');

        expect(router.currentRoute.value.name).toBe('not-found');
    });
});
