<script setup lang="ts">
/**
 * A walk back through earlier steps (L12, D-164): the path from the earliest
 * step to the idea it helps with, the steps so far, and the next one with
 * "Start" (L13). "Stop for now" (L14) asks first. A walk that ended or went
 * out of date says so. Every write has one pending flag; a refusal only an
 * out-of-date screen can meet reloads the walk and explains gently.
 */
import '@css/panel/learning.css';

import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';

import type { RemediationStepOutcome } from '@/api/learning';
import RemediationPath from '@/components/learning/RemediationPath.vue';
import { useLearnerWrite } from '@/components/learning/useLearnerWrite';
import ConfirmDialog from '@/components/panel/ConfirmDialog.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useLearnerNav } from '@/composables/useLearnerNav';
import { useLearningApi } from '@/composables/useLearningApi';
import { useLoader } from '@/composables/useLoader';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';

const { t } = useI18n();
const route = useRoute();
const router = useRouter();
const api = useLearningApi();

const instituteId = computed(() => String(route.params.instituteId));
const remediationId = computed(() => String(route.params.remediationId));
const nav = useLearnerNav(instituteId);
const { pending, error, note, write, clearMessages } = useLearnerWrite();
const leaveOpen = ref(false);

const {
    data: walk,
    loading,
    error: loadError,
    run,
} = useLoader((signal) => api.remediation(instituteId.value, remediationId.value, signal), {
    scope: useRouteScope('instituteId', 'remediationId'),
    reset: () => {
        leaveOpen.value = false;
        clearMessages();
    },
});

const active = computed(() => walk.value !== null && walk.value.status === 'active' && !walk.value.stale);

/**
 * The way back as the child walks it. The walk's `path` holds the root and its open frames only, so while the
 * next step probes an earlier idea that is not a frame yet, that idea is added as the earliest step; otherwise
 * the path would read "first {root}" beside a next step about another idea.
 */
const shownPath = computed(() => {
    const current = walk.value;
    const next = current?.next?.concept ?? null;

    if (current === null || next === null) {
        return current?.path ?? [];
    }

    return current.path.some((concept) => concept.learning_concept_id === next.learning_concept_id)
        ? current.path
        : [...current.path, next];
});

const PASSED: RemediationStepOutcome[] = ['probe_passed', 'learn_passed', 'root_passed', 'skipped_mastered'];

async function reloadQuietly(): Promise<void> {
    try {
        walk.value = await api.remediation(instituteId.value, remediationId.value);
    } catch {
        // The note already explains; the page keeps what it shows.
    }
}

async function start(): Promise<void> {
    const outcome = await write(`step:${walk.value?.next?.concept.learning_concept_id ?? ''}`, (request_key) =>
        api.startRemediationStep(instituteId.value, remediationId.value, { request_key }),
    );

    if (outcome?.ok) {
        if (outcome.value.run !== null) {
            await router.push({
                name: 'student-learn-run',
                params: { instituteId: instituteId.value, runId: outcome.value.run.id },
            });
        } else {
            walk.value = outcome.value.remediation;
        }
    } else if (outcome?.stale) {
        await reloadQuietly();
    }
}

async function leave(): Promise<void> {
    const outcome = await write('leave', (request_key) =>
        api.leaveRemediation(instituteId.value, remediationId.value, { request_key }),
    );

    if (outcome?.ok) {
        walk.value = outcome.value;
        leaveOpen.value = false;
    } else if (outcome?.stale) {
        leaveOpen.value = false;
        await reloadQuietly();
    }
}

onMounted(run);
</script>

