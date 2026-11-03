<script setup lang="ts">
/**
 * The published curriculum of one class subject, for an Institute Admin
 * (library) or for an instructor's own active class. A textbook page search
 * narrows the tree to that page; it is kept in the address so it can be
 * shared and survives a reload.
 */
import '@css/panel/lesson.css';

import { computed, onMounted, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { type RouteLocationRaw, RouterLink, useRoute, useRouter } from 'vue-router';

import CurriculumTree from '@/components/library/CurriculumTree.vue';
import PageSearch from '@/components/library/PageSearch.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useDateFormat } from '@/composables/useDateFormat';
import { useLibraryApi } from '@/composables/useLibraryApi';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useInstituteNav, useInstructorNav } from '@/composables/usePanelNav';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { localizedName } from '@/utils/institutes';

const props = defineProps<{ mode: 'institute' | 'instructor' }>();

const { t, locale } = useI18n();
const { formatDate } = useDateFormat();
const { formatInteger } = useLocaleFormat();
const route = useRoute();
const router = useRouter();
const api = useLibraryApi();

const instituteId = computed(() => String(route.params.instituteId));
const recordId = computed(() =>
    String(props.mode === 'institute' ? route.params.classSubjectId : route.params.assignmentId),
);
const instituteNav = useInstituteNav(instituteId);
const instructorNav = useInstructorNav(instituteId);
const nav = computed(() => (props.mode === 'institute' ? instituteNav.value : instructorNav.value));

/** The searched page from the address; anything that is not a page number 1–999 is ignored. */
const textbookPage = computed<number | null>(() => {
    const value = route.query.textbook_page;
    const page = typeof value === 'string' && /^\d{1,3}$/.test(value) ? Number(value) : 0;

    return page >= 1 && page <= 999 ? page : null;
});

const scope = useRouteScope('instituteId', props.mode === 'institute' ? 'classSubjectId' : 'assignmentId');
const { data, loading, error, run } = useLoader(
    (signal) =>
        props.mode === 'institute'
            ? api.librarySubject(instituteId.value, recordId.value, textbookPage.value, signal)
            : api.myClassCurriculum(instituteId.value, recordId.value, textbookPage.value, signal),
    { scope },
);

const title = computed(() => {
    if (data.value === null) {
        return t('lessons.library.subjectLoading');
    }

    const { subject, level } = data.value.class_subject;
    const values = {
        subject: localizedName(locale.value, subject.name, subject.name_en),
        class: localizedName(locale.value, level.name, level.name_en),
    };

    return data.value.assignment
        ? t('lessons.library.sectionTitle', { ...values, section: data.value.assignment.section.name })
        : t('lessons.library.subjectTitle', values);
});

const back = computed<RouteLocationRaw>(() =>
    props.mode === 'institute'
        ? { name: 'institute-library', params: { instituteId: instituteId.value } }
        : { name: 'instructor-classes', params: { instituteId: instituteId.value } },
);

function linkFor(contentId: string): RouteLocationRaw {
    return props.mode === 'institute'
        ? {
              name: 'institute-library-lesson',
              params: { instituteId: instituteId.value, classSubjectId: recordId.value, contentId },
          }
        : {
              name: 'instructor-class-lesson',
              params: { instituteId: instituteId.value, assignmentId: recordId.value, contentId },
          };
}

function search(page: number | null): void {
    const query = { ...route.query };

    if (page === null) {
        delete query.textbook_page;
    } else {
        query.textbook_page = String(page);
    }

    void router.replace({ query });
}

const nothingOnPage = computed(
    () =>
        textbookPage.value !== null &&
        data.value?.curriculum !== null &&
        data.value?.curriculum !== undefined &&
        data.value.curriculum.chapters.length === 0,
);

// A new search reloads the same record; a page that is being left never loads.
watch(textbookPage, (next, previous) => {
    if (next !== previous && scope() !== null) {
        void run();
    }
});
onMounted(run);
</script>

<template>
    <PanelLayout
        :title="title"
        :lede="t('lessons.library.subjectLede')"
        :nav="nav"
        :nav-label="mode === 'institute' ? t('institute.navLabel') : ''"
    >
        <template #back>
            <RouterLink class="panel-back" :to="back">{{
                mode === 'institute' ? t('lessons.library.back') : t('lessons.library.backToClasses')
            }}</RouterLink>
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="data">
                <section class="panel-card" aria-labelledby="library-subject-facts">
                    <h2 id="library-subject-facts" class="sr-only">{{ t('lessons.library.facts') }}</h2>
                    <dl class="p-facts">
                        <div>
                            <dt>{{ t('lessons.library.columns.session') }}</dt>
                            <dd>
                                {{ data.class_subject.session.name }}
                                <span class="p-facts__meta">{{
                                    t(`lessons.library.sessionStatus.${data.class_subject.session.status}`)
                                }}</span>
                            </dd>
                        </div>
                        <div v-if="data.curriculum">
                            <dt>{{ t('lessons.library.columns.textbook') }}</dt>
                            <dd>
                                <span :lang="data.curriculum.locale">{{ data.curriculum.textbook_title }}</span>
                                <span class="p-facts__meta">{{
                                    t('lessons.library.edition', { edition: data.curriculum.textbook_edition })
                                }}</span>
                                <span class="p-facts__meta">{{
                                    t('lessons.library.published', { date: formatDate(data.curriculum.published_at) })
                                }}</span>
                            </dd>
                        </div>
                    </dl>
                </section>

                <PanelAlert v-if="data.curriculum === null" tone="info" :message="t('lessons.library.noCurriculum')" />
                <template v-else>
                    <PageSearch :model-value="textbookPage" @search="search" />
                    <PanelAlert
                        v-if="nothingOnPage && textbookPage !== null"
                        tone="info"
                        :message="t('lessons.search.none', { page: formatInteger(textbookPage) })"
                    />
                    <p v-else-if="textbookPage !== null" class="p-note" role="status">
                        {{ t('lessons.search.showing', { page: formatInteger(textbookPage) }) }}
                    </p>
                    <CurriculumTree :curriculum="data.curriculum" :link-for="linkFor" />
                </template>
            </template>
        </LoadState>
    </PanelLayout>
</template>
