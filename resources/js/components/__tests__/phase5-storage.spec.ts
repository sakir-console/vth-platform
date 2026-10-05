import { describe, expect, it } from 'vitest';

/**
 * No child data in browser storage (§9.7): teachers mark on shared school
 * phones, so no Phase 5 page, component or composable may touch
 * localStorage, sessionStorage or IndexedDB. Unsaved marks live in component
 * memory only. Tests are excluded, since they name the patterns they look for.
 */
const SOURCES = import.meta.glob<string>(
    [
        '../../pages/instructor/**/*.{vue,ts}',
        '../../pages/institute/**/*.{vue,ts}',
        '../insights/**/*.{vue,ts}',
        '../assessment/**/*.{vue,ts}',
        '../../composables/{useAssessmentsApi,useInsightsApi}.ts',
        '../learning/{AttemptPlayer,WeeklySummaryCard}.vue',
        '../../pages/student/{StudentAssessmentsPage,StudentAssessmentPage}.vue',
        '../../utils/assessments.ts',
    ],
    { eager: true, query: '?raw', import: 'default' },
);

const FORBIDDEN: [string, RegExp][] = [
    ['localStorage', /\blocalStorage\b/],
    ['sessionStorage', /\bsessionStorage\b/],
    ['indexedDB', /\bindexedDB\b/i],
    ['caches', /\bcaches\s*\.\s*open\b/],
    ['document.cookie', /\bdocument\s*\.\s*cookie\b/],
];

/** Every file the scan must cover (§9.7), so a moved or renamed file cannot slip out of it. */
const REQUIRED = [
    '/pages/instructor/InstructorClassInsightsPage.vue',
    '/pages/instructor/InstructorStudentInsightPage.vue',
    '/pages/instructor/InstructorPracticeSheetPage.vue',
    '/pages/instructor/InstructorAssessmentsPage.vue',
    '/pages/instructor/InstructorAssessmentPage.vue',
    '/pages/instructor/InstructorAssessmentResultsPage.vue',
    '/pages/instructor/InstructorPaperMarksPage.vue',
    '/pages/instructor/InstructorAssessmentPrintPage.vue',
    '/pages/institute/InstituteLearningOverviewPage.vue',
    '/pages/institute/InstituteAssessmentsPage.vue',
    '/insights/StateCounts.vue',
    '/insights/CountBand.vue',
    '/insights/MisconceptionGroup.vue',
    '/insights/NeedsHelpList.vue',
    '/insights/StuckSpots.vue',
    '/assessment/PaperSheetForm.vue',
    '/assessment/QuestionPicker.vue',
    '/assessment/PrintSheet.vue',
    '/composables/useAssessmentsApi.ts',
    '/composables/useInsightsApi.ts',
    '/learning/AttemptPlayer.vue',
    '/learning/WeeklySummaryCard.vue',
    '/pages/student/StudentAssessmentsPage.vue',
    '/pages/student/StudentAssessmentPage.vue',
];

describe('Phase 5 browser storage', () => {
    const files = Object.entries(SOURCES).filter(
        ([path]) => !path.includes('/__tests__/') && !path.endsWith('.spec.ts'),
    );

    it('scans every Phase 5 staff, learner-check and guardian-summary file', () => {
        const paths = files.map(([path]) => path);

        for (const required of REQUIRED) {
            expect(
                paths.some((path) => path.endsWith(required)),
                required,
            ).toBe(true);
        }
    });

    it('never writes to or reads from browser storage', () => {
        const hits = files.flatMap(([path, source]) =>
            FORBIDDEN.filter(([, pattern]) => pattern.test(source)).map(([name]) => `${path}: ${name}`),
        );

        expect(hits).toEqual([]);
    });

    it('keeps no response in a module-level cache: the composables return the API client only', () => {
        for (const [path, source] of files.filter(([file]) => /use(Assessments|Insights)Api\.ts$/.test(file))) {
            const moduleState = source.match(/^(let|const|var)\s+\w+/gm) ?? [];

            expect(moduleState, path).toEqual(['let current']);
            expect(source, path).toMatch(/current \?\?= create(Assessments|Insights)Api\(api\)/);
        }
    });

    it('would catch each storage call', () => {
        expect(FORBIDDEN.some(([, pattern]) => pattern.test('window.localStorage.setItem("x", "y")'))).toBe(true);
        expect(FORBIDDEN.some(([, pattern]) => pattern.test('sessionStorage.getItem("marks")'))).toBe(true);
        expect(FORBIDDEN.some(([, pattern]) => pattern.test('indexedDB.open("vth")'))).toBe(true);
        expect(FORBIDDEN.some(([, pattern]) => pattern.test('const stored = marks.value'))).toBe(false);
    });
});
