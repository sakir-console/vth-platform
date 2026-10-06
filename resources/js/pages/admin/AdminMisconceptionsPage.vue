<script setup lang="ts">
/**
 * A curriculum's misconception catalogue (Phase 5, C1): every catalogued
 * misconception of the shown version with its concept, the child-facing
 * name, how many lesson questions, bank questions and practice sets link it
 * under the current published version, and warnings where practice material
 * is missing ("no practice set yet", "few linked questions"). A concept
 * filter narrows the table; authors start a practice set or a question set
 * for this curriculum from here. Counts are the API's; nothing is derived
 * from learners.
 */
import '@css/panel/studio.css';

import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';

import type { MisconceptionCatalogue } from '@/api/curriculum';
import LoadState from '@/components/panel/LoadState.vue';
import StudioStatusBadge from '@/components/studio/StudioStatusBadge.vue';
import { useCurriculumApi } from '@/composables/useCurriculumApi';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useAdminNav } from '@/composables/usePanelNav';
import { useRouteScope } from '@/composables/useRouteScope';
import { vScrollRegion } from '@/directives/scrollRegion';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { localizedName } from '@/utils/institutes';
import { textOf } from '@/utils/studio';

type Row = MisconceptionCatalogue['misconceptions'][number];
type Warning = Row['warnings'][number];

/** Warning codes with a label; any other code is not shown. */
const WARNINGS: ReadonlyMap<string, string> = new Map([
    ['no_practice_set', 'studio.misconceptionCatalogue.warnings.noPracticeSet'],
    ['few_links', 'studio.misconceptionCatalogue.warnings.fewLinks'],
]);

const { t, locale } = useI18n();
const { formatInteger } = useLocaleFormat();
const route = useRoute();
const auth = useAuthStore();
const api = useCurriculumApi();
const nav = useAdminNav();

const curriculumId = computed(() => String(route.params.curriculumId));
const concept = ref('');

const { data, loading, error, run } = useLoader(
    (signal) => api.misconceptionCatalogue(curriculumId.value, null, signal),
    {
        scope: useRouteScope('curriculumId'),
        reset: () => {
            concept.value = '';
        },
    },
);

const canAuthor = computed(() => auth.hasPlatformPermission('platform.content.author'));
const canViewCurriculum = computed(() => auth.hasPlatformPermission('platform.curriculum.view'));

const title = computed(() => {
    if (data.value === null) {
        return t('studio.misconceptionCatalogue.loading');
    }

    const { subject, level } = data.value.curriculum;

    return t('studio.misconceptionCatalogue.pageTitle', {
        subject: localizedName(locale.value, subject.name, subject.name_en),
        class: localizedName(locale.value, level.name, level.name_en),
    });
});

/** The concepts that have catalogued misconceptions, in catalogue order, for the filter. */
const concepts = computed(() => {
    const seen = new Map<string, string>();

    for (const row of data.value?.misconceptions ?? []) {
        seen.set(row.concept.learning_concept_id, textOf(locale.value, row.concept.name) || row.concept.key);
    }

    return [...seen.entries()].map(([id, name]) => ({ id, name }));
});

const rows = computed(() =>
    [...(data.value?.misconceptions ?? [])]
        .sort((a, b) => a.position - b.position)
        .filter((row) => concept.value === '' || row.concept.learning_concept_id === concept.value),
);

const warnings = (row: Row): string[] =>
    row.warnings
        .map((code: Warning) => WARNINGS.get(code))
        .filter((key): key is string => key !== undefined)
        .map((key) => t(key));

const newContent = (kind: 'practice' | 'question_set') => ({
    name: 'admin-content-new',
    query: { kind, curriculum: curriculumId.value },
});

onMounted(run);
</script>

