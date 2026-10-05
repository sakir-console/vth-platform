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
    assessmentItemId,
    fakeAssessmentsApi,
    makePaperSheet,
    makePaperSheetRoster,
    makeStudentRef,
    makeTeacherAssessmentRow,
    rosterEnrollmentId,
} from '@/test-utils/assessments';
import { apiError, fakeAuthApi, makeMe } from '@/test-utils/auth';
import { fixtureId } from '@/test-utils/library';
import { mountWithApp } from '@/test-utils/mount';

// Loaded ahead, so a navigation in a test never waits for the page module to be transformed.
import '../InstructorAssessmentPage.vue';
import '../InstructorPaperMarksPage.vue';

const Root = defineComponent({ render: () => h(RouterView) });
const INSTITUTE = ASSESSMENT_INSTITUTE_ID;
const CHECK = `/instructor/${INSTITUTE}/classes/${ASSESSMENT_ASSIGNMENT_ID}/assessments/${ASSESSMENT_ID}`;
const MARKS = `${CHECK}/marks`;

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
    permissions: [
        {
            scope: 'institute',
            institute_id: INSTITUTE,
            keys: ['institute.assessments.manage', 'institute.assigned_classes.view'],
        },
    ],
});

async function settle(): Promise<void> {
    await flushPromises();
    await flushPromises();
}

async function open(path: string) {
    setAuthApi(fakeAuthApi({ me: vi.fn().mockResolvedValue(teacher) }));
    const mounted = mountWithApp(Root, { attachTo: document.body });
    installAuthGuards(mounted.router, mounted.pinia);
    await mounted.router.push(path);
    await settle();

    return mounted;
}

/** Fill a sheet: B for the choice question and a number for the number question. */
async function fill(wrapper: Awaited<ReturnType<typeof open>>['wrapper'], number = '৪'): Promise<void> {
    await wrapper.findAll('[data-testid="sheet-item"]')[0]!.findAll('input[type="radio"]')[1]!.setValue(true);
    await wrapper.get('[data-testid="sheet-number"]').setValue(number);
}

