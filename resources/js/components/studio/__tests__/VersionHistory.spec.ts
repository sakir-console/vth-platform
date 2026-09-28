import { flushPromises } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';

import type { History, Paginated, VersionEvent } from '@/api/contentTypes';
import VersionHistory from '@/components/studio/VersionHistory.vue';
import { paginated } from '@/test-utils/content';
import { fixtureId } from '@/test-utils/library';
import { mountWithApp } from '@/test-utils/mount';

function event(n: number, name = 'submitted'): VersionEvent {
    return {
        id: fixtureId('EVNT', n),
        event: name,
        from_status: 'draft',
        to_status: 'in_review',
        actor: { id: fixtureId('ACTR'), display_name: 'Test Author' },
        message: null,
        occurred_at: '2026-09-26T09:00:00+06:00',
    };
}

function history(entries: VersionEvent[], total: number): History {
    return { entries, total };
}

describe('VersionHistory', () => {
    it('shows the new history after a transition, even after the full history was loaded', async () => {
        const all = Array.from({ length: 12 }, (_, n) => event(n + 1));
        const load = vi.fn().mockResolvedValue(paginated(all));
        const { wrapper } = mountWithApp(VersionHistory, {
            locale: 'en',
            props: { history: history(all.slice(0, 10), 12), load },
        });

        await wrapper.get('button').trigger('click');
        await flushPromises();
        expect(load).toHaveBeenCalledWith(1);
        expect(wrapper.findAll('li')).toHaveLength(12);

        // The reviewer publishes: the page receives the version with its new history.
        const published = [event(14, 'published'), event(13, 'superseded'), ...all.slice(0, 8)];
        await wrapper.setProps({ history: history(published, 14) });

        expect(wrapper.findAll('li')).toHaveLength(10);
        expect(wrapper.findAll('li')[0]!.text()).toContain('Published');
        expect(wrapper.get('button').text()).toBe('Show the full history (14 events)');
    });

    it('ignores a page that arrives after the history changed', async () => {
        const all = Array.from({ length: 12 }, (_, n) => event(n + 1));
        let resolve: (value: Paginated<VersionEvent>) => void = () => undefined;
        const load = vi.fn().mockReturnValue(
            new Promise<Paginated<VersionEvent>>((done) => {
                resolve = done;
            }),
        );
        const { wrapper } = mountWithApp(VersionHistory, {
            locale: 'en',
            props: { history: history(all.slice(0, 10), 12), load },
        });

        await wrapper.get('button').trigger('click');
        await wrapper.setProps({ history: history([event(20, 'published'), ...all.slice(0, 9)], 13) });
        resolve(paginated(all));
        await flushPromises();

        expect(wrapper.findAll('li')).toHaveLength(10);
        expect(wrapper.findAll('li')[0]!.text()).toContain('Published');
    });
});
