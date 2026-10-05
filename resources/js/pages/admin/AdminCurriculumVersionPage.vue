<script setup lang="ts">
/**
 * One curriculum version. Its author edits a draft here and saves the whole
 * document, pinned to `version`; everyone else sees it read-only. The
 * workflow follows `allowed_actions`. A save or transition that finds the
 * version changed elsewhere says so and offers a reload; unsaved changes are
 * guarded when the page is left.
 */
import { computed, onBeforeUnmount, onMounted, ref, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { onBeforeRouteLeave, onBeforeRouteUpdate, RouterLink, useRoute } from 'vue-router';

import type { Problem } from '@/api/contentTypes';
import type { CurriculumVersionDetail } from '@/api/curriculum';
import { ApiError } from '@/api/errors';
import CurriculumDocumentEditor from '@/components/curriculum/CurriculumDocumentEditor.vue';
import {
    type CurriculumDraft,
    documentInput,
    draftFromVersion,
    fingerprint,
    numberErrors,
    problemFieldPaths,
} from '@/components/curriculum/draft';
import OutlineView from '@/components/curriculum/OutlineView.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import ProblemList from '@/components/studio/ProblemList.vue';
import ReviewMessage from '@/components/studio/ReviewMessage.vue';
import VersionHistory from '@/components/studio/VersionHistory.vue';
import WorkflowBar, { type StudioTransition, type TransitionInput } from '@/components/studio/WorkflowBar.vue';
import { useCurriculumApi } from '@/composables/useCurriculumApi';
import { useDateFormat } from '@/composables/useDateFormat';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useAdminNav } from '@/composables/usePanelNav';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { fieldErrorsOf } from '@/utils/apiErrors';
import { localizedName } from '@/utils/institutes';
import { isConflict, studioErrorMessage, studioProblemKey, textOf } from '@/utils/studio';

const { t, locale } = useI18n();
const { formatDateTime } = useDateFormat();
const { formatInteger, formatDigits } = useLocaleFormat();
const route = useRoute();
const api = useCurriculumApi();
const nav = useAdminNav();

const versionId = computed(() => String(route.params.curriculumVersionId));

const draft = ref<CurriculumDraft | null>(null);
const baseline = ref('');
const errors = ref<Record<string, string>>({});
const cycle = ref<string[] | null>(null);
const saving = ref(false);
const notice = ref('');
const failure = ref('');
const conflict = ref(false);
/** Problems returned by a refused submit or publish, until the next save or reload. */
const refused = shallowRef<{ problems: Problem[]; count: number } | null>(null);

function clearState(): void {
    errors.value = {};
    cycle.value = null;
    notice.value = '';
    failure.value = '';
    conflict.value = false;
    refused.value = null;
}

const { data, loading, error, run } = useLoader((signal) => api.version(versionId.value, signal), {
    scope: useRouteScope('curriculumVersionId'),
    reset: () => {
        clearState();
        draft.value = null;
    },
});

/** Each loaded or returned version replaces the editor's copy; the author edits only a draft they may save. */
watch(data, (version) => {
    draft.value = version?.allowed_actions.save ? draftFromVersion(version) : null;
    baseline.value = draft.value === null ? '' : fingerprint(draft.value);
});

const dirty = computed(() => draft.value !== null && fingerprint(draft.value) !== baseline.value);

const title = computed(() => {
    if (data.value === null) {
        return t('curriculum.version.loading');
    }

    const { subject, level } = data.value.curriculum;

    return t('curriculum.version.title', {
        subject: localizedName(locale.value, subject.name, subject.name_en),
        class: localizedName(locale.value, level.name, level.name_en),
        number: formatInteger(data.value.version_number),
    });
});

const problems = computed(
    () => refused.value ?? { problems: data.value?.problems ?? [], count: data.value?.problem_count ?? 0 },
);

/**
 * After a refused submit or publish, each problem also marks the field it is
 * about, with the problem's wording as the field's error.
 */
const problemFields = computed<Record<string, string>>(() => {
    const fields: Record<string, string> = {};

    if (refused.value === null || data.value === null || draft.value === null) {
        return fields;
    }

    for (const problem of refused.value.problems) {
        for (const path of problemFieldPaths(problem, data.value, draft.value)) {
            fields[path] ??= t(studioProblemKey(problem.code));
        }
    }

    return fields;
});

