import { flushPromises } from '@vue/test-utils';
import { beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { RouterView } from 'vue-router';

import type { Me } from '@/api/auth';
import { setAcademicApi } from '@/composables/useAcademicApi';
import { setLibraryApi } from '@/composables/useLibraryApi';
import { installAuthGuards } from '@/router/guards';
import { setAuthApi, useAuthStore } from '@/stores/auth';
import { fakeAcademicApi } from '@/test-utils/academics';
import { apiError, fakeAuthApi, makeMe } from '@/test-utils/auth';
import { INSTITUTE_ID } from '@/test-utils/institutes';
import {
    fakeLibraryApi,
    LESSON_CONTENT_ID,
    LIBRARY_ASSIGNMENT_ID,
    LIBRARY_CLASS_SUBJECT_ID,
    makeDelivery,
    makeLibraryRow,
    makeLibrarySubject,
} from '@/test-utils/library';
import { mountWithApp } from '@/test-utils/mount';

const Root = defineComponent({ render: () => h(RouterView) });
const MEMBERSHIP_ID = '01JKMEMBR00000000000000001';
const ADMIN_KEYS = ['institute.academic_structure.view', 'institute.content_library.view'];
const INSTRUCTOR_KEYS = ['institute.assigned_classes.view', 'institute.assigned_content.view'];

function context(roles: string[], extra: Record<string, unknown> = {}) {
    return {
        type: 'institute' as const,
        key: `institute:${INSTITUTE_ID}`,
        institute_id: INSTITUTE_ID,
        membership_id: MEMBERSHIP_ID,
        institute_name: 'রূপনগর',
        institute_name_en: null,
        roles,
        disabled_features: [] as string[],
        paused_permissions: [] as string[],
        ...extra,
    };
}

function account(roles: string[], keys: string[], extra: Record<string, unknown> = {}): Me {
    return makeMe({
        contexts: [context(roles, extra)],
        permissions: [{ scope: 'institute', institute_id: INSTITUTE_ID, keys }],
    });
}

/** Lets the lazily imported page resolve and its first load settle. */
async function settle(): Promise<void> {
    await flushPromises();
    await flushPromises();
}

/** Mounts the app with the real guards, so /me decides which pages open. */
async function open(path: string, me: Me, locale: 'bn' | 'en' = 'en') {
    setAuthApi(fakeAuthApi({ me: vi.fn().mockResolvedValue(me) }));
    const mounted = mountWithApp(Root, { locale, attachTo: document.body });
    installAuthGuards(mounted.router, mounted.pinia);
    await mounted.router.push(path);
    await settle();

    return mounted;
}

describe('lesson library pages', () => {
    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
        setLibraryApi(null);
        setAcademicApi(null);
        document.body.innerHTML = '';
    });

    it('lists the class subjects of the institute with their published textbooks', async () => {
        const api = fakeLibraryApi({
            librarySubjects: vi.fn().mockResolvedValue([
                makeLibraryRow(),
                makeLibraryRow({
                    class_subject: { ...makeLibraryRow().class_subject, id: '01JKCSVBJ00000000000000002' },
                    curriculum: null,
                }),
            ]),
        });
        setLibraryApi(api);
        const { wrapper } = await open(`/institute/${INSTITUTE_ID}/library`, account(['institute_admin'], ADMIN_KEYS));

        expect(api.librarySubjects).toHaveBeenCalledWith(INSTITUTE_ID, expect.any(AbortSignal));
        expect(wrapper.get('h1').text()).toBe('Lesson library');
        const link = wrapper.get(`a[href="/institute/${INSTITUTE_ID}/library/${LIBRARY_CLASS_SUBJECT_ID}"]`);
        expect(link.text()).toBe('Mathematics');
        expect(wrapper.text()).toContain('পরীক্ষামূলক গণিত');
        expect(wrapper.text()).toContain('2 lessons');
        expect(wrapper.text()).toContain('Not published yet');
        // The institute navigation offers the library once both features are on.
        expect(wrapper.get('.panel-nav').text()).toContain('Lesson library');
    });

    it('shows the curriculum tree and searches a textbook page kept in the address', async () => {
        const api = fakeLibraryApi({
            librarySubject: vi
                .fn()
                .mockResolvedValueOnce(makeLibrarySubject())
                .mockResolvedValueOnce(makeLibrarySubject({ textbook_page: 28 })),
        });
        setLibraryApi(api);
        const { wrapper, router } = await open(
            `/institute/${INSTITUTE_ID}/library/${LIBRARY_CLASS_SUBJECT_ID}`,
            account(['institute_admin'], ADMIN_KEYS),
        );

        expect(api.librarySubject).toHaveBeenCalledWith(
            INSTITUTE_ID,
            LIBRARY_CLASS_SUBJECT_ID,
            null,
            expect.any(AbortSignal),
        );
        expect(wrapper.get('h1').text()).toBe('Mathematics — Class 3');
        expect(wrapper.text()).toContain('Chapter 4: পরীক্ষামূলক অধ্যায় ৪');
        expect(wrapper.text()).toContain('পরীক্ষামূলক বিষয় ১');
        expect(wrapper.text()).toContain('Textbook problems: Page 28 · Problem 3');
        expect(wrapper.text()).toContain('Concept lessons');
        expect(wrapper.text()).toContain('Foundation concept (Class 2)');
        expect(
            wrapper
                .get(
                    `a[href="/institute/${INSTITUTE_ID}/library/${LIBRARY_CLASS_SUBJECT_ID}/lessons/${LESSON_CONTENT_ID}"]`,
                )
                .text(),
        ).toBe('পরীক্ষামূলক গুণের পাঠ');

        await wrapper.get('input[name="textbook_page"]').setValue('২৮');
        await wrapper.get('[data-testid="page-search"]').trigger('submit');
        await settle();

        expect(router.currentRoute.value.query.textbook_page).toBe('28');
        expect(api.librarySubject).toHaveBeenLastCalledWith(
            INSTITUTE_ID,
            LIBRARY_CLASS_SUBJECT_ID,
            28,
            expect.any(AbortSignal),
        );
        expect(wrapper.text()).toContain('Showing the topics, problems and lessons on page 28.');
    });

    it('says when nothing is on the searched page', async () => {
        const empty = makeLibrarySubject({ textbook_page: 400 });
        empty.curriculum!.chapters = [];
        empty.curriculum!.concept_lessons = [];
        setLibraryApi(fakeLibraryApi({ librarySubject: vi.fn().mockResolvedValue(empty) }));
        const { wrapper } = await open(
            `/institute/${INSTITUTE_ID}/library/${LIBRARY_CLASS_SUBJECT_ID}?textbook_page=400`,
            account(['institute_admin'], ADMIN_KEYS),
        );

        expect(wrapper.text()).toContain('No topic, problem or lesson was found on page 400.');
    });

    it('opens a lesson with its variants', async () => {
        const api = fakeLibraryApi({ libraryLesson: vi.fn().mockResolvedValue(makeDelivery()) });
        setLibraryApi(api);
        const { wrapper } = await open(
            `/institute/${INSTITUTE_ID}/library/${LIBRARY_CLASS_SUBJECT_ID}/lessons/${LESSON_CONTENT_ID}`,
            account(['institute_admin'], ADMIN_KEYS),
        );

        expect(api.libraryLesson).toHaveBeenCalledWith(
            INSTITUTE_ID,
            LIBRARY_CLASS_SUBJECT_ID,
            LESSON_CONTENT_ID,
            expect.any(AbortSignal),
        );
        expect(wrapper.get('h1').text()).toBe('Lesson');
        expect(wrapper.get('article h2').text()).toBe('পরীক্ষামূলক গুণের পাঠ');
        expect(wrapper.findAll('[role="tab"]').map((tab) => tab.text())).toEqual(['Main explanation', 'With drawings']);
        expect(wrapper.get('.panel-back').attributes('href')).toBe(
            `/institute/${INSTITUTE_ID}/library/${LIBRARY_CLASS_SUBJECT_ID}`,
        );
    });

    it('offers an instructor the curriculum of their class and its lessons', async () => {
        setAcademicApi(
            fakeAcademicApi({
                myClasses: vi.fn().mockResolvedValue({
                    session: null,
                    classes: [
                        {
                            assignment_id: LIBRARY_ASSIGNMENT_ID,
                            section: { id: '01JKSECTN00000000000000001', name: 'ক' },
                            class: { level: makeLibrarySubject().class_subject.level },
                            subject: makeLibrarySubject().class_subject.subject,
                            students: 12,
                        },
                    ],
                }),
            }),
        );
        const api = fakeLibraryApi({
            myClassCurriculum: vi
                .fn()
                .mockResolvedValue(
                    makeLibrarySubject({ assignment: { id: LIBRARY_ASSIGNMENT_ID, section: { id: 'x', name: 'ক' } } }),
                ),
        });
        setLibraryApi(api);
        const { wrapper, router } = await open(
            `/instructor/${INSTITUTE_ID}/classes`,
            account(['instructor'], INSTRUCTOR_KEYS),
        );

        const link = wrapper.get(`a[href="/instructor/${INSTITUTE_ID}/classes/${LIBRARY_ASSIGNMENT_ID}/curriculum"]`);
        expect(link.text()).toBe('Curriculum');
        expect(link.attributes('aria-label')).toBe('Curriculum for Mathematics, section ক');

        await router.push(link.attributes('href')!);
        await settle();

        expect(api.myClassCurriculum).toHaveBeenCalledWith(
            INSTITUTE_ID,
            LIBRARY_ASSIGNMENT_ID,
            null,
            expect.any(AbortSignal),
        );
        expect(wrapper.get('h1').text()).toBe('Mathematics — Class 3, section ক');
        expect(
            wrapper
                .find(
                    `a[href="/instructor/${INSTITUTE_ID}/classes/${LIBRARY_ASSIGNMENT_ID}/lessons/${LESSON_CONTENT_ID}"]`,
                )
                .exists(),
        ).toBe(true);
    });

    it('hides the curriculum link from an instructor without the content permission', async () => {
        setAcademicApi(
            fakeAcademicApi({
                myClasses: vi.fn().mockResolvedValue({
                    session: null,
                    classes: [
                        {
                            assignment_id: LIBRARY_ASSIGNMENT_ID,
                            section: { id: '01JKSECTN00000000000000001', name: 'ক' },
                            class: { level: makeLibrarySubject().class_subject.level },
                            subject: makeLibrarySubject().class_subject.subject,
                            students: 12,
                        },
                    ],
                }),
            }),
        );
        const { wrapper } = await open(
            `/instructor/${INSTITUTE_ID}/classes`,
            account(['instructor'], ['institute.assigned_classes.view']),
        );

        expect(wrapper.text()).toContain('Open student list');
        expect(wrapper.text()).not.toContain('Curriculum');
    });

    it('shows a not-found state for a lesson outside the instructor class', async () => {
        const api = fakeLibraryApi({ myClassLesson: vi.fn().mockRejectedValue(apiError(404, 'resource.not_found')) });
        setLibraryApi(api);
        const { wrapper } = await open(
            `/instructor/${INSTITUTE_ID}/classes/${LIBRARY_ASSIGNMENT_ID}/lessons/${LESSON_CONTENT_ID}`,
            account(['instructor'], INSTRUCTOR_KEYS),
        );

        expect(api.myClassLesson).toHaveBeenCalledWith(
            INSTITUTE_ID,
            LIBRARY_ASSIGNMENT_ID,
            LESSON_CONTENT_ID,
            expect.any(AbortSignal),
        );
        expect(wrapper.text()).toContain('We could not find this, or you do not have access to it.');
        expect(wrapper.find('article').exists()).toBe(false);
        expect(wrapper.get('.panel-card a').attributes('href')).toBe('/account');
    });

    it('names the paused library when /me already reports it', async () => {
        const paused = account(['institute_admin'], ['institute.academic_structure.view'], {
            disabled_features: ['content_library'],
            paused_permissions: ['institute.content_library.view'],
        });
        const api = fakeLibraryApi();
        setLibraryApi(api);
        const { wrapper, router, pinia } = await open(`/institute/${INSTITUTE_ID}/library`, paused, 'bn');

        expect(router.currentRoute.value.name).toBe('account');
        expect(useAuthStore(pinia).accessDenial).toEqual({ reason: 'feature_disabled', feature: 'content_library' });
        expect(wrapper.text()).toContain('পাঠের লাইব্রেরি');
        expect(api.librarySubjects).not.toHaveBeenCalled();
        // The navigation never offered the paused library.
        expect(wrapper.find(`a[href="/institute/${INSTITUTE_ID}/library"]`).exists()).toBe(false);
    });

    it('explains a library the API reports as paused while /me is stale', async () => {
        const api = fakeLibraryApi({
            librarySubjects: vi
                .fn()
                .mockRejectedValue(apiError(403, 'institute.feature_disabled', { feature: 'content_library' })),
        });
        setLibraryApi(api);
        const { wrapper } = await open(
            `/institute/${INSTITUTE_ID}/library`,
            account(['institute_admin'], ADMIN_KEYS),
            'bn',
        );

        expect(api.librarySubjects).toHaveBeenCalled();
        expect(wrapper.text()).toContain('“পাঠের লাইব্রেরি”');
        expect(wrapper.get('.panel-card a').attributes('href')).toBe('/account');
    });
});
