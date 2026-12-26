<script setup lang="ts">
/**
 * One lesson version. Its author edits a draft here and saves the whole
 * document, pinned to `version`; everyone else reads its details and opens
 * the preview. The workflow (submit, review, publish, withdraw, discard, new
 * version) follows `allowed_actions`, and transitions act on the saved
 * document only. A save or transition that finds the version changed
 * elsewhere says so and offers a reload; unsaved changes are guarded when
 * the page is left. A PowerPoint file that is being converted is guarded the
 * same way: Save and the workflow actions wait for it, leaving asks, and an
 * import that still has to stop is reported (the import gate).
 */
import '@css/panel/authoring.css';

import { computed, onBeforeUnmount, onMounted, provide, ref, shallowRef, watch, watchEffect } from 'vue';
import { useI18n } from 'vue-i18n';
import { onBeforeRouteLeave, onBeforeRouteUpdate, RouterLink, useRoute, useRouter } from 'vue-router';

import type { ContentVersionDetail } from '@/api/content';
import { type Problem, type Variant, VARIANTS } from '@/api/contentTypes';
import type { CurriculumVersionDetail } from '@/api/curriculum';
import { ApiError } from '@/api/errors';
import {
    documentInput,
    draftFromVersion,
    fingerprint,
    type LessonDraft,
    numberErrors,
    sceneErrors,
} from '@/components/authoring/draft';
import CheckQuestionsView from '@/components/authoring/CheckQuestionsView.vue';
import { createImportGate, IMPORT_GATE } from '@/components/authoring/importGate';
import LessonDocumentEditor from '@/components/authoring/LessonDocumentEditor.vue';
import { readOnlyDeck } from '@/components/authoring/slides/readOnlyDeck';
import SceneDeckStrip from '@/components/authoring/slides/SceneDeckStrip.vue';
import FormField from '@/components/panel/FormField.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import SlideDeckView from '@/components/slides/SlideDeckView.vue';
import { SCENE_LIMITS } from '@/components/slides/scene/types';
import ProblemList from '@/components/studio/ProblemList.vue';
import ReviewMessage from '@/components/studio/ReviewMessage.vue';
import StudioStatusBadge from '@/components/studio/StudioStatusBadge.vue';
import VersionHistory from '@/components/studio/VersionHistory.vue';
import WorkflowBar, { type StudioTransition, type TransitionInput } from '@/components/studio/WorkflowBar.vue';
import { useContentApi } from '@/composables/useContentApi';
import { useCurriculumApi } from '@/composables/useCurriculumApi';
import { useDateFormat } from '@/composables/useDateFormat';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useAdminNav } from '@/composables/usePanelNav';
import { useRouteScope } from '@/composables/useRouteScope';
import { vScrollRegion } from '@/directives/scrollRegion';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { fieldErrorsOf } from '@/utils/apiErrors';
import { localizedName } from '@/utils/institutes';
import { isConflict, studioErrorMessage, textOf } from '@/utils/studio';

const { t, locale } = useI18n();
const { formatDateTime } = useDateFormat();
const { formatInteger, formatDigits } = useLocaleFormat();
const route = useRoute();
const router = useRouter();
const api = useContentApi();
const curriculumApi = useCurriculumApi();
const nav = useAdminNav();

const versionId = computed(() => String(route.params.contentVersionId));

const draft = ref<LessonDraft | null>(null);
const baseline = ref('');
const errors = ref<Record<string, string>>({});
const saving = ref(false);
/** A workflow action is under way: like a save, its answer replaces the draft. */
const transitioning = ref(false);
const notice = ref('');
const failure = ref('');
const conflict = ref(false);
/** Problems returned by a refused submit or publish, until the next save or reload. */
const refused = shallowRef<{ problems: Problem[]; count: number } | null>(null);
/** The current published curriculum version: the topics and concepts the draft may use. */
const outline = shallowRef<CurriculumVersionDetail | null>(null);
/** Set when a new version cannot keep the lesson's topic: the author chooses one. */
const choosingTopic = ref(false);
const newTopic = ref('');
const newTopicError = ref('');
const creating = ref(false);

