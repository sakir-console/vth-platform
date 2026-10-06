import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { RouterView } from 'vue-router';

import type { Me } from '@/api/auth';
import { setAcademicApi } from '@/composables/useAcademicApi';
import { setAssessmentsApi } from '@/composables/useAssessmentsApi';
import { setInsightsApi } from '@/composables/useInsightsApi';
import { installAuthGuards } from '@/router/guards';
import { setAuthApi } from '@/stores/auth';
import { ASSIGNMENT_ID as MY_CLASS_ID, fakeAcademicApi, makeMyClass } from '@/test-utils/academics';
import {
    ASSESSMENT_ASSIGNMENT_ID,
    ASSESSMENT_INSTITUTE_ID,
    fakeAssessmentsApi,
    makeAssignmentRef,
    makePracticeSheet,
    makeStudentRef,
    rosterEnrollmentId,
} from '@/test-utils/assessments';
import { apiError, fakeAuthApi, makeMe } from '@/test-utils/auth';
import {
    fakeInsightsApi,
    makeClassInsights,
    makeConceptInsight,
    makeInsightStudentRow,
    makeStudentInsight,
} from '@/test-utils/insights';
import { fixtureId } from '@/test-utils/library';
import { MISCONCEPTION_ID } from '@/test-utils/learning';
import { mountWithApp } from '@/test-utils/mount';

// Loaded ahead, so a navigation in a test never waits for the page module to be transformed.
import '../InstructorClassInsightsPage.vue';
import '../InstructorClassesPage.vue';
import '../InstructorPracticeSheetPage.vue';
import '../InstructorStudentInsightPage.vue';

const Root = defineComponent({ render: () => h(RouterView) });
const INSTITUTE = ASSESSMENT_INSTITUTE_ID;
const I = `/instructor/${INSTITUTE}/classes/${ASSESSMENT_ASSIGNMENT_ID}`;
const INSIGHTS = 'institute.class_insights.view';
const MANAGE = 'institute.assessments.manage';

function instructorMe(keys: string[], paused: string[] = [], disabled: string[] = [], neverEnabled: string[] = []): Me {
    return makeMe({
        contexts: [
            {
                type: 'institute',
                key: `institute:${INSTITUTE}`,
                institute_id: INSTITUTE,
                membership_id: fixtureId('MBR'),
                institute_name: 'রূপনগর',
                institute_name_en: null,
                roles: ['instructor'],
                disabled_features: disabled,
                paused_permissions: paused,
                never_enabled_features: neverEnabled,
            },
        ] as Me['contexts'],
        permissions: [{ scope: 'institute', institute_id: INSTITUTE, keys }],
    });
}

const teacher = instructorMe([INSIGHTS, MANAGE, 'institute.assigned_classes.view', 'institute.assigned_content.view']);

async function open(path: string, me: Me = teacher, locale: 'bn' | 'en' = 'bn') {
    setAuthApi(fakeAuthApi({ me: vi.fn().mockResolvedValue(me) }));
    const mounted = mountWithApp(Root, { locale, attachTo: document.body });
    installAuthGuards(mounted.router, mounted.pinia);
    await mounted.router.push(path);
    await flushPromises();
    await flushPromises();

    return mounted;
}

