<script setup lang="ts">
/**
 * The whole curriculum document of a draft: textbook details, outline,
 * concepts, prerequisites and the misconception catalogue (Phase 5), saved
 * together as one document (D-131).
 * Server errors arrive by their document path and are shown at the field.
 */
import '@css/panel/studio.css';

import { computed, shallowRef, watch } from 'vue';
import { useI18n } from 'vue-i18n';

import type { SectionTerm } from '@/api/contentTypes';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { type AnchoredError, anchorErrors, placeErrors } from '@/utils/errorAnchors';

import ConceptTableEditor from './ConceptTableEditor.vue';
import type { CurriculumDraft } from './draft';
import DraftInput from './DraftInput.vue';
import MisconceptionTableEditor from './MisconceptionTableEditor.vue';
import OutlineEditor from './OutlineEditor.vue';
import PrerequisiteTable from './PrerequisiteTable.vue';

const props = withDefaults(
    defineProps<{
        draft: CurriculumDraft;
        errors?: Record<string, string>;
        /** Submit problems by the field they are about (after a refused submit or publish). */
        problems?: Record<string, string>;
        cycle?: string[] | null;
        saving?: boolean;
        dirty?: boolean;
    }>(),
    { errors: () => ({}), problems: () => ({}), cycle: null, saving: false, dirty: false },
);
const emit = defineEmits<{ save: [] }>();

const TERMS: readonly SectionTerm[] = ['chapter', 'unit', 'lesson'];

const { t } = useI18n();
const { formatNumber } = useLocaleFormat();

/*
 * Server errors address chapters, topics, exercises, concepts and
 * prerequisites by index. They are anchored to those rows when they arrive
 * and shown at the rows' current positions, so an error follows its row when
 * rows are moved, added or removed (and goes away with a removed row).
 */
const anchored = shallowRef<AnchoredError[]>([]);
watch(
    () => props.errors,
    (errors) => {
        anchored.value = anchorErrors(errors, props.draft);
    },
    { immediate: true, flush: 'sync' },
);
/*
 * Submit problems are anchored the same way and shown at their fields like
 * field errors (aria-invalid, the error text linked by aria-describedby).
 * They are already listed in the problem list above the editor, so they do not
 * count towards the save error summary; a save error at the same field wins.
 */
const anchoredProblems = shallowRef<AnchoredError[]>([]);
watch(
    () => props.problems,
    (problems) => {
        anchoredProblems.value = anchorErrors(problems, props.draft);
    },
    { immediate: true, flush: 'sync' },
);
const saveErrors = computed(() => placeErrors(anchored.value, props.draft));
const fieldErrors = computed(() => ({ ...placeErrors(anchoredProblems.value, props.draft), ...saveErrors.value }));
const errorCount = computed(() => Object.keys(saveErrors.value).length);
</script>

<template>
    <form class="studio-editor" novalidate data-testid="curriculum-editor" @submit.prevent.self="emit('save')">
        <PanelAlert
            v-if="errorCount > 0"
            :message="t('curriculum.editor.errorSummary', { count: formatNumber(errorCount) })"
        />

        <section class="panel-card studio-editor-section" aria-labelledby="textbook-title">
            <h2 id="textbook-title" class="panel-card__title">{{ t('curriculum.editor.textbook') }}</h2>
            <div class="studio-grid">
                <DraftInput
                    v-model="draft.textbook_edition"
                    :label="t('curriculum.fields.edition')"
                    :hint="t('curriculum.fields.editionHint')"
                    name="textbook_edition"
                    :maxlength="40"
                    :error="fieldErrors.textbook_edition"
                />
                <div class="p-field">
                    <label class="p-field__label" for="curriculum-section-term">{{
                        t('curriculum.fields.sectionTerm')
                    }}</label>
                    <select
                        id="curriculum-section-term"
                        v-model="draft.section_term"
                        class="p-field__control"
                        name="section_term"
                        aria-describedby="curriculum-section-term-error"
                    >
                        <option v-for="term in TERMS" :key="term" :value="term">
                            {{ t(`curriculum.sectionTermNames.${term}`) }}
                        </option>
                    </select>
                    <span id="curriculum-section-term-error" class="p-field__error">{{
                        fieldErrors.section_term
                    }}</span>
                </div>
                <DraftInput
                    v-model="draft.page_count"
                    :label="t('curriculum.fields.pageCount')"
                    name="page_count"
                    numeric
                    optional
                    :error="fieldErrors.page_count"
                />
                <DraftInput
                    v-model="draft.textbook_title.bn"
                    :label="t('curriculum.fields.textbookTitleBn')"
                    name="textbook_title_bn"
                    :maxlength="150"
                    :error="fieldErrors['textbook_title.bn']"
                />
                <DraftInput
                    v-model="draft.textbook_title.en"
                    :label="t('curriculum.fields.textbookTitleEn')"
                    name="textbook_title_en"
                    lang="en"
                    optional
                    :maxlength="150"
                    :error="fieldErrors['textbook_title.en']"
                />
            </div>
        </section>

        <OutlineEditor :draft="draft" :errors="fieldErrors" />
        <ConceptTableEditor :draft="draft" :errors="fieldErrors" />
        <PrerequisiteTable :draft="draft" :errors="fieldErrors" :cycle="cycle" />
        <MisconceptionTableEditor :draft="draft" :errors="fieldErrors" />

        <div class="studio-savebar">
            <p class="p-note" role="status">
                {{ dirty ? t('curriculum.editor.unsaved') : t('curriculum.editor.allSaved') }}
            </p>
            <button
                type="submit"
                class="btn btn--brand"
                :disabled="saving"
                :aria-busy="saving ? 'true' : undefined"
                data-testid="save-document"
            >
                {{ saving ? t('panel.common.saving') : t('studio.actions.save') }}
            </button>
        </div>
    </form>
</template>
