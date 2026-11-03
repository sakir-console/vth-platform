<script setup lang="ts">
/**
 * One published lesson, for an Institute Admin (library) or for an
 * instructor's own active class. The API resolves the class subject or
 * assignment again and serves only lessons placed in its curriculum.
 */
import { computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import { type RouteLocationRaw, RouterLink, useRoute } from 'vue-router';

import LessonView from '@/components/lesson/LessonView.vue';
import LoadState from '@/components/panel/LoadState.vue';
import { useLibraryApi } from '@/composables/useLibraryApi';
import { useLoader } from '@/composables/useLoader';
import { useInstituteNav, useInstructorNav } from '@/composables/usePanelNav';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';

const props = defineProps<{ mode: 'institute' | 'instructor' }>();

const { t } = useI18n();
const route = useRoute();
const api = useLibraryApi();

const instituteId = computed(() => String(route.params.instituteId));
const recordId = computed(() =>
    String(props.mode === 'institute' ? route.params.classSubjectId : route.params.assignmentId),
);
const contentId = computed(() => String(route.params.contentId));
const instituteNav = useInstituteNav(instituteId);
const instructorNav = useInstructorNav(instituteId);
const nav = computed(() => (props.mode === 'institute' ? instituteNav.value : instructorNav.value));

const { data, loading, error, run } = useLoader(
    (signal) =>
        props.mode === 'institute'
            ? api.libraryLesson(instituteId.value, recordId.value, contentId.value, signal)
            : api.myClassLesson(instituteId.value, recordId.value, contentId.value, signal),
    {
        scope: useRouteScope(
            'instituteId',
            props.mode === 'institute' ? 'classSubjectId' : 'assignmentId',
            'contentId',
        ),
    },
);

const title = computed(() => (data.value === null ? t('lessons.page.title') : t(`lessons.kinds.${data.value.kind}`)));

const back = computed<RouteLocationRaw>(() =>
    props.mode === 'institute'
        ? {
              name: 'institute-library-subject',
              params: { instituteId: instituteId.value, classSubjectId: recordId.value },
          }
        : {
              name: 'instructor-class-curriculum',
              params: { instituteId: instituteId.value, assignmentId: recordId.value },
          },
);

onMounted(run);
</script>

<template>
    <PanelLayout :title="title" :nav="nav" :nav-label="mode === 'institute' ? t('institute.navLabel') : ''">
        <template #back>
            <RouterLink class="panel-back" :to="back">{{ t('lessons.library.backToSubject') }}</RouterLink>
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <LessonView v-if="data" :delivery="data" />
        </LoadState>
    </PanelLayout>
</template>
