import { describe, expect, it } from 'vitest';

import type { Problem } from '@/api/contentTypes';
import ProblemList from '@/components/studio/ProblemList.vue';
import { mountWithApp } from '@/test-utils/mount';

function mountList(problems: Problem[], problemCount = problems.length, describe?: (problem: Problem) => string) {
    return mountWithApp(ProblemList, {
        locale: 'en',
        props: { problems, problemCount, ...(describe ? { describe } : {}) },
    }).wrapper;
}

describe('ProblemList', () => {
    it('words each problem through the allow-list and says where it is', () => {
        const wrapper = mountList(
            [{ code: 'topic_title_missing', topic_id: 'x' }, { code: 'no_taught_concepts' }],
            2,
            (problem) => (problem.topic_id ? 'Topic 2' : ''),
        );

        expect(wrapper.get('h2').text()).toBe('Fix 2 problems before submitting');
        const items = wrapper.findAll('li');
        expect(items[0]!.text()).toContain('A topic has no Bangla title.');
        expect(items[0]!.text()).toContain('Topic 2');
        expect(items[1]!.text()).toBe('No concept is taught in this class.');
    });

    it('falls back to a generic sentence for a problem code it does not know', () => {
        const wrapper = mountList([{ code: 'something_new' }]);

        expect(wrapper.get('li').text()).toBe('A problem needs to be fixed.');
        expect(wrapper.text()).not.toContain('studio.problems');
    });

    it('counts the problems beyond the first fifty', () => {
        const wrapper = mountList([{ code: 'no_chapters' }], 51);

        expect(wrapper.text()).toContain('There are 50 more problems.');
    });

    it('renders nothing without problems', () => {
        expect(mountList([]).find('section').exists()).toBe(false);
    });
});
