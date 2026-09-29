import { describe, expect, it } from 'vitest';
import { defineComponent, h } from 'vue';

import type { Me } from '@/api/auth';
import { useLearnerNav } from '@/composables/useLearnerNav';
import type { PanelNavItem } from '@/layouts/PanelLayout.vue';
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

function navFor(me: Me, locale: 'bn' | 'en' = 'bn', instituteId = INSTITUTE_ID): PanelNavItem[] {
    let items: PanelNavItem[] = [];
    const Probe = defineComponent({
        setup() {
            useAuthStore().user = me;
            const nav = useLearnerNav(instituteId);

            return () => {
                items = nav.value;

                return h('div');
            };
        },
    });

    mountWithApp(Probe, { locale });

    return items;
}

const params = { instituteId: INSTITUTE_ID };

describe('useLearnerNav', () => {
    it('lists learn, progress and rewards with institute.learning.use, then the student page, with translated labels', () => {
        const me = student(['institute.learning.use', 'institute.student_workspace.view']);

        expect(navFor(me, 'bn')).toEqual([
            { to: { name: 'student-learn', params }, label: 'শেখা' },
            { to: { name: 'student-learn-progress', params }, label: 'আমার অগ্রগতি' },
            { to: { name: 'student-learn-rewards', params }, label: 'তারা ও ব্যাজ' },
            { to: { name: 'student-workspace', params }, label: 'আমার পাতা' },
        ]);
        expect(navFor(me, 'en').map((item) => item.label)).toEqual([
            'Learn',
            'My progress',
            'Stars and badges',
            'My page',
        ]);
    });

    it('keeps only the student page without the permission, including while learning is paused', () => {
        expect(navFor(student(['institute.student_workspace.view']))).toEqual([
            { to: { name: 'student-workspace', params }, label: 'আমার পাতা' },
        ]);
    });

    it('never offers the learner pages of another institute', () => {
        const other = '01JABCDEFGHJKMNPQRSTVWXYZ2';
        const items = navFor(student(['institute.learning.use']), 'bn', other);

        expect(items.map((item) => (item.to as { name: string }).name)).toEqual(['student-workspace']);
    });
});
