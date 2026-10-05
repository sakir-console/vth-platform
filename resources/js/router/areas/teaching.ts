import type { RouteRecordRaw } from 'vue-router';

import { instituteMeta, ULID } from '../meta';

/**
 * The teacher's class insights and class checks (Phase 5, §9.1), each under
 * one of the instructor's own classes. Navigation only: the API re-resolves
 * the assignment and the permission on every request (404 for a class that is
 * not the instructor's, D-212, D-234).
 */
const base = `/instructor/:instituteId(${ULID})/classes/:assignmentId(${ULID})`;
const insights = instituteMeta('institute.class_insights.view', 'instructorPanel');
const checks = instituteMeta('institute.assessments.manage', 'instructorPanel');

export const routes: RouteRecordRaw[] = [
    {
        path: `${base}/insights`,
        name: 'instructor-class-insights',
        component: () => import('@/pages/instructor/InstructorClassInsightsPage.vue'),
        meta: insights,
    },
    {
        path: `${base}/insights/students/:enrollmentId(${ULID})`,
        name: 'instructor-student-insight',
        component: () => import('@/pages/instructor/InstructorStudentInsightPage.vue'),
        meta: insights,
    },
    {
        path: `${base}/misconceptions/:misconceptionId(${ULID})/practice-sheet`,
        name: 'instructor-practice-sheet',
        component: () => import('@/pages/instructor/InstructorPracticeSheetPage.vue'),
        meta: insights,
    },
    {
        path: `${base}/assessments`,
        name: 'instructor-assessments',
        component: () => import('@/pages/instructor/InstructorAssessmentsPage.vue'),
        meta: checks,
    },
    {
        path: `${base}/assessments/:assessmentId(${ULID})`,
        name: 'instructor-assessment',
        component: () => import('@/pages/instructor/InstructorAssessmentPage.vue'),
        meta: checks,
    },
    {
        path: `${base}/assessments/:assessmentId(${ULID})/results`,
        name: 'instructor-assessment-results',
        component: () => import('@/pages/instructor/InstructorAssessmentResultsPage.vue'),
        meta: checks,
    },
    {
        // Query `enrollment` (a ULID) opens that child's sheet; anything else shows the roster.
        path: `${base}/assessments/:assessmentId(${ULID})/marks`,
        name: 'instructor-assessment-marks',
        component: () => import('@/pages/instructor/InstructorPaperMarksPage.vue'),
        meta: checks,
    },
    {
        path: `${base}/assessments/:assessmentId(${ULID})/print/:copy(questions|key)`,
        name: 'instructor-assessment-print',
        component: () => import('@/pages/instructor/InstructorAssessmentPrintPage.vue'),
        meta: checks,
    },
];