<template>
    <PanelLayout
        :title="title"
        :lede="t('studio.misconceptionCatalogue.lede')"
        :nav="nav"
        :nav-label="t('admin.navLabelContent')"
    >
        <template #back>
            <RouterLink
                v-if="canViewCurriculum"
                class="panel-back"
                :to="{ name: 'admin-curriculum', params: { curriculumId } }"
                >{{ t('studio.misconceptionCatalogue.back') }}</RouterLink
            >
            <RouterLink v-else class="panel-back" :to="{ name: 'admin-contents' }">{{
                t('authoring.new.back')
            }}</RouterLink>
        </template>
        <template v-if="canAuthor && data?.curriculum_version" #actions>
            <RouterLink class="btn btn--ghost" :to="newContent('practice')" data-testid="new-practice-set">{{
                t('studio.misconceptionCatalogue.newPractice')
            }}</RouterLink>
            <RouterLink class="btn btn--ghost" :to="newContent('question_set')" data-testid="new-question-set">{{
                t('studio.misconceptionCatalogue.newQuestionSet')
            }}</RouterLink>
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="data">
                <section class="panel-card" aria-labelledby="catalogue-version">
                    <h2 id="catalogue-version" class="panel-card__title">
                        {{ t('studio.misconceptionCatalogue.version') }}
                    </h2>
                    <p v-if="data.curriculum_version === null" class="p-empty" data-testid="catalogue-no-version">
                        {{ t('studio.misconceptionCatalogue.noVersion') }}
                    </p>
                    <p v-else class="studio-catalogue__version">
                        {{
                            t('studio.misconceptionCatalogue.versionLine', {
                                number: formatInteger(data.curriculum_version.version_number),
                                edition: data.curriculum_version.textbook_edition,
                            })
                        }}
                        <StudioStatusBadge :status="data.curriculum_version.status" />
                    </p>
                    <p class="p-note">{{ t('studio.misconceptionCatalogue.usageNote') }}</p>
                </section>

                <section
                    v-if="data.curriculum_version"
                    class="panel-card"
                    aria-labelledby="catalogue-list"
                    data-testid="misconception-catalogue"
                >
                    <h2 id="catalogue-list" class="panel-card__title">
                        {{ t('studio.misconceptionCatalogue.title') }}
                    </h2>
                    <div v-if="concepts.length > 1" class="studio-inline">
                        <div class="p-field">
                            <label class="p-field__label" for="catalogue-concept">{{
                                t('studio.misconceptionCatalogue.conceptFilter')
                            }}</label>
                            <select
                                id="catalogue-concept"
                                v-model="concept"
                                class="p-field__control"
                                name="concept"
                                data-testid="catalogue-concept-filter"
                            >
                                <option value="">{{ t('studio.misconceptionCatalogue.allConcepts') }}</option>
                                <option v-for="entry in concepts" :key="entry.id" :value="entry.id">
                                    {{ entry.name }}
                                </option>
                            </select>
                        </div>
                    </div>
                    <p v-if="rows.length === 0" class="p-empty">{{ t('studio.misconceptionCatalogue.empty') }}</p>
                    <div v-else v-scroll-region class="data-table-wrap">
                        <table class="data-table data-table--cards studio-catalogue">
                            <caption class="sr-only">
                                {{
                                    t('studio.misconceptionCatalogue.caption')
                                }}
                            </caption>
                            <thead>
                                <tr>
                                    <th scope="col">{{ t('studio.misconceptionCatalogue.columns.misconception') }}</th>
                                    <th scope="col">{{ t('studio.misconceptionCatalogue.columns.concept') }}</th>
                                    <th scope="col">
                                        {{ t('studio.misconceptionCatalogue.columns.lessonQuestions') }}
                                    </th>
                                    <th scope="col">{{ t('studio.misconceptionCatalogue.columns.bankQuestions') }}</th>
                                    <th scope="col">{{ t('studio.misconceptionCatalogue.columns.practiceSets') }}</th>
                                    <th scope="col">{{ t('studio.misconceptionCatalogue.columns.warnings') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr
                                    v-for="row in rows"
                                    :key="row.learning_misconception_id"
                                    data-testid="catalogue-row"
                                >
                                    <th scope="row">
                                        {{ textOf(locale, row.title) || row.key }}
                                        <span class="data-table__meta" dir="ltr">{{ row.key }}</span>
                                        <span v-if="textOf(locale, row.learner_title)" class="data-table__meta">{{
                                            t('studio.misconceptionCatalogue.learnerTitle', {
                                                title: textOf(locale, row.learner_title),
                                            })
                                        }}</span>
                                    </th>
                                    <td :data-label="t('studio.misconceptionCatalogue.columns.concept')">
                                        {{ textOf(locale, row.concept.name) || row.concept.key }}
                                    </td>
                                    <td :data-label="t('studio.misconceptionCatalogue.columns.lessonQuestions')">
                                        {{ formatInteger(row.usage.lesson_questions) }}
                                    </td>
                                    <td :data-label="t('studio.misconceptionCatalogue.columns.bankQuestions')">
                                        {{ formatInteger(row.usage.bank_questions) }}
                                    </td>
                                    <td :data-label="t('studio.misconceptionCatalogue.columns.practiceSets')">
                                        {{ formatInteger(row.usage.practice_sets) }}
                                    </td>
                                    <td :data-label="t('studio.misconceptionCatalogue.columns.warnings')">
                                        <ul v-if="warnings(row).length" class="studio-catalogue__warnings">
                                            <li
                                                v-for="warning in warnings(row)"
                                                :key="warning"
                                                class="studio-gap"
                                                data-testid="catalogue-warning"
                                            >
                                                <span aria-hidden="true">⚠ </span>{{ warning }}
                                            </li>
                                        </ul>
                                        <span v-else>{{ t('studio.misconceptionCatalogue.noWarnings') }}</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </template>
        </LoadState>
    </PanelLayout>
</template>
