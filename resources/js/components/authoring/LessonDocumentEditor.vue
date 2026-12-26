<script setup lang="ts">
/**
 * The whole document of a lesson draft: its details, its place in the
 * curriculum, its blocks or slides in every way of explaining and its check
 * questions, saved together as one document. Server errors arrive by document path; each is shown at its
 * field, and the summary at the top lists them all with a button that opens
 * the right tab and moves focus to the field.
 *
 * Phase 5: a question set has no explanation and no minutes, only its place,
 * concepts and up to twenty questions; a practice set has the main
 * explanation only, one to five minutes and its target misconception.
 */
import '@css/panel/authoring.css';

import { computed, inject, nextTick, provide, ref, shallowRef, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import type { RouteLocationRaw } from 'vue-router';

import type { AvailableMisconception, MediaAsset } from '@/api/content';
import type { ContentAnchor, ContentKind, Locale, LocalizedText, Variant } from '@/api/contentTypes';
import { VARIANTS } from '@/api/contentTypes';
import type { CurriculumVersionDetail } from '@/api/curriculum';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { type AnchoredError, anchorErrors, placeErrors } from '@/utils/errorAnchors';
import { textOf } from '@/utils/studio';

import AnchorPicker from './AnchorPicker.vue';
import CheckQuestionsEditor, { type ConceptChoice } from './CheckQuestionsEditor.vue';
import { type LessonDraft, maxChecksFor, primaryOnly } from './draft';
import TextField from './fields/TextField.vue';
import { IMPORT_GATE } from './importGate';
import { createMediaIndex, MEDIA_INDEX } from './media';
import { describePath } from './paths';
import PracticeTargetField from './PracticeTargetField.vue';
import { keyNumber } from './slides/sceneSummary';
import VariantEditorTabs from './VariantEditorTabs.vue';

const props = withDefaults(
    defineProps<{
        draft: LessonDraft;
        kind: ContentKind;
        anchor: ContentAnchor;
        outline: CurriculumVersionDetail | null;
        media?: MediaAsset[];
        /** The concepts the version names, for their names when the outline is not loaded. */
        concepts?: { learning_concept_id: string; key: string; name: LocalizedText }[];
        /** The misconceptions wrong answers and a practice target may name (Phase 5). */
        misconceptions?: AvailableMisconception[];
        /** The preview page, linked from a way of explaining made from blocks ("see it as slides"). */
        previewTo?: RouteLocationRaw | null;
        errors?: Record<string, string>;
        saving?: boolean;
        dirty?: boolean;
    }>(),
    {
        media: () => [],
        concepts: () => [],
        misconceptions: () => [],
        previewTo: null,
        errors: () => ({}),
        saving: false,
        dirty: false,
    },
);
const emit = defineEmits<{ save: [] }>();

const { t, locale } = useI18n();
const { formatInteger } = useLocaleFormat();
const summaryId = useId();
const waitId = useId();
const form = ref<HTMLFormElement | null>(null);
const selected = ref<Variant>('primary');

/** A PowerPoint file that is being converted or uploaded: Saving would replace the draft under it. */
const gate = inject(IMPORT_GATE, null);
const importing = computed(() => (gate?.working ?? 0) > 0);

function submit(): void {
    if (!importing.value) {
        emit('save');
    }
}

const index = createMediaIndex(props.media);
provide(MEDIA_INDEX, index);
watch(
    () => props.media,
    (assets) => assets.forEach((asset) => index.set(asset.id, asset)),
);

/*
 * Server errors address blocks by index. They are anchored to the blocks
 * when they arrive and shown at the blocks' current positions, so an error
 * follows its block when blocks are moved, added or removed (and goes away
 * with a removed block).
 */
const PATHS = { transparent: ['translations'] } as const;
const anchored = shallowRef<AnchoredError[]>([]);
watch(
    () => props.errors,
    (errors) => {
        anchored.value = anchorErrors(errors, props.draft, PATHS);
    },
    { immediate: true, flush: 'sync' },
);
const fieldErrors = computed(() => placeErrors(anchored.value, props.draft, PATHS));

/**
 * A PowerPoint file was chosen for the deck at `prefix` (`slides.primary.0.translations.bn.scene`): what the last
 * save found wrong in the old deck is not about the new one. Only the anchored list is filtered, so the other
 * errors keep their rows.
 */
function dropSceneErrors(prefix: string): void {
    anchored.value = anchored.value.filter((entry) => {
        const [placed] = Object.keys(placeErrors([entry], props.draft, PATHS));

        return placed === undefined || !(placed === prefix || placed.startsWith(`${prefix}.`));
    });
}

/** The draft's concepts, by name, for tagging check questions. */
const conceptChoices = computed<ConceptChoice[]>(() =>
    props.draft.learning_concept_ids.map((id) => {
        const known =
            props.outline?.concepts.find((concept) => concept.learning_concept_id === id) ??
            props.concepts.find((concept) => concept.learning_concept_id === id);

        return { id, label: known ? textOf(locale.value, known.name) || known.key : id };
    }),
);

const questionSet = computed(() => props.kind === 'question_set');
/** Refreshers and practice sets need their minutes (1–5); lessons may leave them out. */
const minutesRequired = computed(() => primaryOnly(props.kind));
const minutesHint = computed(() =>
    props.kind === 'practice'
        ? t('authoring.fields.minutesHintPractice')
        : props.kind === 'refresher'
          ? t('authoring.fields.minutesHintRefresher')
          : t('authoring.fields.minutesHint'),
);

/**
 * The number the author knows a slide of a PowerPoint file by when a server error points at it
 * (`slides.primary.0.translations.bn.scene.slides.2.alt`): its place in the file, which is not its place in the
 * scene when PowerPoint hid a slide that nothing links to.
 */
function sceneSlideNumber(path: string, index: number): number {
    const match = /^slides\.([a-z_]+)\.(\d+)\.translations\.(bn|en)\.scene\./.exec(path);
    const scene =
        match === null
            ? null
            : props.draft.slides[match[1] as Variant]?.[Number(match[2])]?.[match[3] as Locale]?.scene;
    const key = scene?.slides[index]?.key;

    return (key === undefined ? null : keyNumber(key)) ?? index + 1;
}

const summary = computed(() =>
    Object.entries(fieldErrors.value).map(([path, message]) => ({
        path,
        message,
        where: describePath(path, t, formatInteger, (index) => sceneSlideNumber(path, index)),
    })),
);

/** Opens the tab the path belongs to and focuses its control, or the nearest enclosing part. */
async function goTo(path: string): Promise<void> {
    const parts = path.split('.');

    if ((parts[0] === 'variants' || parts[0] === 'slides') && VARIANTS.includes(parts[1] as Variant)) {
        selected.value = parts[1] as Variant;
    }

    await nextTick();

    for (let length = parts.length; length > 0; length--) {
        const element = form.value?.querySelector<HTMLElement>(`[data-path="${parts.slice(0, length).join('.')}"]`);

        if (element) {
            const target = element.matches('input, select, textarea, button')
                ? element
                : element.querySelector<HTMLElement>('input, select, textarea, button');
            element.scrollIntoView?.({ block: 'center' });
            target?.focus();

            return;
        }
    }
}

/** After a refused save, the summary takes focus so the author hears what to fix. */
watch(
    () => props.errors,
    async (errors) => {
        if (Object.keys(errors).length > 0) {
            await nextTick();
            document.getElementById(summaryId)?.focus();
        }
    },
);
</script>

<template>
    <form ref="form" class="authoring-editor" novalidate data-testid="lesson-editor" @submit.prevent.self="submit">
        <div v-if="summary.length" :id="summaryId" class="authoring-summary" tabindex="-1" data-testid="error-summary">
            <PanelAlert :message="t('authoring.editor.errorSummary', { count: formatInteger(summary.length) })">
                <ul class="authoring-summary__list">
                    <li v-for="entry in summary" :key="entry.path">
                        <button
                            type="button"
                            class="authoring-summary__link"
                            :data-target="entry.path"
                            @click="goTo(entry.path)"
                        >
                            {{ entry.where }}: {{ entry.message }}
                        </button>
                    </li>
                </ul>
            </PanelAlert>
        </div>

        <section class="panel-card" aria-labelledby="lesson-details-title">
            <h2 id="lesson-details-title" class="panel-card__title">{{ t('authoring.editor.details') }}</h2>
            <div class="authoring-grid authoring-grid--wide" data-testid="lesson-titles">
                <TextField
                    v-model="draft.title.bn"
                    :label="t('authoring.fields.titleBn')"
                    path="title.bn"
                    :errors="fieldErrors"
                    lang="bn"
                    :maxlength="150"
                />
                <TextField
                    v-model="draft.title.en"
                    :label="t('authoring.fields.titleEn')"
                    path="title.en"
                    :errors="fieldErrors"
                    lang="en"
                    :maxlength="150"
                    optional
                />
                <TextField
                    v-model="draft.summary.bn"
                    :label="t('authoring.fields.summaryBn')"
                    path="summary.bn"
                    :errors="fieldErrors"
                    lang="bn"
                    :maxlength="300"
                    optional
                    multiline
                />
                <TextField
                    v-model="draft.summary.en"
                    :label="t('authoring.fields.summaryEn')"
                    path="summary.en"
                    :errors="fieldErrors"
                    lang="en"
                    :maxlength="300"
                    optional
                    multiline
                />
            </div>
            <div class="authoring-grid">
                <TextField
                    v-model="draft.page_start"
                    :label="t('authoring.fields.pageStart')"
                    path="page_start"
                    :errors="fieldErrors"
                    numeric
                    optional
                />
                <TextField
                    v-model="draft.page_end"
                    :label="t('authoring.fields.pageEnd')"
                    path="page_end"
                    :errors="fieldErrors"
                    numeric
                    optional
                />
                <TextField
                    v-if="!questionSet"
                    v-model="draft.estimated_minutes"
                    :label="t('authoring.fields.minutes')"
                    :hint="minutesHint"
                    path="estimated_minutes"
                    :errors="fieldErrors"
                    numeric
                    :optional="!minutesRequired"
                />
            </div>
            <PracticeTargetField
                v-if="kind === 'practice'"
                v-model="draft.practice_target"
                :misconceptions="misconceptions"
                :concept-ids="draft.learning_concept_ids"
                :errors="fieldErrors"
            />
        </section>

        <section class="panel-card" aria-labelledby="lesson-place-title">
            <h2 id="lesson-place-title" class="panel-card__title">{{ t('authoring.editor.place') }}</h2>
            <AnchorPicker
                v-model:topic="draft.curriculum_topic_id"
                v-model:exercise="draft.curriculum_exercise_id"
                v-model:concepts="draft.learning_concept_ids"
                :outline="outline"
                :anchor="anchor"
                :errors="fieldErrors"
            />
        </section>

        <section v-if="questionSet" class="panel-card" data-testid="question-set-note">
            <p class="p-note">{{ t('authoring.questionSet.explanationHidden') }}</p>
        </section>
        <section v-else class="panel-card" aria-labelledby="lesson-variants-title">
            <h2 id="lesson-variants-title" class="panel-card__title">{{ t('authoring.editor.variants') }}</h2>
            <p class="panel-card__lede">{{ t('authoring.editor.variantsLede') }}</p>
            <VariantEditorTabs
                v-model="selected"
                :variants="draft.variants"
                :slides="draft.slides"
                :sources="draft.sources"
                :kind="kind"
                :errors="fieldErrors"
                :preview-to="previewTo"
                @scene-changed="dropSceneErrors"
            />
        </section>

        <section class="panel-card" aria-labelledby="lesson-checks-title">
            <h2 id="lesson-checks-title" class="panel-card__title">{{ t('authoring.checks.title') }}</h2>
            <CheckQuestionsEditor
                :questions="draft.check_questions"
                :concepts="conceptChoices"
                :errors="fieldErrors"
                :misconceptions="misconceptions"
                :max="maxChecksFor(kind)"
            />
        </section>

        <div class="authoring-savebar">
            <p class="p-note" role="status">
                {{ dirty ? t('authoring.editor.unsaved') : t('authoring.editor.allSaved') }}
            </p>
            <p v-if="importing" :id="waitId" class="p-note" role="status" data-testid="save-waits">
                {{ t('authoring.editor.saveWaitsForImport') }}
            </p>
            <button
                type="submit"
                class="btn btn--brand"
                :disabled="saving || importing"
                :aria-busy="saving ? 'true' : undefined"
                :aria-describedby="importing ? waitId : undefined"
                data-testid="save-document"
            >
                {{ saving ? t('panel.common.saving') : t('studio.actions.save') }}
            </button>
        </div>
    </form>
</template>