function show(version: CurriculumVersionDetail, message: string): void {
    clearState();
    data.value = version;
    notice.value = message;
}

async function reload(): Promise<void> {
    clearState();
    await run();
}

async function save(): Promise<void> {
    if (draft.value === null || data.value === null) {
        return;
    }

    clearState();
    const invalid = numberErrors(draft.value, t('curriculum.fields.number'));

    if (Object.keys(invalid).length > 0) {
        errors.value = invalid;

        return;
    }

    saving.value = true;

    try {
        show(
            await api.saveDocument(versionId.value, documentInput(draft.value, data.value.version)),
            t('curriculum.version.saved'),
        );
    } catch (reason) {
        if (isConflict(reason)) {
            conflict.value = true;
        } else if (reason instanceof ApiError && reason.code === 'curriculum_version.prerequisite_cycle') {
            const keys = reason.details.cycle;
            cycle.value = Array.isArray(keys) ? keys.map(String) : [];
            failure.value = studioErrorMessage(reason, t);
        } else {
            errors.value = fieldErrorsOf(reason);
            failure.value = studioErrorMessage(reason, t);
        }
    } finally {
        saving.value = false;
    }
}

const NOTICES: Partial<Record<StudioTransition, string>> = {
    submit: 'curriculum.version.submitted',
    request_changes: 'curriculum.version.changesRequested',
    publish: 'curriculum.version.published',
    discard: 'curriculum.version.discarded',
};

/**
 * Performs a transition for the workflow bar. A conflict or a list of
 * problems is shown on the page (the dialog closes); any other refusal is
 * rethrown for the dialog to show.
 */
async function transition(action: StudioTransition, input: TransitionInput): Promise<void> {
    const version = data.value;

    if (version === null) {
        return;
    }

    try {
        const result =
            action === 'submit'
                ? await api.submit(version.id, version.version)
                : action === 'request_changes'
                  ? await api.requestChanges(version.id, version.version, input.message ?? '')
                  : action === 'publish'
                    ? await api.publish(version.id, version.version)
                    : action === 'discard'
                      ? await api.discard(version.id, version.version, input.reason ?? null)
                      : null;

        if (result !== null) {
            show(result, t(NOTICES[action] ?? 'panel.common.saved'));
        }
    } catch (reason) {
        if (isConflict(reason)) {
            clearState();
            conflict.value = true;

            return;
        }

        if (reason instanceof ApiError && reason.code === 'curriculum_version.incomplete') {
            clearState();
            const list = reason.details.problems;
            const count = reason.details.problem_count;
            refused.value = {
                problems: Array.isArray(list) ? (list as Problem[]) : [],
                count: typeof count === 'number' ? count : Array.isArray(list) ? list.length : 0,
            };
            failure.value = studioErrorMessage(reason, t);

            return;
        }

        throw reason;
    }
}

/** Where a problem is: the chapter, topic, problem or concept it names. */
function describe(problem: Problem): string {
    const version = data.value;

    if (version === null) {
        return '';
    }

    const topics = version.chapters.flatMap((chapter) => chapter.topics);

    if (problem.chapter_id) {
        const chapter = version.chapters.find((candidate) => candidate.id === problem.chapter_id);

        return chapter
            ? t(`curriculum.sectionTerms.${version.section_term}`, { number: formatInteger(chapter.number) })
            : '';
    }

    if (problem.topic_id) {
        const index = topics.findIndex((candidate) => candidate.id === problem.topic_id);
        const topic = topics[index];

        return topic
            ? topic.title.bn ||
                  topic.title.en ||
                  t('curriculum.outline.topicNumber', { number: formatInteger(index + 1) })
            : '';
    }

    if (problem.exercise_id) {
        const exercise = topics
            .flatMap((topic) => topic.exercises)
            .find((candidate) => candidate.id === problem.exercise_id);

        return exercise
            ? t('lessons.textbook.exercise', {
                  page: formatInteger(exercise.page_number),
                  label: formatDigits(exercise.label),
              })
            : '';
    }

    if (problem.learning_misconception_id) {
        const misconception = (version.misconceptions ?? []).find(
            (candidate) => candidate.learning_misconception_id === problem.learning_misconception_id,
        );

        return misconception ? textOf(locale.value, misconception.title) || misconception.key : '';
    }

    if (problem.learning_concept_id) {
        const concept = version.concepts.find(
            (candidate) => candidate.learning_concept_id === problem.learning_concept_id,
        );

        return concept ? concept.name.bn || concept.name.en || concept.key : '';
    }

    return '';
}

