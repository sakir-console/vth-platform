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
    bankQuestionId,
    fakeAssessmentsApi,
    makeAssessmentProblem,
    makeAssessmentResults,
    makeBankPage,
    makeBankQuestion,
    makeParticipation,
    makeStudentRef,
    makeTeacherAssessment,
    makeTeacherAssessmentItem,
    makeTeacherAssessmentRow,
    rosterEnrollmentId,
} from '@/test-utils/assessments';
import { apiError, fakeAuthApi, makeMe } from '@/test-utils/auth';
import { makePage } from '@/test-utils/academics';
import { fixtureId } from '@/test-utils/library';
import { mountWithApp } from '@/test-utils/mount';

// Loaded ahead, so a navigation in a test never waits for the page module to be transformed.
import '../InstructorAssessmentPage.vue';
import '../InstructorAssessmentResultsPage.vue';
import '../InstructorAssessmentsPage.vue';

const Root = defineComponent({ render: () => h(RouterView) });
const INSTITUTE = ASSESSMENT_INSTITUTE_ID;
const LIST = `/instructor/${INSTITUTE}/classes/${ASSESSMENT_ASSIGNMENT_ID}/assessments`;
const CHECK = `${LIST}/${ASSESSMENT_ID}`;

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

const UUID = /^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/;