<template>
    <PanelLayout :title="t('learning.remediation.title')" :nav="nav" :nav-label="t('learning.nav.label')">
        <template #back>
            <RouterLink
                v-if="walk"
                class="panel-back"
                :to="{ name: 'student-learn-subject', params: { instituteId, classSubjectId: walk.class_subject_id } }"
                >{{ t('learning.subject.back') }}</RouterLink
            >
            <RouterLink v-else class="panel-back" :to="{ name: 'student-learn', params: { instituteId } }">{{
                t('learning.home.back')
            }}</RouterLink>
        </template>

        <LoadState :loading="loading" :error="loadError" @retry="run">
            <template v-if="walk">
                <p v-if="note" class="p-note" role="status">{{ note }}</p>

                <section class="panel-card learn-card" aria-labelledby="walk-root">
                    <i18n-t
                        id="walk-root"
                        keypath="learning.remediation.lede"
                        tag="h2"
                        class="panel-card__title"
                        scope="global"
                    >
                        <template #concept>
                            <span :lang="walk.root.lang">{{ walk.root.name || walk.root.key }}</span>
                        </template>
                    </i18n-t>

                    <template v-if="active && walk.next">
                        <RemediationPath :path="shownPath" :current="walk.next.concept.learning_concept_id" />
                        <i18n-t
                            :keypath="`learning.remediation.actions.${walk.next.action}`"
                            tag="p"
                            class="learn-card__lead"
                            scope="global"
                        >
                            <template #concept>
                                <span :lang="walk.next.concept.lang">{{
                                    walk.next.concept.name || walk.next.concept.key
                                }}</span>
                            </template>
                        </i18n-t>
                        <PanelAlert v-if="error && !leaveOpen" :message="error" />
                        <div class="p-actions">
                            <button
                                type="button"
                                class="btn btn--brand learn-action"
                                data-testid="remediation-start"
                                :disabled="pending"
                                :aria-disabled="pending ? 'true' : undefined"
                                @click="start"
                            >
                                {{ t('learning.remediation.start') }}
                            </button>
                            <button
                                type="button"
                                class="btn btn--ghost learn-action"
                                data-testid="remediation-leave"
                                :disabled="pending"
                                :aria-disabled="pending ? 'true' : undefined"
                                @click="leaveOpen = true"
                            >
                                {{ t('learning.remediation.leave') }}
                            </button>
                        </div>
                    </template>

                    <template v-else>
                        <p v-if="walk.stale && walk.status === 'active'" class="p-note">
                            {{ t('learning.remediation.stale') }}
                        </p>
                        <p v-else-if="walk.resolution" class="learn-card__lead" data-testid="remediation-resolution">
                            {{ t(`learning.remediation.resolutions.${walk.resolution}`) }}
                        </p>
                        <p v-else class="p-note">{{ t('learning.remediation.ended') }}</p>
                        <div class="p-actions">
                            <RouterLink
                                class="btn btn--brand learn-action"
                                :to="{
                                    name: 'student-learn-subject',
                                    params: { instituteId, classSubjectId: walk.class_subject_id },
                                }"
                                >{{ t('learning.next.backToSubject') }}</RouterLink
                            >
                        </div>
                    </template>
                </section>

                <section v-if="walk.steps.length" class="panel-card learn-card" aria-labelledby="walk-steps">
                    <h2 id="walk-steps" class="panel-card__title">{{ t('learning.remediation.stepsHeading') }}</h2>
                    <ol class="learn-list">
                        <li v-for="step in walk.steps" :key="step.seq" class="learn-step" :data-outcome="step.outcome">
                            <svg class="learn-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                                <path v-if="PASSED.includes(step.outcome)" d="M5 12.5l4.5 4.5L19 7.5" />
                                <circle
                                    v-else
                                    cx="12"
                                    cy="12"
                                    r="6"
                                    fill="none"
                                    stroke="currentColor"
                                    stroke-width="2"
                                />
                            </svg>
                            <span :lang="step.concept.lang">{{ step.concept.name || step.concept.key }}</span>
                            {{ ' '
                            }}<span class="learn-card__meta"
                                >— {{ t(`learning.remediation.outcomes.${step.outcome}`) }}</span
                            >
                        </li>
                    </ol>
                </section>

                <ConfirmDialog
                    :open="leaveOpen"
                    :title="t('learning.remediation.leaveConfirm')"
                    :text="t('learning.remediation.leaveText')"
                    :confirm-label="t('learning.remediation.leave')"
                    :busy="pending"
                    :error="error"
                    @close="leaveOpen = false"
                    @confirm="leave"
                />
            </template>
        </LoadState>
    </PanelLayout>
</template>