function onBeforeUnload(event: BeforeUnloadEvent): void {
    if (dirty.value) {
        event.preventDefault();
        event.returnValue = '';
    }
}

// Opening another version keeps this page mounted (only the route parameter changes), so both guards ask.
const confirmLeave = (): boolean => (dirty.value ? window.confirm(t('studio.leaveUnsaved')) : true);
onBeforeRouteLeave(confirmLeave);
onBeforeRouteUpdate((to, from) =>
    to.params.curriculumVersionId === from.params.curriculumVersionId ? true : confirmLeave(),
);
onMounted(() => {
    window.addEventListener('beforeunload', onBeforeUnload);
    void run();
});
onBeforeUnmount(() => window.removeEventListener('beforeunload', onBeforeUnload));
</script>

<template>
    <PanelLayout :title="title" :nav="nav" :nav-label="t('admin.navLabelContent')">
        <template #back>
            <RouterLink
                v-if="data"
                class="panel-back"
                :to="{ name: 'admin-curriculum', params: { curriculumId: data.curriculum.id } }"
                >{{ t('curriculum.version.back') }}</RouterLink
            >
            <RouterLink v-else class="panel-back" :to="{ name: 'admin-curricula' }">{{
                t('curriculum.detail.back')
            }}</RouterLink>
        </template>

        <PanelAlert v-if="notice" tone="success" :message="notice" />
        <PanelAlert
            v-if="conflict"
            tone="warning"
            :message="t('studio.changedElsewhere')"
            data-testid="conflict-notice"
        >
            <div class="p-actions">
                <button type="button" class="btn btn--ghost btn--sm" @click="reload">
                    {{ t('panel.common.reload') }}
                </button>
            </div>
        </PanelAlert>
        <PanelAlert v-if="failure" :message="failure" />

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="data">
                <section class="panel-card" aria-labelledby="version-facts">
                    <h2 id="version-facts" class="sr-only">{{ t('curriculum.version.facts') }}</h2>
                    <dl class="p-facts">
                        <div>
                            <dt>{{ t('curriculum.fields.edition') }}</dt>
                            <dd>{{ data.textbook_edition }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('curriculum.detail.columns.author') }}</dt>
                            <dd>
                                {{ data.author.display_name ?? t('studio.unnamed') }}
                                <span v-if="data.is_own" class="p-facts__meta">{{ t('curriculum.detail.yours') }}</span>
                            </dd>
                        </div>
                        <div v-if="data.submitted_at">
                            <dt>{{ t('curriculum.version.submittedAt') }}</dt>
                            <dd>{{ formatDateTime(data.submitted_at) }}</dd>
                        </div>
                        <div v-if="data.published_at">
                            <dt>{{ t('curriculum.version.publishedAt') }}</dt>
                            <dd>
                                {{ formatDateTime(data.published_at) }}
                                <span v-if="data.published_by" class="p-facts__meta">{{
                                    data.published_by.display_name ?? t('studio.unnamed')
                                }}</span>
                            </dd>
                        </div>
                    </dl>
                </section>

                <ReviewMessage :history="data.history" :status="data.status" />

                <WorkflowBar
                    :actions="data.allowed_actions"
                    :status="data.status"
                    :is-own="data.is_own"
                    :dirty="dirty"
                    :placement-impact="data.placement_impact"
                    :run="transition"
                />

                <ProblemList :problems="problems.problems" :problem-count="problems.count" :describe="describe" />

                <CurriculumDocumentEditor
                    v-if="draft"
                    :draft="draft"
                    :errors="errors"
                    :problems="problemFields"
                    :cycle="cycle"
                    :saving="saving"
                    :dirty="dirty"
                    @save="save"
                />
                <OutlineView v-else :version="data" />

                <VersionHistory :history="data.history" :load="(page) => api.events(data!.id, { page })" />
            </template>
        </LoadState>
    </PanelLayout>
</template>
