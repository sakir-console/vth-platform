<script setup lang="ts">
/**
 * One learning run of the signed-in student (L6): the lesson player. The API
 * answers 404 for a run that is not the student's own, in this institute and
 * class. A targeted practice run (Phase 5) is titled as a practice, not a lesson.
 */
import '@css/panel/learning.css';

import { computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';

import LessonPlayer from '@/components/learning/LessonPlayer.vue';
import LoadState from '@/components/panel/LoadState.vue';
import { useLearnerNav } from '@/composables/useLearnerNav';
import { useLearningApi } from '@/composables/useLearningApi';
import { useLoader } from '@/composables/useLoader';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';

const { t } = useI18n();
const route = useRoute();
const api = useLearningApi();

const instituteId = computed(() => String(route.params.instituteId));
const runId = computed(() => String(route.params.runId));
const nav = useLearnerNav(instituteId);

const { data, loading, error, run } = useLoader((signal) => api.run(instituteId.value, runId.value, signal), {
    scope: useRouteScope('instituteId', 'runId'),
});

/** A targeted practice run is titled "অনুশীলন", every other run "পাঠ". */
const title = computed(() =>
    data.value?.kind === 'practice' ? t('learning.practice.pageTitle') : t('learning.player.title'),
);

onMounted(run);
</script>

<template>
    <PanelLayout :title="title" :nav="nav" :nav-label="t('learning.nav.label')">
        <template #back>
            <RouterLink
                v-if="data"
                class="panel-back"
                :to="{
                    name: 'student-learn-subject',
                    params: { instituteId, classSubjectId: data.class_subject_id },
                }"
                >{{ t('learning.subject.back') }}</RouterLink
            >
            <RouterLink v-else class="panel-back" :to="{ name: 'student-learn', params: { instituteId } }">{{
                t('learning.home.back')
            }}</RouterLink>
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <LessonPlayer v-if="data" :run="data" :institute-id="instituteId" />
        </LoadState>
    </PanelLayout>
</template>