describe('paper marks', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
    });

    afterEach(() => {
        setAssessmentsApi(null);
        vi.restoreAllMocks();
        document.body.innerHTML = '';
    });

    it('lists the roster in roll order with each child’s state and a link to their sheet', async () => {
        const api = fakeAssessmentsApi({ paperSheets: vi.fn().mockResolvedValue(makePaperSheetRoster()) });
        setAssessmentsApi(api);
        const { wrapper } = await open(MARKS);

        expect(api.paperSheets).toHaveBeenCalledWith(
            INSTITUTE,
            ASSESSMENT_ASSIGNMENT_ID,
            ASSESSMENT_ID,
            expect.any(AbortSignal),
        );
        const rows = wrapper.findAll('[data-testid="marks-child"]');
        expect(rows.map((row) => row.get('th').text())).toEqual([1, 2, 3].map((n) => makeStudentRef(n).display_name));
        expect(rows.map((row) => row.get('.status-badge').text())).toEqual(['তোলা হয়েছে', 'তোলা হয়নি', 'তোলা হয়নি']);
        expect(rows[0]!.get('a').text()).toBe('সংশোধন');
        expect(rows[1]!.get('a').text()).toBe('উত্তর তুলুন');
        expect(rows[1]!.get('a').attributes('href')).toBe(`${MARKS}?enrollment=${rosterEnrollmentId(2)}`);
        expect(api.paperSheet).not.toHaveBeenCalled();
    });

    it('ignores an enrollment query that is not a ULID', async () => {
        const api = fakeAssessmentsApi({ paperSheets: vi.fn().mockResolvedValue(makePaperSheetRoster()) });
        setAssessmentsApi(api);
        await open(`${MARKS}?enrollment=../../x`);

        expect(api.paperSheets).toHaveBeenCalled();
        expect(api.paperSheet).not.toHaveBeenCalled();
    });

    it('saves a sheet and opens the next child without a sheet, announcing the save', async () => {
        const next = makePaperSheet({ student: makeStudentRef(3), next_enrollment_id: null });
        const api = fakeAssessmentsApi({
            paperSheet: vi.fn().mockResolvedValueOnce(makePaperSheet()).mockResolvedValueOnce(next),
            savePaperSheet: vi
                .fn()
                .mockResolvedValue(
                    makePaperSheet({ status: 'entered', version: 1, next_enrollment_id: rosterEnrollmentId(3) }),
                ),
        });
        setAssessmentsApi(api);
        const { wrapper, router } = await open(`${MARKS}?enrollment=${rosterEnrollmentId(2)}`);

        expect(api.paperSheet).toHaveBeenCalledWith(
            INSTITUTE,
            ASSESSMENT_ASSIGNMENT_ID,
            ASSESSMENT_ID,
            rosterEnrollmentId(2),
            expect.any(AbortSignal),
        );
        expect(wrapper.get('h2[tabindex="-1"]').text()).toBe(`${makeStudentRef(2).display_name} · রোল 2`);

        await fill(wrapper);
        await wrapper.get('form').trigger('submit');
        await settle();

        expect(api.savePaperSheet).toHaveBeenCalledTimes(1);
        expect(api.savePaperSheet).toHaveBeenCalledWith(
            INSTITUTE,
            ASSESSMENT_ASSIGNMENT_ID,
            ASSESSMENT_ID,
            rosterEnrollmentId(2),
            {
                version: null,
                absent: false,
                marks: [
                    { item_id: assessmentItemId(1), option_letter: 'B' },
                    { item_id: assessmentItemId(2), number: 4 },
                ],
            },
        );
        expect(router.currentRoute.value.query.enrollment).toBe(rosterEnrollmentId(3));
        expect(api.paperSheet).toHaveBeenLastCalledWith(
            INSTITUTE,
            ASSESSMENT_ASSIGNMENT_ID,
            ASSESSMENT_ID,
            rosterEnrollmentId(3),
            expect.any(AbortSignal),
        );
        expect(wrapper.get('[data-testid="sheet-status"]').text()).toBe(
            `${makeStudentRef(2).display_name}-এর উত্তর সংরক্ষণ হয়েছে।`,
        );
        expect(document.activeElement).toBe(wrapper.get('h2[tabindex="-1"]').element);
        // Nothing was asked to be confirmed: the saved sheet had no unsaved marks.
        expect(wrapper.get('h2[tabindex="-1"]').text()).toContain(makeStudentRef(3).display_name);
    });

    it('returns to the roster when every child has a sheet', async () => {
        const api = fakeAssessmentsApi({
            paperSheet: vi.fn().mockResolvedValue(makePaperSheet({ version: 4, status: 'absent' })),
            savePaperSheet: vi.fn().mockResolvedValue(makePaperSheet({ status: 'absent', next_enrollment_id: null })),
            paperSheets: vi.fn().mockResolvedValue(makePaperSheetRoster()),
        });
        setAssessmentsApi(api);
        const { wrapper, router } = await open(`${MARKS}?enrollment=${rosterEnrollmentId(2)}`);

        expect((wrapper.get('[data-testid="sheet-absent"]').element as HTMLInputElement).checked).toBe(true);
        await wrapper.get('form').trigger('submit');
        await settle();

        expect(api.savePaperSheet.mock.calls[0]![4]).toEqual({ version: 4, absent: true });
        expect(router.currentRoute.value.query.enrollment).toBeUndefined();
        expect(wrapper.text()).toContain('সবার উত্তর তোলা হয়েছে।');
        expect(wrapper.findAll('[data-testid="marks-child"]')).toHaveLength(3);
    });

    it('keeps the marks and says so when a save fails', async () => {
        const api = fakeAssessmentsApi({
            paperSheet: vi.fn().mockResolvedValue(makePaperSheet()),
            savePaperSheet: vi.fn().mockRejectedValue(apiError(500, 'server.error')),
        });
        setAssessmentsApi(api);
        const { wrapper, router } = await open(`${MARKS}?enrollment=${rosterEnrollmentId(2)}`);

        await fill(wrapper);
        await wrapper.get('form').trigger('submit');
        await settle();

        expect(wrapper.get('[role="alert"]').text()).toBe('সংরক্ষণ করা যায়নি। আবার চেষ্টা করুন।');
        expect(router.currentRoute.value.query.enrollment).toBe(rosterEnrollmentId(2));
        expect((wrapper.get('[data-testid="sheet-number"]').element as HTMLInputElement).value).toBe('৪');
    });

    it('reloads the sheet when another save of it committed first', async () => {
        const paperSheet = vi
            .fn()
            .mockResolvedValueOnce(makePaperSheet())
            .mockResolvedValueOnce(
                makePaperSheet({
                    status: 'entered',
                    version: 1,
                    marks: [
                        {
                            item_id: assessmentItemId(1),
                            option_letter: 'A',
                            number: null,
                            no_answer: false,
                            correct: true,
                        },
                        {
                            item_id: assessmentItemId(2),
                            option_letter: null,
                            number: 2,
                            no_answer: false,
                            correct: true,
                        },
                    ],
                }),
            );
        const api = fakeAssessmentsApi({
            paperSheet,
            savePaperSheet: vi.fn().mockRejectedValue(apiError(409, 'resource.conflict', { version: 1 })),
        });
        setAssessmentsApi(api);
        const { wrapper } = await open(`${MARKS}?enrollment=${rosterEnrollmentId(2)}`);

        await fill(wrapper, '9');
        await wrapper.get('form').trigger('submit');
        await settle();

        expect(paperSheet).toHaveBeenCalledTimes(2);
        expect(wrapper.get('[role="alert"]').text()).toBe(
            'এর মধ্যে অন্য কেউ যাচাইটি বদলেছেন। সর্বশেষ অবস্থা দেখানো হলো; আবার চেষ্টা করুন।',
        );
        expect((wrapper.get('[data-testid="sheet-number"]').element as HTMLInputElement).value).toBe('২');
    });

    it('warns before unsaved marks are lost, and not after they are saved', async () => {
        const api = fakeAssessmentsApi({
            paperSheet: vi.fn().mockResolvedValue(makePaperSheet()),
            paperSheets: vi.fn().mockResolvedValue(makePaperSheetRoster()),
        });
        setAssessmentsApi(api);
        const confirm = vi.spyOn(window, 'confirm').mockReturnValueOnce(false).mockReturnValueOnce(true);
        const { wrapper, router } = await open(`${MARKS}?enrollment=${rosterEnrollmentId(2)}`);

        await fill(wrapper);
        await wrapper.get('[data-testid="marks-back-to-roster"]').trigger('click');
        await settle();
        expect(confirm).toHaveBeenCalledWith('সংরক্ষণ না করা উত্তর আছে। তবুও ছেড়ে যাবেন?');
        expect(router.currentRoute.value.query.enrollment).toBe(rosterEnrollmentId(2));

        await wrapper.get('[data-testid="marks-back-to-roster"]').trigger('click');
        await settle();
        expect(router.currentRoute.value.query.enrollment).toBeUndefined();
        expect(confirm).toHaveBeenCalledTimes(2);
    });

    it('shows a closed check read-only', async () => {
        const closed = makeTeacherAssessmentRow({ delivery: 'paper', status: 'closed', phase: 'closed' });
        setAssessmentsApi(
            fakeAssessmentsApi({
                paperSheet: vi.fn().mockResolvedValue(
                    makePaperSheet({
                        assessment: closed,
                        status: 'entered',
                        version: 2,
                        result: { correct: 1, answered: 2, total: 2 },
                        entered_by: { display_name: 'মো. জাহাঙ্গীর আলম' },
                        marks: [
                            {
                                item_id: assessmentItemId(1),
                                option_letter: 'B',
                                number: null,
                                no_answer: false,
                                correct: false,
                            },
                            {
                                item_id: assessmentItemId(2),
                                option_letter: null,
                                number: null,
                                no_answer: true,
                                correct: false,
                            },
                        ],
                    }),
                ),
            }),
        );
        const { wrapper } = await open(`${MARKS}?enrollment=${rosterEnrollmentId(2)}`);

        expect(wrapper.text()).toContain('যাচাইটি বন্ধ; উত্তর আর বদলানো যাবে না।');
        expect(wrapper.text()).toContain('২টির মধ্যে ১টি ঠিক');
        expect(wrapper.text()).toContain('তুলেছেন: মো. জাহাঙ্গীর আলম');
        expect(wrapper.find('[data-testid="sheet-save-next"]').exists()).toBe(false);
        expect((wrapper.get('[data-testid="sheet-no-answer"]').element as HTMLInputElement).checked).toBe(true);
    });
});
