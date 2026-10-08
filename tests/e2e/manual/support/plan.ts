/**
 * Every screenshot the manual's guides use (the shared spec's plan), by role;
 * `phone` marks those with a phone image as well: every screenshot of the
 * start, guardian and student guides, whose readers mostly use phones.
 */
export interface PlannedShot {
    id: string;
    phone?: boolean;
}

export const PLAN: Record<string, PlannedShot[]> = {
    start: [
        { id: 'login-guardian', phone: true },
        { id: 'login-student', phone: true },
        { id: 'staff-login', phone: true },
        { id: 'change-password', phone: true },
        { id: 'account', phone: true },
        { id: 'forgot-password', phone: true },
    ],
    guardian: [
        { id: 'guardian-register', phone: true },
        { id: 'guardian-apply-child', phone: true },
        { id: 'guardian-link-request', phone: true },
        { id: 'guardian-panel', phone: true },
        { id: 'guardian-child-week', phone: true },
        { id: 'guardian-set-child-password', phone: true },
    ],
    student: [
        { id: 'student-learn-home', phone: true },
        { id: 'student-subject', phone: true },
        { id: 'student-player-start', phone: true },
        { id: 'student-player', phone: true },
        { id: 'student-check-question', phone: true },
        { id: 'student-match-game', phone: true },
        { id: 'student-feedback', phone: true },
        { id: 'student-rewards', phone: true },
        { id: 'student-practice-offer', phone: true },
        { id: 'student-class-check', phone: true },
    ],
    instructor: [
        { id: 'instructor-apply' },
        { id: 'instructor-classes' },
        { id: 'instructor-class' },
        { id: 'instructor-check-builder' },
        { id: 'instructor-paper-marks', phone: true },
        { id: 'instructor-check-results' },
        { id: 'instructor-insights' },
        { id: 'instructor-child' },
    ],
    'institute-admin': [
        { id: 'institute-register' },
        { id: 'institute-overview' },
        { id: 'institute-applications' },
        { id: 'institute-members' },
        { id: 'institute-session' },
        { id: 'institute-enrolments' },
        { id: 'institute-assignments' },
        { id: 'institute-library' },
        { id: 'institute-learning-overview' },
        { id: 'institute-check-oversight' },
        { id: 'institute-features' },
    ],
    content: [
        { id: 'content-curricula' },
        { id: 'content-curriculum-editor' },
        { id: 'content-lesson-editor' },
        { id: 'content-slide-import' },
        { id: 'content-check-questions' },
        { id: 'content-preview' },
        { id: 'content-review-queue' },
        { id: 'content-media' },
    ],
    'global-admin': [
        { id: 'admin-institute-applications' },
        { id: 'admin-institute-application' },
        { id: 'admin-content-staff' },
        { id: 'admin-features' },
    ],
};

/** Whether the plan gives this id a phone image. */
export function plannedPhone(id: string): boolean {
    return Object.values(PLAN).some((shots) => shots.some((shot) => shot.id === id && shot.phone === true));
}