/**
 * The PowerPoint files being prepared under this page (see importGate.ts). The editor's importers count themselves in
 * `working`; no new file starts while `locked`; one that has to stop before its end is counted in `dropped`.
 */
const gate = createImportGate();
provide(IMPORT_GATE, gate);
const importing = computed(() => gate.working > 0);
/** An import was stopped because its place on the page went away; said until the next save or reload. */
const importDropped = ref(false);
watchEffect(() => {
    gate.locked = saving.value || transitioning.value;
});
watch(
    () => gate.dropped,
    () => {
        importDropped.value = true;
    },
);

function clearState(): void {
    importDropped.value = false;
    errors.value = {};
    notice.value = '';
    failure.value = '';
    conflict.value = false;
    refused.value = null;
}

const { data, loading, error, run } = useLoader((signal) => api.version(versionId.value, signal), {
    scope: useRouteScope('contentVersionId'),
    reset: () => {
        clearState();
        draft.value = null;
        outline.value = null;
        choosingTopic.value = false;
    },
});

const dirty = computed(() => draft.value !== null && fingerprint(draft.value) !== baseline.value);

/**
 * Loads the current published version of the lesson's curriculum once. A draft
 * pinned to an older version is moved onto it by lineage (as the API does on
 * save, §5.9), so the pickers show where the lesson belongs now.
 */
async function loadOutline(version: ContentVersionDetail): Promise<void> {
    try {
        const currentId = version.curriculum_version.is_current
            ? version.curriculum_version.id
            : ((await curriculumApi.curriculum(version.curriculum.id)).current_version?.id ?? null);

        if (currentId === null || outline.value?.id === currentId) {
            return;
        }

        const detail = await curriculumApi.version(currentId);

        if (data.value?.id !== version.id) {
            return;
        }

        const pristine = !dirty.value;
        outline.value = detail;

        if (draft.value !== null && !version.curriculum_version.is_current) {
            remap(draft.value, version, detail);

            if (pristine) {
                baseline.value = fingerprint(draft.value);
            }
        }
    } catch {
        // The pickers say the curriculum is not available; the rest of the page still works.
    }
}

function remap(target: LessonDraft, version: ContentVersionDetail, current: CurriculumVersionDetail): void {
    const topics = current.chapters.flatMap((chapter) => chapter.topics);

    if (version.topic !== null && !topics.some((topic) => topic.id === target.curriculum_topic_id)) {
        const topic = topics.find((candidate) => candidate.lineage_id === version.topic?.lineage_id);
        const exercise = topic?.exercises.find((candidate) => candidate.lineage_id === version.exercise?.lineage_id);
        target.curriculum_topic_id = topic?.id ?? '';
        target.curriculum_exercise_id = exercise?.id ?? '';
    }

    const known = new Set(current.concepts.map((concept) => concept.learning_concept_id));
    target.learning_concept_ids = target.learning_concept_ids.filter((id) => known.has(id));
}

/** Each loaded or returned version replaces the editor's copy; the author edits only a draft they may save. */
watch(data, (version) => {
    draft.value = version?.allowed_actions.save ? draftFromVersion(version) : null;
    baseline.value = draft.value === null ? '' : fingerprint(draft.value);

    if (version?.allowed_actions.save) {
        void loadOutline(version);
    }
});

const title = computed(() => {
    if (data.value === null) {
        return t('authoring.version.loading');
    }

    return t('authoring.version.title', {
        title: textOf(locale.value, data.value.title) || t('authoring.list.untitled'),
        number: formatInteger(data.value.version_number),
    });
});

const curriculumName = computed(() => {
    if (data.value === null) {
        return '';
    }

    const { subject, level } = data.value.curriculum;

    return `${localizedName(locale.value, subject.name, subject.name_en)} — ${localizedName(locale.value, level.name, level.name_en)}`;
});

const place = computed(() => {
    const version = data.value;

    if (version === null || version.topic === null) {
        return '';
    }

    return [
        t('authoring.list.chapter', { number: formatInteger(version.topic.chapter_number) }),
        textOf(locale.value, version.topic.title),
        version.exercise
            ? t('lessons.textbook.exercise', {
                  page: formatInteger(version.exercise.page_number),
                  label: formatDigits(version.exercise.label),
              })
            : '',
    ]
        .filter((part) => part !== '')
        .join(' · ');
});

