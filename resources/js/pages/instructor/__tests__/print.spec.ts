import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { RouterView } from 'vue-router';

import type { Me } from '@/api/auth';
import { setAssessmentsApi } from '@/composables/useAssessmentsApi';
import { installAuthGuards } from '@/router/guards';
import { setAuthApi } from '@/stores/auth';
import {
    ASSESSMENT_ASSIGNMENT_ID,
    ASSESSMENT_ID,
    ASSESSMENT_INSTITUTE_ID,
    fakeAssessmentsApi,
    makePrintableAssessment,
    makePrintItem,
    makeStudentRef,
} from '@/test-utils/assessments';
import { apiError, fakeAuthApi, makeMe } from '@/test-utils/auth';
import { fixtureId } from '@/test-utils/library';
import { mountWithApp } from '@/test-utils/mount';

// Loaded ahead, so a navigation in a test never waits for the page module to be transformed.
import '../InstructorAssessmentPrintPage.vue';

const Root = defineComponent({ render: () => h(RouterView) });
const INSTITUTE = ASSESSMENT_INSTITUTE_ID;
const CHECK = `/instructor/${INSTITUTE}/classes/${ASSESSMENT_ASSIGNMENT_ID}/assessments/${ASSESSMENT_ID}`;

const teacher = makeMe({
    contexts: [
        {
            type: 'institute',
            key: `institute:${INSTITUTE}`,
            institute_id: INSTITUTE,
            membership_id: fixtureId('MBR'),
            institute_name: 'রূপনগর',
            institute_name_en: null,
            roles: ['instructor'],
            disabled_features: [],
            paused_permissions: [],
        },
    ] as Me['contexts'],
    permissions: [{ scope: 'institute', institute_id: INSTITUTE, keys: ['institute.assessments.manage'] }],
});

async function open(path: string) {
    setAuthApi(fakeAuthApi({ me: vi.fn().mockResolvedValue(teacher) }));
    const mounted = mountWithApp(Root, { attachTo: document.body });
    installAuthGuards(mounted.router, mounted.pinia);
    await mounted.router.push(path);
    await flushPromises();
    await flushPromises();

    return mounted;
}

describe('printable paper check', () => {
    const print = vi.fn();

    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
        vi.stubGlobal('print', print);
        print.mockClear();
    });

    afterEach(() => {
        setAssessmentsApi(null);
        document.body.innerHTML = '';
    });

    it('renders the question paper with class, date, blank name and roll lines, and never prints by itself', async () => {
        const api = fakeAssessmentsApi({ print: vi.fn().mockResolvedValue(makePrintableAssessment()) });
        setAssessmentsApi(api);
        const { wrapper } = await open(`${CHECK}/print/questions`);

        expect(api.print).toHaveBeenCalledWith(
            INSTITUTE,
            ASSESSMENT_ASSIGNMENT_ID,
            ASSESSMENT_ID,
            'questions',
            expect.any(AbortSignal),
        );
        expect(wrapper.get('h1').text()).toBe('প্রশ্নপত্র');
        const sheet = wrapper.get('[data-testid="print-sheet"]');
        expect(sheet.attributes('data-copy')).toBe('questions');
        expect(sheet.get('h2').text()).toBe('কাগজের যাচাই');
        expect(sheet.text()).toMatch(/· ক শাখা ·/);
        expect(sheet.text()).toMatch(/তারিখ: .*২০২৬/);
        expect(sheet.text()).toContain('নাম:');
        expect(sheet.text()).toContain('রোল:');
        expect(sheet.findAll('[data-testid="print-question"]')).toHaveLength(2);
        expect(sheet.find('[data-testid="print-answer"]').exists()).toBe(false);
        expect(wrapper.text()).toContain('এই পাতা নিজে থেকে ছাপা হয় না।');
        expect(print).not.toHaveBeenCalled();

        await wrapper.get('[data-testid="print-button"]').trigger('click');
        expect(print).toHaveBeenCalledTimes(1);
        expect(wrapper.text()).not.toContain(makeStudentRef(1).display_name);
    });

    it('renders the answer key with each answer', async () => {
        const key = makePrintableAssessment({
            copy: 'key',
            items: [
                makePrintItem(1, { answer: { letter: 'A', number: null, order: null, pairs: null } }),
                makePrintItem(2, {
                    type: 'number',
                    options: [],
                    answer: { letter: null, number: 2, order: null, pairs: null },
                }),
            ],
        });
        const api = fakeAssessmentsApi({ print: vi.fn().mockResolvedValue(key) });
        setAssessmentsApi(api);
        const { wrapper } = await open(`${CHECK}/print/key`);

        expect(api.print.mock.calls[0]![3]).toBe('key');
        expect(wrapper.get('h1').text()).toBe('উত্তরমালা');
        expect(wrapper.findAll('[data-testid="print-answer"]').map((answer) => answer.text())).toEqual([
            'উত্তর: A — পক্ষী',
            'উত্তর: ২',
        ]);
        expect(wrapper.find('.print-sheet__lines').exists()).toBe(false);
        expect(print).not.toHaveBeenCalled();
    });

    it('explains a cancelled check without a sheet', async () => {
        setAssessmentsApi(
            fakeAssessmentsApi({
                print: vi
                    .fn()
                    .mockRejectedValue(apiError(409, 'assessment.invalid_transition', { status: 'cancelled' })),
            }),
        );
        const { wrapper } = await open(`${CHECK}/print/questions`);

        expect(wrapper.find('[data-testid="print-sheet"]').exists()).toBe(false);
        expect(wrapper.find('.panel-alert').exists()).toBe(true);
    });
});