describe('teacher class insights', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
    });

    afterEach(() => {
        setInsightsApi(null);
        setAssessmentsApi(null);
        setAcademicApi(null);
        vi.restoreAllMocks();
        document.body.innerHTML = '';
    });

    it('shows the notice, data_since, the class facts and the four sections, children in roll order', async () => {
        const insights = makeClassInsights({
            students: [
                makeInsightStudentRow(1),
                makeInsightStudentRow(2, { needs_help: true, active_days: 0 }),
                makeInsightStudentRow(3),
            ],
            concepts: [makeConceptInsight({ struggling_ids: [rosterEnrollmentId(2), rosterEnrollmentId(1)] })],
        });
        const api = fakeInsightsApi({ classInsights: vi.fn().mockResolvedValue(insights) });
        setInsightsApi(api);
        const { wrapper } = await open(`${I}/insights`);

        expect(api.classInsights).toHaveBeenCalledWith(INSTITUTE, ASSESSMENT_ASSIGNMENT_ID, expect.any(AbortSignal));
        const subject = makeAssignmentRef().subject.name;
        expect(wrapper.get('h1').text()).toBe(`${subject} · ক শাখা — শেখার চিত্র`);
        expect(wrapper.get('[data-testid="insights-notice"]').text()).toContain(
            'এই তথ্য শুধু আপনার এই শ্রেণির জন্য। প্রতিটি শিশুকে আলাদাভাবে দেখানো হয়, রোল নম্বরের ক্রমে। আপনার প্রতিটি দেখা লিপিবদ্ধ থাকে।',
        );
        expect(wrapper.get('[data-testid="data-since"]').text()).toMatch(/^তথ্য .*২০২৬ থেকে$/);
        expect(wrapper.text()).toContain('পড়ার দিন: গত ১৪ দিন · ভুল ও ‘বুঝিনি’: গত ২৮ দিন');
        expect(wrapper.findAll('.insight-toc a').map((link) => link.attributes('href'))).toEqual([
            '#needs-help',
            '#where-stuck',
            '#mistakes',
            '#stuck-spots',
        ]);
        expect(wrapper.findAll('h2').map((heading) => heading.text())).toEqual([
            'যাদের একটু সাহায্য দরকার',
            'কোন ধারণায় আটকে আছে',
            'বারবার ফিরে আসা ভুল',
            'যে পাঠে বেশি ‘বুঝিনি’',
        ]);

        const needing = wrapper.findAll('[data-testid="needs-help-row"] th[scope="row"]').map((cell) => cell.text());
        expect(needing).toEqual([makeStudentRef(1).display_name, makeStudentRef(2).display_name]);
        expect(wrapper.get('[data-testid="others-on-track"]').text()).toBe('আর ১ জন ঠিকঠাক এগোচ্ছে');
        expect(wrapper.get('[data-testid="foundation-hint"]').text()).toBe('আগে দেখে নিন: নামতা — ১ জন');

        // The struggling names follow the server's order exactly.
        await wrapper.get('[data-testid="struggling-toggle"]').trigger('click');
        expect(wrapper.findAll('[data-testid="struggling-names"] a').map((link) => link.text())).toEqual([
            makeStudentRef(2).display_name,
            makeStudentRef(1).display_name,
        ]);
        expect(wrapper.get('[data-testid="misconception-group"]').text()).toContain('১ জনের বারবার হচ্ছে');
        expect(wrapper.get('[data-testid="stuck-spot"]').text()).toContain('৫ জন শিক্ষার্থী · ৯ বার');
        // No sort control anywhere on the page.
        expect(wrapper.find('select').exists()).toBe(false);
        expect(wrapper.find('[aria-sort]').exists()).toBe(false);
        expect(wrapper.text()).not.toMatch(/তারকা|ব্যাজ|স্ট্রিক/);
        // The checks of the class are one link away for a teacher who may manage them.
        expect(wrapper.find(`a[href="${I}/assessments"]`).exists()).toBe(true);
    });

    it('says so when nothing has been learned yet, and explains a paused learning feature', async () => {
        const quiet = makeClassInsights({
            learning_paused: true,
            students: [
                makeInsightStudentRow(1, {
                    needs_help: false,
                    active_days: 0,
                    struggling: [],
                    struggling_count: 0,
                    recurring: [],
                    recurring_count: 0,
                }),
            ],
            concepts: [
                makeConceptInsight({
                    counts: { not_started: 1, learning: 0, provisional: 0, mastered: 0, struggling: 0 },
                    struggling_ids: [],
                    foundation_hint: null,
                }),
            ],
            misconceptions: [],
            stuck_spots: [],
        });
        setInsightsApi(fakeInsightsApi({ classInsights: vi.fn().mockResolvedValue(quiet) }));
        const { wrapper } = await open(`${I}/insights`);

        expect(wrapper.get('[data-testid="insights-empty"]').text()).toBe(
            'শিশুরা এখনো পাঠ শুরু করেনি। কাগজের একটি যাচাইও এখানে কারা কোথায় আটকে আছে দেখাবে।',
        );
        expect(wrapper.get('[data-testid="learning-paused"]').text()).toContain('এখন বন্ধ আছে');
        expect(wrapper.text()).toContain('গত ২৮ দিনে কোনো ভুলের ধরন দেখা যায়নি।');
    });

    it('explains a class subject without a published curriculum', async () => {
        setInsightsApi(
            fakeInsightsApi({
                classInsights: vi
                    .fn()
                    .mockResolvedValue(
                        makeClassInsights({ curriculum_available: false, concepts: [], misconceptions: [] }),
                    ),
            }),
        );
        const { wrapper } = await open(`${I}/insights`);

        expect(wrapper.get('[data-testid="no-curriculum"]').text()).toBe(
            'এই বিষয়ের পাঠ্যক্রম এখনো প্রকাশিত হয়নি, তাই ধারণা ও ভুলের তালিকা দেখানো যাচ্ছে না।',
        );
    });

    it('shows the standard not-found state for a class the teacher may not see (D-234)', async () => {
        setInsightsApi(
            fakeInsightsApi({
                classInsights: vi.fn().mockRejectedValue(apiError(404, 'resource.not_found')),
            }),
        );
        const { wrapper } = await open(`${I}/insights`);

        expect(wrapper.text()).toContain('পাওয়া যায়নি');
        expect(wrapper.find('[data-testid="insights-notice"]').exists()).toBe(false);
    });

    it('shows one child: concept states in words, mistakes, study days and checks, never rewards', async () => {
        const api = fakeInsightsApi({ studentInsight: vi.fn().mockResolvedValue(makeStudentInsight()) });
        setInsightsApi(api);
        const { wrapper } = await open(`${I}/insights/students/${rosterEnrollmentId(1)}`);

        expect(api.studentInsight).toHaveBeenCalledWith(
            INSTITUTE,
            ASSESSMENT_ASSIGNMENT_ID,
            rosterEnrollmentId(1),
            expect.any(AbortSignal),
        );
        expect(wrapper.get('h1').text()).toBe('রিয়া — শেখার চিত্র');
        expect(wrapper.get('[data-testid="student-roll"]').text()).toBe('রোল 1');
        expect(wrapper.find('[data-testid="data-since"]').exists()).toBe(true);
        expect(wrapper.findAll('[data-testid="student-concepts"] caption').map((caption) => caption.text())).toEqual([
            'এই শ্রেণির ধারণা',
            'আগের শ্রেণির ভিত্তি ধারণা',
        ]);
        expect(wrapper.findAll('[data-state]').map((badge) => badge.text())).toEqual(['সাহায্য দরকার', 'পেরেছে']);
        expect(wrapper.get('[data-testid="student-mistake"]').text()).toContain('বারবার ফিরে আসছে');
        expect(wrapper.get('[data-testid="student-mistake"]').text()).toContain('২ দিন দেখা গেছে');
        expect(wrapper.get('[data-testid="student-in-tests"]').text()).toContain('১টি যাচাইয়ে');
        expect(wrapper.findAll('[data-testid="study-days"] li')).toHaveLength(14);
        expect(wrapper.get('[data-testid="study-days"]').text()).toContain('১৪ দিনের মধ্যে ৫ দিন পড়েছে');
        expect(wrapper.text()).toContain('এই বিষয়ে শেষ করা পাঠ: ২টি');
        expect(wrapper.get('[data-testid="student-assessment-row"]').text()).toContain('৪টির মধ্যে ৩টি');
        expect(wrapper.text()).not.toMatch(/তারকা|ব্যাজ|স্ট্রিক|উত্তর দিয়েছে/);
        expect(wrapper.find('textarea').exists()).toBe(false);
        expect(wrapper.find('input').exists()).toBe(false);
    });

    it('prints a practice sheet only when asked: questions first, then the key, no child data', async () => {
        const print = vi.fn();
        vi.stubGlobal('print', print);
        const api = fakeAssessmentsApi({ practiceSheet: vi.fn().mockResolvedValue(makePracticeSheet()) });
        setAssessmentsApi(api);
        const { wrapper } = await open(`${I}/misconceptions/${MISCONCEPTION_ID}/practice-sheet`);

        expect(api.practiceSheet).toHaveBeenCalledWith(
            INSTITUTE,
            ASSESSMENT_ASSIGNMENT_ID,
            MISCONCEPTION_ID,
            expect.any(AbortSignal),
        );
        const sheets = wrapper.findAll('[data-testid="print-sheet"]');
        expect(sheets.map((sheet) => sheet.attributes('data-copy'))).toEqual(['questions', 'key']);
        expect(sheets[0]!.find('[data-testid="print-answer"]').exists()).toBe(false);
        expect(sheets[0]!.text()).toContain('নাম:');
        expect(sheets[1]!.findAll('[data-testid="print-answer"]')).toHaveLength(2);
        expect(print).not.toHaveBeenCalled();

        await wrapper.get('[data-testid="print-button"]').trigger('click');
        expect(print).toHaveBeenCalledTimes(1);
        expect(wrapper.text()).not.toContain(makeStudentRef(1).display_name);
    });
});

