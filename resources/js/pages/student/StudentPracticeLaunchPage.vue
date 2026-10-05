<script setup lang="ts">
/**
 * Starts or resumes the targeted practice of one returning mistake (Phase 5,
 * P1) and replaces this address with the run's, so Back never starts it twice,
 * like the lesson launcher. One request key is made for this start and reused
 * when the child retries it. A practice that is not offered now (done today,
 * today's limit, no longer returning) is said calmly, never as an error.
 */
import '@css/panel/learning.css';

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
import { practiceNotOfferedReason } from '@/utils/learning';

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const api = useLearningApi();

const instituteId = computed(() => String(route.params.instituteId));
const classSubjectId = computed(() => String(route.params.classSubjectId));
const misconceptionId = computed(() => String(route.params.misconceptionId));
const nav = useLearnerNav(instituteId);
const launchRoute = route.name;

let requestKey = newSubmissionKey();

const { loading, error, run } = useLoader(
    async (signal) => {
        const started = await api.startPractice(instituteId.value, classSubjectId.value, {
            request_key: requestKey,
            learning_misconception_id: misconceptionId.value,
        });

        // The child may have left this page while the start was on its way: the run stays open for later.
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
        scope: useRouteScope('instituteId', 'classSubjectId', 'misconceptionId'),
        reset: () => {
            requestKey = newSubmissionKey();
        },
    },
);

/** A refusal that is not a failure: the calm line of the practice card. */
const notOffered = computed(() => {
    const reason = practiceNotOfferedReason(error.value);

    return reason === null ? null : t(`learning.errors.practiceNotOffered.${reason}`);
});

onMounted(run);
</script>

<template>
    <PanelLayout :title="t('learning.practice.launchTitle')" :nav="nav" :nav-label="t('learning.nav.label')">
        <template #back>
            <RouterLink
                class="panel-back"
                :to="{ name: 'student-learn-subject', params: { instituteId, classSubjectId } }"
                >{{ t('learning.subject.back') }}</RouterLink
            >
        </template>

        <section v-if="notOffered" class="panel-card learn-card" data-testid="practice-not-offered">
            <p class="learn-card__lead" role="status">{{ notOffered }}</p>
            <div class="p-actions">
                <RouterLink
                    class="btn btn--brand learn-action"
                    :to="{ name: 'student-learn-subject', params: { instituteId, classSubjectId } }"
                    >{{ t('learning.next.backToSubject') }}</RouterLink
                >
            </div>
        </section>
        <LoadState v-else :loading="loading" :error="error" @retry="run">
            <p class="p-empty" role="status">{{ t('learning.practice.opening') }}</p>
        </LoadState>
    </PanelLayout>
</template>
