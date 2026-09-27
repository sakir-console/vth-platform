import type { RouteRecordRaw } from 'vue-router';

import { instituteMeta, ULID } from '../meta';

/**
 * The read-only lesson library (Phase 3, F2): the Institute Admin's class
 * subjects, and an instructor's own active classes.
 */
export const routes: RouteRecordRaw[] = [
    {
        path: `/institute/:instituteId(${ULID})/library`,
        name: 'institute-library',
        component: () => import('@/pages/institute/InstituteLibraryPage.vue'),
        meta: instituteMeta('institute.content_library.view', 'institutePanel'),
    },
    {
        path: `/institute/:instituteId(${ULID})/library/:classSubjectId(${ULID})`,
        name: 'institute-library-subject',
        component: () => import('@/pages/library/LibrarySubjectPage.vue'),
        props: { mode: 'institute' },
        meta: instituteMeta('institute.content_library.view', 'institutePanel'),
    },
    {
        path: `/institute/:instituteId(${ULID})/library/:classSubjectId(${ULID})/lessons/:contentId(${ULID})`,
        name: 'institute-library-lesson',
        component: () => import('@/pages/library/LibraryLessonPage.vue'),
        props: { mode: 'institute' },
        meta: instituteMeta('institute.content_library.view', 'institutePanel'),
    },
    {
        path: `/instructor/:instituteId(${ULID})/classes/:assignmentId(${ULID})/curriculum`,
        name: 'instructor-class-curriculum',
        component: () => import('@/pages/library/LibrarySubjectPage.vue'),
        props: { mode: 'instructor' },
        meta: instituteMeta('institute.assigned_content.view', 'instructorPanel'),
    },
    {
        path: `/instructor/:instituteId(${ULID})/classes/:assignmentId(${ULID})/lessons/:contentId(${ULID})`,
        name: 'instructor-class-lesson',
        component: () => import('@/pages/library/LibraryLessonPage.vue'),
        props: { mode: 'instructor' },
        meta: instituteMeta('institute.assigned_content.view', 'instructorPanel'),
    },
];