describe('teacher class checks', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
    });

    afterEach(() => {
        setAssessmentsApi(null);
        vi.restoreAllMocks();
        document.body.innerHTML = '';
    });

    it('lists checks with delivery, phase, dates and participation', async () => {
        const api = fakeAssessmentsApi({
            list: vi.fn().mockResolvedValue(
                makePage(
                    [
                        makeTeacherAssessmentRow({
                            status: 'closed',
                            phase: 'closed',
                            opens_on: '2026-10-03',
                            closes_on: '2026-10-05',
                            participation: makeParticipation({ submitted: 5, not_started: 7 }),
                        }),
                        makeTeacherAssessmentRow({
                            id: fixtureId('ASMT', 2),
                            title: 'কাগজের যাচাই',
                            delivery: 'paper',
                            status: 'published',
                            phase: 'open',
                            opens_on: '2026-10-03',
                            closes_on: '2026-10-05',
                            participation: makeParticipation({ entered: 1, absent: 1, not_entered: 10 }),
                        }),
                    ],
                    {},
                ),
            ),
        });
        setAssessmentsApi(api);
        const { wrapper } = await open(LIST);

        expect(api.list).toHaveBeenCalledWith(
            INSTITUTE,
            ASSESSMENT_ASSIGNMENT_ID,
            { page: 1 },
            expect.any(AbortSignal),
        );
        const rows = wrapper.findAll('[data-testid="assessment-row"]');
        expect(rows).toHaveLength(2);
        expect(rows[0]!.text()).toContain('ফোনে');
        expect(rows[0]!.get('[data-testid="assessment-phase"]').text()).toBe('বন্ধ');
        expect(rows[0]!.get('[data-testid="assessment-participation"]').text()).toContain('জমা দিয়েছে: ৫ জন');
        expect(rows[1]!.text()).toContain('ছাপানো কাগজে');
        expect(rows[1]!.get('[data-testid="assessment-phase"]').text()).toBe('খোলা');
        expect(rows[1]!.get('[data-testid="assessment-participation"]').text()).toContain('অনুপস্থিত: ১ জন');
        expect(rows[1]!.get('a').attributes('href')).toBe(`${LIST}/${fixtureId('ASMT', 2)}`);
        expect(wrapper.find('select').exists()).toBe(false);
    });

    it('creates a check from the dialog with one create key, then opens its builder', async () => {
        const create = vi
            .fn()
            .mockRejectedValueOnce(apiError(0, 'client.network_error'))
            .mockResolvedValueOnce(makeTeacherAssessment({ delivery: 'paper' }));
        const api = fakeAssessmentsApi({
            list: vi.fn().mockResolvedValue(makePage([], {})),
            create,
            show: vi.fn().mockResolvedValue(makeTeacherAssessment({ delivery: 'paper' })),
            bank: vi.fn().mockResolvedValue(makeBankPage()),
        });
        setAssessmentsApi(api);
        const { wrapper, router } = await open(LIST);

        expect(wrapper.find('[data-testid="assessments-empty"]').exists()).toBe(true);
        await wrapper.get('[data-testid="assessment-create"]').trigger('click');
        const dialog = wrapper.get('[role="dialog"]');
        expect(dialog.get('h2').text()).toBe('নতুন যাচাই');
        expect(dialog.text()).toContain('শিক্ষার্থীর নাম লিখবেন না');
        expect(dialog.findAll('.delivery-card').map((card) => card.find('.delivery-card__title').text())).toEqual([
            'ফোনে',
            'ছাপানো কাগজে',
        ]);

        await dialog.get('[data-testid="assessment-title"]').setValue('  কাগজের যাচাই ');
        await dialog.get('[data-testid="delivery-paper"]').setValue(true);
        await dialog.get('form').trigger('submit');
        await settle();
        expect(wrapper.get('[role="dialog"]').text()).toContain('ইন্টারনেট');

        await wrapper.get('[role="dialog"] form').trigger('submit');
        await settle();

        const [first, second] = create.mock.calls;
        expect(first![2]).toEqual({
            create_key: expect.stringMatching(UUID),
            title: 'কাগজের যাচাই',
            delivery: 'paper',
        });
        expect(second![2]).toEqual(first![2]);
        expect(router.currentRoute.value.name).toBe('instructor-assessment');
        expect(router.currentRoute.value.params.assessmentId).toBe(ASSESSMENT_ID);
    });

    it('shows a title that names a child at the title field, never repeating the name', async () => {
        const refusal = apiError(
            422,
            'validation.failed',
            {},
            {
                title: ['শিরোনামে কোনো শিক্ষার্থীর নাম দেওয়া যাবে না।'],
            },
        );
        setAssessmentsApi(
            fakeAssessmentsApi({
                list: vi.fn().mockResolvedValue(makePage([], {})),
                create: vi.fn().mockRejectedValue(refusal),
            }),
        );
        const { wrapper } = await open(LIST);

        await wrapper.get('[data-testid="assessment-create"]').trigger('click');
        await wrapper.get('[data-testid="assessment-title"]').setValue('রিয়ার যাচাই');
        await wrapper.get('[role="dialog"] form').trigger('submit');
        await settle();

        expect(wrapper.get('.p-field__error').text()).toBe('শিরোনামে কোনো শিক্ষার্থীর নাম দেওয়া যাবে না।');
        expect(wrapper.get('[data-testid="assessment-title"]').attributes('aria-invalid')).toBe('true');
        expect(wrapper.get('[role="dialog"] .panel-alert').text()).toContain(
            'শিরোনামে কোনো শিক্ষার্থীর নাম দেওয়া যাবে না।',
        );

        // Editing the title clears the refusal: no banner or field error next to a title not checked yet.
        await wrapper.get('[data-testid="assessment-title"]').setValue('যুক্তবর্ণের ছোট যাচাই');

        expect(wrapper.find('[role="dialog"] .panel-alert').exists()).toBe(false);
        expect(wrapper.find('.p-field__error').exists() ? wrapper.get('.p-field__error').text() : '').toBe('');
        expect(wrapper.get('[data-testid="assessment-title"]').attributes('aria-invalid')).toBeUndefined();
        expect(wrapper.text()).not.toContain('শিরোনামে কোনো শিক্ষার্থীর নাম দেওয়া যাবে না।');
    });

    it('builds a draft: adds from the bank, reorders, saves the whole draft with the pinned version', async () => {
        const draft = makeTeacherAssessment({
            items: [makeTeacherAssessmentItem(1), makeTeacherAssessmentItem(2)],
            problems: [makeAssessmentProblem(), makeAssessmentProblem({ code: 'window_missing' })],
        });
        const saved = makeTeacherAssessment({
            version: 2,
            opens_on: '2026-10-03',
            closes_on: '2026-10-05',
            problems: [],
        });
        const api = fakeAssessmentsApi({
            show: vi.fn().mockResolvedValue(draft),
            bank: vi
                .fn()
                .mockResolvedValue(
                    makeBankPage({ data: [makeBankQuestion('choice', {}, 1), makeBankQuestion('blank', {}, 3)] }),
                ),
            save: vi.fn().mockResolvedValue(saved),
        });
        setAssessmentsApi(api);
        const { wrapper } = await open(CHECK);

        expect(api.show).toHaveBeenCalledWith(
            INSTITUTE,
            ASSESSMENT_ASSIGNMENT_ID,
            ASSESSMENT_ID,
            expect.any(AbortSignal),
        );
        expect(wrapper.get('[data-testid="assessment-problems"]').text()).toContain('অন্তত ৩টি প্রশ্ন যোগ করুন।');
        expect(wrapper.get('[data-testid="assessment-problems"]').text()).toContain('খোলার ও শেষের তারিখ দিন।');
        expect(wrapper.text()).toContain('শিক্ষার্থীর নাম লিখবেন না');

        // The first bank question's lineage is already in the check.
        const adds = wrapper.findAll('[data-testid="bank-add"]');
        expect(adds[0]!.text()).toBe('যোগ হয়েছে');
        await adds[1]!.trigger('click');
        expect(wrapper.findAll('[data-testid="assessment-item"]')).toHaveLength(3);
        await wrapper.findAll('[data-testid="assessment-item"]')[2]!.get('[data-move="-1"]').trigger('click');
        expect(wrapper.text()).toContain('সংরক্ষণ না করা পরিবর্তন আছে।');

        await wrapper.get('[data-testid="builder-opens-on"]').setValue('২০২৬-১০-০৩');
        await wrapper.get('[data-testid="builder-closes-on"]').setValue('2026-10-05');
        await wrapper.get('[data-testid="builder-save"]').trigger('click');
        await settle();

        expect(api.save).toHaveBeenCalledWith(INSTITUTE, ASSESSMENT_ASSIGNMENT_ID, ASSESSMENT_ID, {
            version: 1,
            title: 'যুক্তবর্ণের ছোট যাচাই',
            delivery: 'in_app',
            opens_on: '2026-10-03',
            closes_on: '2026-10-05',
            question_ids: [bankQuestionId(1), bankQuestionId(3), bankQuestionId(2)],
        });
        expect(wrapper.text()).toContain('খসড়া সংরক্ষণ হয়েছে।');
        expect(wrapper.find('[data-testid="assessment-problems"]').exists()).toBe(false);
    });

    it('takes the new version of an outdated question by saving its current id', async () => {
        const draft = makeTeacherAssessment({
            items: [makeTeacherAssessmentItem(1, { outdated: true, current_question_id: bankQuestionId(7) })],
            problems: [
                makeAssessmentProblem({
                    code: 'question_outdated',
                    position: 1,
                    current_question_id: bankQuestionId(7),
                }),
            ],
        });
        const api = fakeAssessmentsApi({
            show: vi.fn().mockResolvedValue(draft),
            bank: vi.fn().mockResolvedValue(makeBankPage()),
            save: vi.fn().mockResolvedValue(makeTeacherAssessment({ version: 2 })),
        });
        setAssessmentsApi(api);
        const { wrapper } = await open(CHECK);

        expect(wrapper.text()).toContain('প্রশ্ন ১-এর নতুন সংস্করণ এসেছে।');
        await wrapper.get('[data-testid="item-replace"]').trigger('click');
        await settle();

        expect(api.save.mock.calls[0]![3]).toMatchObject({ version: 1, question_ids: [bankQuestionId(7)] });
    });

    it('publishes after a confirmation and shows problems the server still finds', async () => {
        const ready = makeTeacherAssessment({ problems: [] });
        const refusal = apiError(422, 'assessment.incomplete', {
            problems: [{ code: 'opens_in_past', position: null, current_question_id: null }],
        });
        const api = fakeAssessmentsApi({
            show: vi.fn().mockResolvedValue(ready),
            bank: vi.fn().mockResolvedValue(makeBankPage()),
            publish: vi
                .fn()
                .mockRejectedValueOnce(refusal)
                .mockResolvedValueOnce(
                    makeTeacherAssessment({
                        version: 2,
                        status: 'published',
                        phase: 'open',
                        problems: [],
                        allowed_actions: {
                            save: false,
                            publish: false,
                            close: true,
                            cancel: true,
                            enter_marks: false,
                            results: true,
                            print: true,
                        },
                    }),
                ),
        });
        setAssessmentsApi(api);
        const { wrapper } = await open(CHECK);

        await wrapper.get('[data-testid="builder-publish"]').trigger('click');
        expect(wrapper.get('[role="dialog"]').text()).toContain('প্রকাশের পর প্রশ্ন আর বদলানো যাবে না।');
        await wrapper.get('[role="dialog"] form').trigger('submit');
        await settle();

        expect(api.publish).toHaveBeenCalledWith(INSTITUTE, ASSESSMENT_ASSIGNMENT_ID, ASSESSMENT_ID, { version: 1 });
        expect(wrapper.get('[data-testid="assessment-error"]').text()).toBe('প্রকাশের আগে তালিকার বিষয়গুলো ঠিক করুন।');
        expect(wrapper.get('[data-testid="assessment-problems"]').text()).toContain(
            'খোলার তারিখ আজ বা পরের কোনো দিন দিন।',
        );

        await wrapper.get('[data-testid="builder-publish"]').trigger('click');
        await wrapper.get('[role="dialog"] form').trigger('submit');
        await settle();

        expect(wrapper.text()).toContain('যাচাইটি প্রকাশিত হয়েছে।');
        expect(wrapper.find('[data-testid="builder-save"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="question-picker"]').exists()).toBe(false);
        expect(wrapper.text()).toContain('প্রকাশিত যাচাইয়ের প্রশ্ন আর বদলানো যায় না।');
        expect(wrapper.get('[data-testid="check-results"]').attributes('href')).toBe(`${CHECK}/results`);
    });

    it('asks to save before publishing unsaved changes', async () => {
        const api = fakeAssessmentsApi({
            show: vi.fn().mockResolvedValue(makeTeacherAssessment({ problems: [] })),
            bank: vi.fn().mockResolvedValue(makeBankPage()),
        });
        setAssessmentsApi(api);
        const { wrapper } = await open(CHECK);

        await wrapper.get('[data-testid="builder-title"]').setValue('নতুন শিরোনাম');
        await wrapper.get('[data-testid="builder-publish"]').trigger('click');

        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
        expect(wrapper.get('[data-testid="assessment-error"]').text()).toBe('প্রকাশের আগে পরিবর্তনগুলো সংরক্ষণ করুন।');
        expect(api.publish).not.toHaveBeenCalled();
    });

    it('closes a published paper check after the pinned confirmation, offering marks and both prints', async () => {
        const published = makeTeacherAssessment({
            delivery: 'paper',
            status: 'published',
            phase: 'open',
            opens_on: '2026-10-03',
            closes_on: '2026-10-05',
            problems: [],
            participation: makeParticipation({ entered: 1, not_entered: 11 }),
            allowed_actions: {
                save: false,
                publish: false,
                close: true,
                cancel: false,
                enter_marks: true,
                results: true,
                print: true,
            },
        });
        const api = fakeAssessmentsApi({
            show: vi.fn().mockResolvedValue(published),
            close: vi.fn().mockResolvedValue({
                ...published,
                version: 2,
                status: 'closed',
                phase: 'closed',
                allowed_actions: { ...published.allowed_actions, close: false, enter_marks: false },
            }),
        });
        setAssessmentsApi(api);
        const { wrapper } = await open(CHECK);

        expect(wrapper.get('[data-testid="check-participation"]').text()).toContain('তোলা হয়েছে: ১ জন');
        expect(wrapper.get('[data-testid="check-participation"]').text()).toContain('অনুপস্থিত: ০ জন');
        expect(wrapper.get('[data-testid="check-marks"]').text()).toBe('নম্বর তুলুন');
        expect(wrapper.get('[data-testid="check-print-questions"]').attributes('href')).toBe(
            `${CHECK}/print/questions`,
        );
        expect(wrapper.get('[data-testid="check-print-key"]').attributes('href')).toBe(`${CHECK}/print/key`);
        expect(wrapper.find('[data-testid="check-cancel"]').exists()).toBe(false);

        await wrapper.get('[data-testid="check-close"]').trigger('click');
        expect(wrapper.get('[role="dialog"]').text()).toContain('বন্ধ করলে আর উত্তর বা নম্বর তোলা যাবে না');
        await wrapper.get('[role="dialog"] form').trigger('submit');
        await settle();

        expect(api.close).toHaveBeenCalledWith(INSTITUTE, ASSESSMENT_ASSIGNMENT_ID, ASSESSMENT_ID, { version: 1 });
        expect(wrapper.text()).toContain('যাচাইটি বন্ধ হয়েছে।');
        expect(wrapper.find('[data-testid="check-close"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="check-marks"]').exists()).toBe(false);
    });

    it('reloads the check when another teacher changed it meanwhile', async () => {
        const show = vi
            .fn()
            .mockResolvedValueOnce(makeTeacherAssessment({ problems: [] }))
            .mockResolvedValueOnce(makeTeacherAssessment({ version: 3, title: 'অন্য শিক্ষকের শিরোনাম', problems: [] }));
        const api = fakeAssessmentsApi({
            show,
            bank: vi.fn().mockResolvedValue(makeBankPage()),
            save: vi.fn().mockRejectedValue(apiError(409, 'resource.conflict')),
        });
        setAssessmentsApi(api);
        const { wrapper } = await open(CHECK);

        await wrapper.get('[data-testid="builder-title"]').setValue('আমার শিরোনাম');
        await wrapper.get('[data-testid="builder-save"]').trigger('click');
        await settle();

        expect(show).toHaveBeenCalledTimes(2);
        expect(wrapper.get('[data-testid="assessment-error"]').text()).toBe(
            'এর মধ্যে অন্য কেউ যাচাইটি বদলেছেন। সর্বশেষ অবস্থা দেখানো হলো; আবার চেষ্টা করুন।',
        );
        expect((wrapper.get('[data-testid="builder-title"]').element as HTMLInputElement).value).toBe(
            'অন্য শিক্ষকের শিরোনাম',
        );
    });

    it('warns before leaving a draft with unsaved changes', async () => {
        setAssessmentsApi(
            fakeAssessmentsApi({
                show: vi.fn().mockResolvedValue(makeTeacherAssessment()),
                bank: vi.fn().mockResolvedValue(makeBankPage()),
                list: vi.fn().mockResolvedValue(makePage([], {})),
            }),
        );
        const confirm = vi.spyOn(window, 'confirm').mockReturnValueOnce(false).mockReturnValueOnce(true);
        const { wrapper, router } = await open(CHECK);

        await wrapper.get('[data-testid="builder-title"]').setValue('বদলানো');
        await router.push(LIST);
        expect(confirm).toHaveBeenCalledWith('সংরক্ষণ না করা পরিবর্তন আছে। তবুও পাতা ছেড়ে যাবেন?');
        expect(router.currentRoute.value.name).toBe('instructor-assessment');

        await router.push(LIST);
        expect(router.currentRoute.value.name).toBe('instructor-assessments');
    });

    it('shows results: participation, letters with mistakes, mistakes with names, children in roll order', async () => {
        const api = fakeAssessmentsApi({ results: vi.fn().mockResolvedValue(makeAssessmentResults()) });
        setAssessmentsApi(api);
        const { wrapper } = await open(`${CHECK}/results`);

        expect(api.results).toHaveBeenCalledWith(
            INSTITUTE,
            ASSESSMENT_ASSIGNMENT_ID,
            ASSESSMENT_ID,
            expect.any(AbortSignal),
        );
        expect(wrapper.get('h1').text()).toBe('ফলাফল — যুক্তবর্ণের ছোট যাচাই');
        expect(wrapper.get('[data-testid="results-participation"]').text()).toContain('তোলা হয়েছে: ২ জন');
        expect(wrapper.findAll('[data-testid="letter-distribution"]')).toHaveLength(2);
        expect(wrapper.get('[data-testid="results-misconceptions"]').text()).toContain(
            `১ জন: ${makeStudentRef(1).display_name}`,
        );
        const children = wrapper.findAll('[data-testid="result-child"]');
        expect(children.map((row) => row.get('th').text())).toEqual(
            [1, 2, 3, 4].map((n) => makeStudentRef(n).display_name),
        );
        expect(children[0]!.text()).toContain('২টির মধ্যে ০টি');
        expect(children[2]!.text()).toContain('অনুপস্থিত');
        expect(children[3]!.text()).toContain('তোলা হয়নি');
        expect(wrapper.text()).not.toMatch(/গড়|শতাংশ|%/);
        expect(wrapper.find('[aria-sort]').exists()).toBe(false);
        expect(rosterEnrollmentId(1)).toHaveLength(26);
    });

    it('explains results of a draft with the class-check wording', async () => {
        setAssessmentsApi(
            fakeAssessmentsApi({
                results: vi.fn().mockRejectedValue(apiError(409, 'assessment.invalid_transition', { status: 'draft' })),
            }),
        );
        const { wrapper } = await open(`${CHECK}/results`);

        expect(wrapper.find('[data-testid="result-child"]').exists()).toBe(false);
        expect(wrapper.find('.panel-alert').exists()).toBe(true);
    });
});
