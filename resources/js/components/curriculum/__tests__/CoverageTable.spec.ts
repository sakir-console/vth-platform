import { describe, expect, it } from 'vitest';
import { defineComponent, h } from 'vue';

import CoverageTable from '@/components/curriculum/CoverageTable.vue';
import { fixtureId } from '@/test-utils/library';
import { makeCoverage } from '@/test-utils/curriculum';
import { mountWithApp } from '@/test-utils/mount';

describe('CoverageTable', () => {
    it('lists the lessons of each topic with their variants, status and outdated marker', () => {
        const { wrapper } = mountWithApp(CoverageTable, { locale: 'en', props: { coverage: makeCoverage() } });
        const rows = wrapper.findAll('tbody tr');

        expect(wrapper.text()).toContain('Version 1 (পরীক্ষা-১)');
        expect(rows[0]!.get('th').text()).toContain('Test topic 1');
        expect(rows[0]!.get('th').text()).toContain('4. Test chapter 4');
        expect(rows[0]!.get('th').text()).toContain('Pages 26–29');
        expect(rows[0]!.get('td').text()).toContain('পরীক্ষামূলক গুণের পাঠ');
        expect(rows[0]!.get('td').text()).toContain('Published: Main explanation, With drawings');
        expect(rows[0]!.get('td').text()).toContain('based on an older version');
        expect(rows[0]!.get('td').text()).toContain('Draft');
        expect(rows[1]!.get('td').text()).toBe('No lesson');
        // The concept table uses the interface language when the name has it.
        expect(rows[2]!.get('th').text()).toContain('Times tables');
        expect(rows[2]!.get('th').text()).toContain('Foundation concept');
    });

    it('labels the concept table as lessons made for a concept on its own (spec §5.9 "Coverage")', () => {
        const { wrapper } = mountWithApp(CoverageTable, { locale: 'en', props: { coverage: makeCoverage() } });
        const tables = wrapper.findAll('table');
        const note = wrapper.get('[data-testid="coverage-concepts-note"]');

        // Topic lessons that teach a concept are listed under their topic, so
        // an empty concept row must not read as "nothing teaches this concept".
        expect(tables[1]!.findAll('thead th').map((th) => th.text())).toEqual([
            'Concept',
            'Lessons made for this concept',
        ]);
        expect(tables[1]!.get('tbody td').text()).toBe('No separate lesson');
        expect(tables[1]!.attributes('aria-describedby')).toBe(note.attributes('id'));
        expect(note.text()).toContain('A topic lesson that teaches a concept is listed in that topic');
        // The topic table keeps the plain labels.
        expect(tables[0]!.findAll('thead th').map((th) => th.text())).toEqual(['Topic', 'Lessons']);
    });

    it('uses the Bangla concept labels by default', () => {
        const { wrapper } = mountWithApp(CoverageTable, { props: { coverage: makeCoverage() } });
        const concepts = wrapper.findAll('table')[1]!;

        expect(concepts.findAll('thead th')[1]!.text()).toBe('এই ধারণার জন্য আলাদা পাঠ');
        expect(concepts.get('tbody td').text()).toBe('আলাদা পাঠ নেই');
    });

    it('links a lesson to the lesson studio only when this build has it', async () => {
        const { wrapper, router } = mountWithApp(CoverageTable, { locale: 'en', props: { coverage: makeCoverage() } });

        if (router.hasRoute('admin-content-version')) {
            router.removeRoute('admin-content-version');
            await wrapper.setProps({ coverage: makeCoverage() });
        }

        expect(wrapper.find('tbody a').exists()).toBe(false);

        router.addRoute({
            path: '/admin/content-versions/:contentVersionId',
            name: 'admin-content-version',
            component: defineComponent({ render: () => h('div') }),
        });
        await wrapper.setProps({ coverage: makeCoverage() });

        // The open draft is where work continues, so the link goes there.
        expect(wrapper.get('tbody a').attributes('href')).toBe(`/admin/content-versions/${fixtureId('CNTVR', 2)}`);
    });

    it('says when there is no published version to cover', () => {
        const { wrapper } = mountWithApp(CoverageTable, {
            locale: 'en',
            props: { coverage: makeCoverage({ curriculum_version: null, topics: [], concepts: [] }) },
        });

        expect(wrapper.text()).toBe('There is no published version, so there is no coverage to show.');
    });
});
