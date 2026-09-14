import { beforeEach, describe, expect, it, vi } from 'vitest';
import { createMemoryHistory } from 'vue-router';

import { createAppRouter, visualFixturesEnabled } from '..';

describe('router', () => {
    beforeEach(() => {
        // jsdom does not implement scrolling; scrollBehavior calls it on navigation.
        vi.stubGlobal('scrollTo', vi.fn());
        document.head.querySelector('meta[name="vth-visual-fixtures"]')?.remove();
    });

    it('serves the homepage and login page', async () => {
        const router = createAppRouter(createMemoryHistory());

        await router.push('/');
        expect(router.currentRoute.value.name).toBe('home');
        expect(router.currentRoute.value.meta.metaKey).toBe('home');

        await router.push('/login');
        expect(router.currentRoute.value.name).toBe('login');
        expect(router.currentRoute.value.meta.metaKey).toBe('login');
    });

    it('resolves unknown deep links to the not-found page', async () => {
        const router = createAppRouter(createMemoryHistory());

        await router.push('/some/deep/link?x=1');

        expect(router.currentRoute.value.name).toBe('not-found');
        expect(router.currentRoute.value.meta.metaKey).toBe('notFound');
    });

    it('does not register visual fixtures unless the server enables them', async () => {
        const router = createAppRouter(createMemoryHistory());

        expect(router.hasRoute('visual-login')).toBe(false);

        await router.push('/__visual/login/otp');
        expect(router.currentRoute.value.name).toBe('not-found');
    });

    it('registers the login visual fixture route when enabled', async () => {
        const router = createAppRouter(createMemoryHistory(), { visualFixtures: true });

        await router.push('/__visual/login/otp');

        expect(router.currentRoute.value.name).toBe('visual-login');
        expect(router.currentRoute.value.params.state).toBe('otp');
    });

    it('reads the fixture flag only from the server-rendered marker', () => {
        expect(visualFixturesEnabled()).toBe(false);

        const marker = document.createElement('meta');
        marker.name = 'vth-visual-fixtures';
        marker.content = 'enabled';
        document.head.appendChild(marker);

        expect(visualFixturesEnabled()).toBe(true);
    });
});