const problems = computed(
    () => refused.value ?? { problems: data.value?.problems ?? [], count: data.value?.problem_count ?? 0 },
);

function show(version: ContentVersionDetail, message: string): void {
    clearState();
    data.value = version;
    notice.value = message;
}

async function reload(): Promise<void> {
    clearState();
    await run();
}

async function save(): Promise<void> {
    // A PowerPoint file under way would be thrown away by the answer of this save.
    if (draft.value === null || data.value === null || importing.value) {
        return;
    }

    clearState();
    const invalid = {
        ...numberErrors(draft.value, t('authoring.editor.number'), {
            answer: t('authoring.checks.numberAnswerInvalid'),
            hold: t('authoring.slides.holdInvalid'),
        }),
        // A PowerPoint deck stands alone, holds 1 to 40 slides and has its English or none (O-16, D-187).
        ...sceneErrors(draft.value, {
            alone: t('authoring.scene.validation.alone'),
            empty: t('authoring.scene.validation.empty'),
            tooMany: t('authoring.scene.validation.tooMany', { count: formatInteger(SCENE_LIMITS.slides) }),
            english: t('authoring.scene.validation.english'),
        }),
    };

    if (Object.keys(invalid).length > 0) {
        errors.value = invalid;

        return;
    }

    saving.value = true;

    try {
        show(
            await api.saveDocument(versionId.value, documentInput(draft.value, data.value.version)),
            t('authoring.version.saved'),
        );
    } catch (reason) {
        if (isConflict(reason)) {
            conflict.value = true;
        } else if (
            reason instanceof ApiError &&
            (reason.code === 'media.unavailable' || reason.code === 'content_version.anchor_unavailable')
        ) {
            const field = reason.details.field;
            failure.value = studioErrorMessage(reason, t);
            errors.value = typeof field === 'string' ? { [field]: failure.value } : {};
        } else {
            errors.value = fieldErrorsOf(reason);
            failure.value = studioErrorMessage(reason, t);
        }
    } finally {
        saving.value = false;
    }
}

const NOTICES: Partial<Record<StudioTransition, string>> = {
    submit: 'authoring.version.submitted',
    request_changes: 'authoring.version.changesRequested',
    publish: 'authoring.version.published',
    withdraw: 'authoring.version.withdrawn',
    discard: 'authoring.version.discarded',
};

async function openVersion(id: string): Promise<void> {
    await router.push({ name: 'admin-content-version', params: { contentVersionId: id } });
}

async function startTopicChoice(version: ContentVersionDetail): Promise<void> {
    clearState();
    choosingTopic.value = true;
    newTopic.value = '';
    newTopicError.value = '';
    failure.value = t('studio.errors.contentVersionAnchorUnavailable');
    await loadOutline(version);
}

async function createVersion(topicId: string | null): Promise<void> {
    const version = data.value;

    if (version === null) {
        return;
    }

    try {
        const created = await api.createVersion(version.content_id, { curriculum_topic_id: topicId });
        await openVersion(created.id);
    } catch (reason) {
        const open = reason instanceof ApiError ? reason.details.open_version_id : undefined;

        if (reason instanceof ApiError && reason.code === 'content_version.open_exists' && typeof open === 'string') {
            await openVersion(open);

            return;
        }

        if (reason instanceof ApiError && reason.code === 'content_version.anchor_unavailable') {
            await startTopicChoice(version);

            return;
        }

        throw reason;
    }
}

async function createWithTopic(): Promise<void> {
    if (newTopic.value === '') {
        newTopicError.value = t('authoring.new.required');

        return;
    }

    creating.value = true;
    newTopicError.value = '';

    try {
        await createVersion(newTopic.value);
    } catch (reason) {
        newTopicError.value = studioErrorMessage(reason, t);
    } finally {
        creating.value = false;
    }
}

/**
 * Performs a transition for the workflow bar. A conflict or a list of
 * problems is shown on the page (the dialog closes); any other refusal is
 * rethrown for the dialog to show.
 */
