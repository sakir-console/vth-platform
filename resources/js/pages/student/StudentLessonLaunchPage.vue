<script setup lang="ts">
/**
 * Starts or resumes a lesson (L4) and replaces this address with the run's,
 * so Back never starts it twice. One request key is made for this start and
 * reused when the child retries it; a new lesson address makes a new one.
 */
import { computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';

import LoadState from '@/components/panel/LoadState.vue';
import { useLearnerNav } from '@/composables/useLearnerNav';
import { useLearningApi } from '@/composables/useLearningApi';
import { useLoader } from '@/composables/useLoader';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { newSubmissionKey } from '@/utils/guardians';

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const api = useLearningApi();

const instituteId = computed(() => String(route.params.instituteId));
const classSubjectId = computed(() => String(route.params.classSubjectId));
const contentId = computed(() => String(route.params.contentId));
const nav = useLearnerNav(instituteId);
const launchRoute = route.name;

let requestKey = newSubmissionKey();

const { loading, error, run } = useLoader(
    async (signal) => {
        const started = await api.startLesson(instituteId.value, classSubjectId.value, contentId.value, {
            request_key: requestKey,
        });

        // The child may have left this page (or opened another lesson) while the start was on its way:
        // the run stays open for later, and the page they chose now is never replaced.
        if (signal.aborted || router.currentRoute.value.name !== launchRoute) {
            return started;
        }

        await router.replace({
            name: 'student-learn-run',
            params: { instituteId: instituteId.value, runId: started.id },
        });

        return started;
    },
    {
        scope: useRouteScope('instituteId', 'classSubjectId', 'contentId'),
        reset: () => {
            requestKey = newSubmissionKey();
        },
    },
);

onMounted(run);
</script>

<template>
    <PanelLayout :title="t('learning.launch.title')" :nav="nav" :nav-label="t('learning.nav.label')">
        <template #back>
            <RouterLink
                class="panel-back"
                :to="{ name: 'student-learn-subject', params: { instituteId, classSubjectId } }"
                >{{ t('learning.subject.back') }}</RouterLink
            >
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <p class="p-empty" role="status">{{ t('learning.launch.opening') }}</p>
        </LoadState>
    </PanelLayout>
</template>