describe('the teacher’s class list links (§9.2)', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
    });

    afterEach(() => {
        setAcademicApi(null);
        document.body.innerHTML = '';
    });

    const classes = () =>
        fakeAcademicApi({
            myClasses: vi.fn().mockResolvedValue({ session: null, classes: [makeMyClass()] }),
        });

    it('links insights and checks per permission', async () => {
        setAcademicApi(classes());
        const { wrapper } = await open(`/instructor/${INSTITUTE}/classes`);
        const base = `/instructor/${INSTITUTE}/classes/${MY_CLASS_ID}`;

        expect(wrapper.get('[data-testid="class-insights-link"]').attributes('href')).toBe(`${base}/insights`);
        expect(wrapper.get('[data-testid="class-insights-link"]').text()).toBe('শ্রেণির শেখার চিত্র');
        expect(wrapper.get('[data-testid="class-checks-link"]').attributes('href')).toBe(`${base}/assessments`);
        expect(wrapper.find('[data-testid="class-tool-paused"]').exists()).toBe(false);
    });

    it('hides a tool without its permission and explains a paused one (D-101)', async () => {
        setAcademicApi(classes());
        const paused = instructorMe(['institute.assigned_classes.view', MANAGE], [INSIGHTS], ['class_insights']);
        const { wrapper } = await open(`/instructor/${INSTITUTE}/classes`, paused);

        expect(wrapper.find('[data-testid="class-insights-link"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="class-checks-link"]').exists()).toBe(true);
        expect(wrapper.get('[data-testid="class-tool-paused"]').text()).toContain('শ্রেণির শেখার চিত্র');
    });

    it('announces nothing for tools never switched on at the institute (the default, O-11)', async () => {
        setAcademicApi(classes());
        const defaults = instructorMe(
            ['institute.assigned_classes.view'],
            [INSIGHTS, MANAGE],
            ['learning', 'class_insights', 'assessments'],
            ['learning', 'class_insights', 'assessments'],
        );
        const { wrapper } = await open(`/instructor/${INSTITUTE}/classes`, defaults);

        expect(wrapper.find('[data-testid="class-insights-link"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="class-checks-link"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="class-tool-paused"]').exists()).toBe(false);
        expect(wrapper.text()).not.toContain('অপেক্ষমাণ আবেদন');
    });

    it('links both tools from the roster too', async () => {
        setAcademicApi(
            fakeAcademicApi({
                myClassStudents: vi.fn().mockResolvedValue({
                    data: [],
                    meta: {
                        current_page: 1,
                        last_page: 1,
                        per_page: 20,
                        total: 0,
                        from: null,
                        to: null,
                        section: { id: fixtureId('SCTN'), name: 'ক' },
                        class: { level: makeAssignmentRef().level },
                        subject: makeAssignmentRef().subject,
                    },
                }),
            }),
        );
        const { wrapper } = await open(I);

        expect(wrapper.get('[data-testid="class-insights-link"]').attributes('href')).toBe(`${I}/insights`);
        expect(wrapper.get('[data-testid="class-checks-link"]').attributes('href')).toBe(`${I}/assessments`);
    });
});