async function transition(action: StudioTransition, input: TransitionInput): Promise<void> {
    const version = data.value;

    // Like a save, an action replaces the draft; only Discard may go while a PowerPoint file is being prepared.
    if (version === null || (importing.value && action !== 'discard')) {
        return;
    }

    transitioning.value = true;

    try {
        if (action === 'new_version') {
            await createVersion(null);

            return;
        }

        const result =
            action === 'submit'
                ? await api.submit(version.id, version.version)
                : action === 'request_changes'
                  ? await api.requestChanges(version.id, version.version, input.message ?? '')
                  : action === 'publish'
                    ? await api.publish(version.id, version.version)
                    : action === 'withdraw'
                      ? await api.withdraw(version.id, version.version, input.reason ?? '')
                      : await api.discard(version.id, version.version, input.reason ?? null);

        show(result, t(NOTICES[action] ?? 'panel.common.saved'));
    } catch (reason) {
        if (isConflict(reason)) {
            clearState();
            conflict.value = true;

            return;
        }

        if (reason instanceof ApiError && reason.code === 'content_version.incomplete') {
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
    } finally {
        transitioning.value = false;
    }
}

/** A misconception of the version's catalogue by its staff title (Phase 5). */
function misconceptionName(id: string): string {
    const found = (data.value?.available_misconceptions ?? []).find((entry) => entry.learning_misconception_id === id);

    return found ? textOf(locale.value, found.title) || found.key : t('authoring.misconceptions.unknown');
}

/**
 * Where a problem is: the way of explaining with its block or slide, or the check question with its option,
 * pair or item, and the language it names.
 */
function describe(problem: Problem): string {
    const version = data.value;
    const parts: string[] = [];
    const variant = problem.variant && VARIANTS.includes(problem.variant) ? (problem.variant as Variant) : null;
    const position = (index: number) => formatInteger(index + 1);

    if (variant !== null) {
        parts.push(t(`lessons.variants.${variant}`));

        const index = problem.block_id
            ? (version?.variants[variant] ?? []).findIndex((block) => block.id === problem.block_id)
            : -1;

        if (index >= 0) {
            parts.push(t('authoring.paths.block', { position: position(index) }));
        }

        const slide = problem.slide_id
            ? (version?.slides?.[variant] ?? []).findIndex((entry) => entry.id === problem.slide_id)
            : -1;

        if (slide >= 0) {
            parts.push(t('authoring.paths.slide', { position: position(slide) }));
        }
    } else if (problem.slide_id) {
        const found = VARIANTS.find((candidate) =>
            (version?.slides?.[candidate] ?? []).some((entry) => entry.id === problem.slide_id),
        );

        if (found) {
            const index = (version?.slides?.[found] ?? []).findIndex((entry) => entry.id === problem.slide_id);
            parts.push(t(`lessons.variants.${found}`), t('authoring.paths.slide', { position: position(index) }));
        }
    }

    const question = problem.check_question_id
        ? (version?.check_questions ?? []).find((entry) => entry.id === problem.check_question_id)
        : undefined;

    if (question !== undefined) {
        parts.push(t('authoring.paths.question', { position: formatInteger(question.position) }));
        const option = problem.check_option_id
            ? question.options.findIndex((entry) => entry.id === problem.check_option_id)
            : -1;
        const item = problem.check_item_id
            ? question.items.findIndex((entry) => entry.id === problem.check_item_id)
            : -1;

        if (option >= 0) {
            parts.push(t('authoring.paths.option', { position: position(option) }));
        }

        if (item >= 0) {
            parts.push(t('authoring.paths.checkItem', { position: position(item) }));
        }
    }

    if (problem.learning_misconception_id) {
        parts.push(misconceptionName(problem.learning_misconception_id));
    }

    if (problem.locale === 'bn' || problem.locale === 'en') {
        parts.push(t(`authoring.blocks.languages.${problem.locale}`));
    }

    return parts.join(' · ');
}

const blockCounts = computed(() =>
    VARIANTS.filter(
        (variant) =>
            (data.value?.variants[variant]?.length ?? 0) > 0 || (data.value?.slides?.[variant]?.length ?? 0) > 0,
    ).map((variant) => {
        const slides = (data.value?.slides?.[variant] ?? []).reduce(
            (sum, row) => sum + (row.type === 'scene' ? (row.translations.bn?.scene?.slides.length ?? 1) : 1),
            0,
        );
        const blocks = data.value?.variants[variant]?.length ?? 0;

        return {
            variant,
            label:
                slides > 0
                    ? t('authoring.slides.count', { count: formatInteger(slides) })
                    : t('authoring.editor.blockCount', { count: formatInteger(blocks) }),
        };
    }),
);

/** The pre-made decks of a read-only version, per way of explaining and language (D-173). */
const decks = computed(() => {
    const version = data.value;

    if (version === null) {
        return [];
    }

    return VARIANTS.flatMap((variant) =>
        (['bn', 'en'] as const)
            .map((lang) => ({
                variant,
                lang,
                slides: readOnlyDeck(version.slides?.[variant] ?? [], version.media, lang),
            }))
            .filter((entry) => entry.slides.length > 0),
    );
});

/** The preview, opened as slides, linked from a way of explaining made from blocks. */
const previewAsSlides = computed(() => ({
    name: 'admin-content-preview',
    params: { contentVersionId: versionId.value },
    query: { view: 'slides' },
}));

const topicChoices = computed(() =>
    (outline.value?.chapters ?? []).flatMap((chapter) =>
        chapter.topics.map((topic, index) => ({
            id: topic.id,
            label: `${t('authoring.list.chapter', { number: formatInteger(chapter.number) })} · ${
                textOf(locale.value, topic.title) ||
                t('curriculum.outline.topicNumber', { number: formatInteger(index + 1) })
            }`,
        })),
    ),
);

function onBeforeUnload(event: BeforeUnloadEvent): void {
    if (dirty.value || importing.value) {
        event.preventDefault();
        event.returnValue = '';
    }
}

// Opening another version keeps this page mounted (only the route parameter changes), so both guards ask.
const confirmLeave = (): boolean =>
    (!dirty.value || window.confirm(t('studio.leaveUnsaved'))) &&
    (!importing.value || window.confirm(t('studio.leaveImporting')));
onBeforeRouteLeave(confirmLeave);
onBeforeRouteUpdate((to, from) =>
    to.params.contentVersionId === from.params.contentVersionId ? true : confirmLeave(),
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
            <RouterLink class="panel-back" :to="{ name: 'admin-contents' }">{{
                t('authoring.version.back')
            }}</RouterLink>
        </template>
        <template v-if="data" #actions>
            <RouterLink
                class="btn btn--ghost"
                :to="{ name: 'admin-content-preview', params: { contentVersionId: data.id } }"
                data-testid="preview-link"
                >{{ t('authoring.version.preview') }}</RouterLink
            >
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
        <PanelAlert
            v-if="importDropped"
            tone="warning"
            :message="t('authoring.scene.dropped')"
            data-testid="import-dropped"
        />

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="data">
                <section class="panel-card" aria-labelledby="content-version-facts">
                    <h2 id="content-version-facts" class="sr-only">{{ t('authoring.version.facts') }}</h2>
                    <dl class="p-facts">
                        <div>
                            <dt>{{ t('authoring.version.kind') }}</dt>
                            <dd>{{ t(`lessons.kinds.${data.kind}`) }} · {{ t(`authoring.anchors.${data.anchor}`) }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('authoring.version.curriculum') }}</dt>
                            <dd>
                                {{ curriculumName }}
                                <span class="p-facts__meta">{{
                                    t('authoring.version.curriculumVersion', {
                                        number: formatInteger(data.curriculum_version.version_number),
                                        edition: data.curriculum_version.textbook_edition,
                                    })
                                }}</span>
                            </dd>
                        </div>
                        <div>
                            <dt>{{ t('authoring.version.author') }}</dt>
                            <dd>
                                {{ data.author.display_name ?? t('studio.unnamed') }}
                                <span v-if="data.is_own" class="p-facts__meta">{{ t('authoring.yours') }}</span>
                            </dd>
                        </div>
                        <div v-if="data.submitted_at">
                            <dt>{{ t('authoring.version.submittedAt') }}</dt>
                            <dd>{{ formatDateTime(data.submitted_at) }}</dd>
                        </div>
                        <div v-if="data.published_at">
                            <dt>{{ t('authoring.version.publishedAt') }}</dt>
                            <dd>
                                {{ formatDateTime(data.published_at) }}
                                <span v-if="data.published_by" class="p-facts__meta">{{
                                    data.published_by.display_name ?? t('studio.unnamed')
                                }}</span>
                            </dd>
                        </div>
                        <div v-if="data.withdrawn_at">
                            <dt>{{ t('authoring.version.withdrawnAt') }}</dt>
                            <dd>{{ formatDateTime(data.withdrawn_at) }}</dd>
                        </div>
                    </dl>
                    <p
                        v-if="!data.curriculum_version.is_current"
                        class="authoring-outdated"
                        data-testid="outdated-notice"
                    >
                        {{
                            data.allowed_actions.save
                                ? t('authoring.version.outdatedDraft')
                                : t('authoring.version.outdated')
                        }}
                    </p>
                </section>

                <ReviewMessage :history="data.history" :status="data.status" />

                <WorkflowBar
                    :actions="data.allowed_actions"
                    :status="data.status"
                    :is-own="data.is_own"
                    :dirty="dirty"
                    :blocked-reason="importing ? t('studio.waitForImport') : ''"
                    :run="transition"
                />

                <section
                    v-if="choosingTopic"
                    class="panel-card"
                    aria-labelledby="choose-topic-title"
                    data-testid="choose-topic"
                >
                    <h2 id="choose-topic-title" class="panel-card__title">
                        {{ t('authoring.version.chooseTopicTitle') }}
                    </h2>
                    <p class="panel-card__lede">{{ t('authoring.version.chooseTopicText') }}</p>
                    <form class="p-form" novalidate @submit.prevent="createWithTopic">
                        <FormField
                            v-slot="{ id, describedBy, invalid }"
                            :label="t('authoring.anchor.topic')"
                            :error="newTopicError"
                        >
                            <select
                                :id="id"
                                v-model="newTopic"
                                class="p-field__control"
                                name="curriculum_topic_id"
                                :aria-describedby="describedBy"
                                :aria-invalid="invalid ? 'true' : undefined"
                            >
                                <option value="">{{ t('authoring.anchor.chooseTopic') }}</option>
                                <option v-for="choice in topicChoices" :key="choice.id" :value="choice.id">
                                    {{ choice.label }}
                                </option>
                            </select>
                        </FormField>
                        <div class="p-actions">
                            <button
                                type="submit"
                                class="btn btn--brand btn--sm"
                                :disabled="creating"
                                :aria-busy="creating ? 'true' : undefined"
                            >
                                {{ t('authoring.version.createWithTopic') }}
                            </button>
                            <button type="button" class="btn btn--ghost btn--sm" @click="choosingTopic = false">
                                {{ t('panel.common.cancel') }}
                            </button>
                        </div>
                    </form>
                </section>

                <ProblemList :problems="problems.problems" :problem-count="problems.count" :describe="describe" />

                <LessonDocumentEditor
                    v-if="draft"
                    :draft="draft"
                    :kind="data.kind"
                    :anchor="data.anchor"
                    :outline="outline"
                    :media="data.media"
                    :concepts="data.concepts"
                    :misconceptions="data.available_misconceptions ?? []"
                    :preview-to="previewAsSlides"
                    :errors="errors"
                    :saving="saving"
                    :dirty="dirty"
                    @save="save"
                />
                <section v-else class="panel-card" aria-labelledby="content-summary-title" data-testid="lesson-summary">
                    <h2 id="content-summary-title" class="panel-card__title">{{ t('authoring.version.lesson') }}</h2>
                    <p class="p-note">{{ t('authoring.version.readOnly') }}</p>
                    <dl class="p-facts">
                        <div>
                            <dt>{{ t('authoring.fields.titleBn') }}</dt>
                            <dd lang="bn">{{ data.title.bn ?? '—' }}</dd>
                        </div>
                        <div v-if="data.title.en">
                            <dt>{{ t('authoring.fields.titleEn') }}</dt>
                            <dd lang="en">{{ data.title.en }}</dd>
                        </div>
                        <div v-if="place">
                            <dt>{{ t('authoring.anchor.topic') }}</dt>
                            <dd>{{ place }}</dd>
                        </div>
                        <div v-if="data.concepts.length">
                            <dt>{{ t('authoring.anchor.concepts') }}</dt>
                            <dd>
                                {{
                                    data.concepts
                                        .map((concept) => textOf(locale, concept.name) || concept.key)
                                        .join(', ')
                                }}
                            </dd>
                        </div>
                        <div v-if="data.kind === 'practice'" data-testid="practice-target-summary">
                            <dt>{{ t('authoring.practice.target') }}</dt>
                            <dd>
                                {{
                                    data.practice_target
                                        ? misconceptionName(data.practice_target.learning_misconception_id)
                                        : t('authoring.practice.noTarget')
                                }}
                            </dd>
                        </div>
                        <div v-for="entry in blockCounts" :key="entry.variant">
                            <dt>{{ t(`lessons.variants.${entry.variant}`) }}</dt>
                            <dd>{{ entry.label }}</dd>
                        </div>
                    </dl>
                </section>

                <template v-if="!draft">
                    <section class="panel-card" aria-labelledby="content-checks-title" data-testid="checks-read-only">
                        <h2 id="content-checks-title" class="panel-card__title">{{ t('authoring.checks.title') }}</h2>
                        <CheckQuestionsView
                            :questions="data.check_questions ?? []"
                            :concepts="data.concepts"
                            :misconceptions="data.available_misconceptions ?? []"
                        />
                    </section>
                    <section
                        v-if="decks.length"
                        class="panel-card"
                        aria-labelledby="content-decks-title"
                        data-testid="slides-read-only"
                    >
                        <h2 id="content-decks-title" class="panel-card__title">{{ t('authoring.slides.title') }}</h2>
                        <div
                            v-for="deck in decks"
                            :key="`${deck.variant}-${deck.lang}`"
                            class="authoring-deck-view"
                            :data-variant="deck.variant"
                        >
                            <h3 class="authoring-deck-view__title">
                                {{ t(`lessons.variants.${deck.variant}`) }} ·
                                {{ t(`authoring.blocks.languages.${deck.lang}`) }}
                            </h3>
                            <SlideDeckView :slides="deck.slides" :lang="deck.lang" source="slides" />
                            <template v-for="slide in deck.slides" :key="slide.key">
                                <SceneDeckStrip
                                    v-if="slide.kind === 'scene'"
                                    :scene="slide.scene"
                                    :lang="deck.lang"
                                    :url-of="(id: string) => slide.scene.media[id]?.url ?? null"
                                />
                            </template>
                        </div>
                    </section>
                </template>

                <section v-if="data.versions.length > 1" class="panel-card" aria-labelledby="content-versions-title">
                    <h2 id="content-versions-title" class="panel-card__title">{{ t('authoring.version.versions') }}</h2>
                    <div v-scroll-region class="data-table-wrap">
                        <table class="data-table">
                            <caption class="sr-only">
                                {{
                                    t('authoring.version.versions')
                                }}
                            </caption>
                            <thead>
                                <tr>
                                    <th scope="col">{{ t('authoring.version.columns.version') }}</th>
                                    <th scope="col">{{ t('authoring.version.columns.status') }}</th>
                                    <th scope="col">{{ t('authoring.version.columns.published') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="entry in data.versions" :key="entry.id">
                                    <td>
                                        <span v-if="entry.id === data.id" aria-current="page">{{
                                            t('authoring.versionNumber', {
                                                number: formatInteger(entry.version_number),
                                            })
                                        }}</span>
                                        <RouterLink
                                            v-else
                                            :to="{
                                                name: 'admin-content-version',
                                                params: { contentVersionId: entry.id },
                                            }"
                                            >{{
                                                t('authoring.versionNumber', {
                                                    number: formatInteger(entry.version_number),
                                                })
                                            }}</RouterLink
                                        >
                                    </td>
                                    <td><StudioStatusBadge :status="entry.status" /></td>
                                    <td>{{ entry.published_at ? formatDateTime(entry.published_at) : '—' }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <VersionHistory :history="data.history" :load="(page) => api.events(data!.id, { page })" />
            </template>
        </LoadState>
    </PanelLayout>
</template>
