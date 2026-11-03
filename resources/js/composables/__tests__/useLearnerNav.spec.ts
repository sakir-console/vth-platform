import { describe, expect, it } from 'vitest';
import { defineComponent, h } from 'vue';

import type { Me } from '@/api/auth';
import { useLearnerNav } from '@/composables/useLearnerNav';
import type { PanelNav } from '@/layouts/panelNav';
import { useAuthStore } from '@/stores/auth';
import { makeMe } from '@/test-utils/auth';
import { INSTITUTE_ID } from '@/test-utils/institutes';
import { mountWithApp } from '@/test-utils/mount';

function student(keys: string[]): Me {
    return makeMe({
        contexts: [
            {
                type: 'institute',
                key: `institute:${INSTITUTE_ID}`,
                institute_id: INSTITUTE_ID,
                membership_id: '01JABCDEFGHJKMNPQRSTVWXYZ3',
                institute_name: 'রূপনগর',
                institute_name_en: null,
                roles: ['student'],
            },
        ] as Me['contexts'],
        permissions: [{ scope: 'institute', institute_id: INSTITUTE_ID, keys }],
    });
}

function navFor(me: Me, locale: 'bn' | 'en' = 'bn', instituteId = INSTITUTE_ID): PanelNav {
    let result: PanelNav = { role: 'student', items: [] };
    const Probe = defineComponent({
        setup() {
            useAuthStore().user = me;
            const nav = useLearnerNav(instituteId);

            return () => {
                result = nav.value;

                return h('div');
            };
        },
    });

    mountWithApp(Probe, { locale });

    return result;
}

const params = { instituteId: INSTITUTE_ID };

describe('useLearnerNav', () => {
    it('lists learn, progress and rewards with institute.learning.use, then the student page, with translated labels', () => {
        const me = student(['institute.learning.use', 'institute.student_workspace.view']);

        const nav = navFor(me, 'bn');

        expect(nav.role).toBe('student');
        expect(nav.instituteId).toBe(INSTITUTE_ID);
        expect(nav.items.map(({ to, label, short, icon }) => ({ to, label, short, icon }))).toEqual([
            { to: { name: 'student-learn', params }, label: 'শেখা', short: 'শেখা', icon: 'book' },
            { to: { name: 'student-learn-progress', params }, label: 'আমার অগ্রগতি', short: 'অগ্রগতি', icon: 'chart' },
            { to: { name: 'student-learn-rewards', params }, label: 'তারা ও ব্যাজ', short: 'তারা', icon: 'star' },
            { to: { name: 'student-workspace', params }, label: 'আমার পাতা', short: 'আমার পাতা', icon: 'user' },
        ]);
        expect(navFor(me, 'en').items.map((item) => item.label)).toEqual([
            'Learn',
            'My progress',
            'Stars and badges',
            'My page',
        ]);
    });

    it('keeps only the student page without the permission, including while learning is paused', () => {
        expect(
            navFor(student(['institute.student_workspace.view'])).items.map(({ to, label }) => ({ to, label })),
        ).toEqual([{ to: { name: 'student-workspace', params }, label: 'আমার পাতা' }]);
    });

    it('never offers the learner pages of another institute', () => {
        const other = '01JABCDEFGHJKMNPQRSTVWXYZ2';
        const { items } = navFor(student(['institute.learning.use']), 'bn', other);

        expect(items.map((item) => item.to.name)).toEqual(['student-workspace']);
    });

    it('keeps learn highlighted on the lesson pages and the student page on class checks', () => {
        const { items } = navFor(student(['institute.learning.use']));

        expect(items[0]?.match).toEqual(expect.arrayContaining(['student-learn-subject', 'student-learn-run']));
        expect(items[3]?.match).toEqual(['student-assessments', 'student-assessment']);
    });
});
