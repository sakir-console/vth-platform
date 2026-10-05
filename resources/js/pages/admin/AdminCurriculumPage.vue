<script setup lang="ts">
/**
 * One curriculum: its versions (newest first), a new version when the API
 * allows one, the coverage of the current version by lessons, and (Phase 5)
 * a link to its misconception catalogue.
 */
import { computed, onMounted, ref, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';

import type { SectionTerm } from '@/api/contentTypes';
import type { NewCurriculumVersionInput } from '@/api/curriculum';
import { ApiError } from '@/api/errors';
import CoverageTable from '@/components/curriculum/CoverageTable.vue';
import ConfirmDialog from '@/components/panel/ConfirmDialog.vue';
import FormField from '@/components/panel/FormField.vue';
import LoadState from '@/components/panel/LoadState.vue';
import StudioStatusBadge from '@/components/studio/StudioStatusBadge.vue';
import { useCurriculumApi } from '@/composables/useCurriculumApi';
import { useDateFormat } from '@/composables/useDateFormat';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useAdminNav } from '@/composables/usePanelNav';
import { useRouteScope } from '@/composables/useRouteScope';
import { vScrollRegion } from '@/directives/scrollRegion';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { fieldErrorsOf } from '@/utils/apiErrors';
import { localizedName } from '@/utils/institutes';
import { studioErrorMessage, textOf } from '@/utils/studio';

const TERMS: readonly SectionTerm[] = ['chapter', 'unit', 'lesson'];

const { t, locale } = useI18n();
const { formatDate } = useDateFormat();
const { formatInteger } = useLocaleFormat();
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const api = useCurriculumApi();
const nav = useAdminNav();

const curriculumId = computed(() => String(route.params.curriculumId));
const scope = useRouteScope('curriculumId');
const canViewCoverage = computed(() => auth.hasPlatformPermission('platform.content.view'));

const { data, loading, error, run } = useLoader((signal) => api.curriculum(curriculumId.value, signal), {
    scope,
    reset: () => {
        creating.value = false;
    },
});
const coverage = useLoader((signal) => api.coverage(curriculumId.value, signal), { scope, reload: loadCoverage });

/** Coverage is part of the lesson studio, so it loads only for accounts that may view lessons. */
function loadCoverage(): Promise<void> {
    return canViewCoverage.value ? coverage.run() : Promise.resolve();
}

const title = computed(() =>
    data.value === null
        ? t('curriculum.detail.loading')
        : t('curriculum.detail.title', {
              subject: localizedName(locale.value, data.value.subject.name, data.value.subject.name_en),
              class: localizedName(locale.value, data.value.level.name, data.value.level.name_en),
          }),
);

const creating = ref(false);
const busy = ref(false);
const dialogError = ref('');
const errors = ref<Record<string, string>>({});
const draft = ref<{ edition: string; titleBn: string; titleEn: string; term: SectionTerm | '' }>({
    edition: '',
    titleBn: '',
    titleEn: '',
    term: '',
});

function openCreate(): void {
    const current = data.value?.current_version;
    draft.value = {
        edition: '',
        titleBn: current?.textbook_title.bn ?? '',
        titleEn: current?.textbook_title.en ?? '',
        term: '',
    };
    errors.value = {};
    dialogError.value = '';
    creating.value = true;
}

async function create(): Promise<void> {
    const input: NewCurriculumVersionInput = {
        textbook_edition: draft.value.edition.trim(),
        textbook_title: { bn: draft.value.titleBn.trim(), en: draft.value.titleEn.trim() || null },
        section_term: draft.value.term === '' ? null : draft.value.term,
    };
    errors.value = {};
    dialogError.value = '';

    if (input.textbook_edition === '' || input.textbook_title.bn === '') {
        errors.value = {
            ...(input.textbook_edition === '' ? { textbook_edition: t('curriculum.fields.required') } : {}),
            ...(input.textbook_title.bn === '' ? { 'textbook_title.bn': t('curriculum.fields.required') } : {}),
        };

        return;
    }

    busy.value = true;

    try {
        const version = await api.createVersion(curriculumId.value, input);
        creating.value = false;
        await router.push({ name: 'admin-curriculum-version', params: { curriculumVersionId: version.id } });
    } catch (failure) {
        const open = failure instanceof ApiError ? failure.details.open_version_id : undefined;

        if (
            failure instanceof ApiError &&
            failure.code === 'curriculum_version.open_exists' &&
            typeof open === 'string'
        ) {
            creating.value = false;
            await router.push({ name: 'admin-curriculum-version', params: { curriculumVersionId: open } });

            return;
        }

        errors.value = fieldErrorsOf(failure);
        dialogError.value = Object.keys(errors.value).length ? '' : studioErrorMessage(failure, t);
    } finally {
        busy.value = false;
    }
}

watch(canViewCoverage, (allowed) => {
    if (allowed && coverage.data.value === null && scope() !== null) {
        void coverage.run();
    }
});

onMounted(() => {
    void run();
    void loadCoverage();
});
</script>

<template>
    <PanelLayout :title="title" :nav="nav" :nav-label="t('admin.navLabelContent')">
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'admin-curricula' }">{{
                t('curriculum.detail.back')
            }}</RouterLink>
        </template>
        <template v-if="data?.allowed_actions.create_version" #actions>
            <button type="button" class="btn btn--brand" @click="openCreate">
                {{ t('studio.actions.newVersion') }}
            </button>
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="data">
                <section class="panel-card" aria-labelledby="curriculum-versions">
                    <h2 id="curriculum-versions" class="panel-card__title">{{ t('curriculum.detail.versions') }}</h2>
                    <p v-if="data.versions.length === 0" class="p-empty">{{ t('curriculum.detail.noVersions') }}</p>
                    <div v-else v-scroll-region class="data-table-wrap">
                        <table class="data-table">
                            <caption class="sr-only">
                                {{
                                    t('curriculum.detail.versions')
                                }}
                            </caption>
                            <thead>
                                <tr>
                                    <th scope="col">{{ t('curriculum.detail.columns.version') }}</th>
                                    <th scope="col">{{ t('curriculum.detail.columns.textbook') }}</th>
                                    <th scope="col">{{ t('curriculum.detail.columns.status') }}</th>
                                    <th scope="col">{{ t('curriculum.detail.columns.author') }}</th>
                                    <th scope="col">{{ t('curriculum.detail.columns.dates') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="version in data.versions" :key="version.id">
                                    <td class="data-table__nowrap">
                                        <RouterLink
                                            :to="{
                                                name: 'admin-curriculum-version',
                                                params: { curriculumVersionId: version.id },
                                            }"
                                            >{{
                                                t('curriculum.versionNumber', {
                                                    number: formatInteger(version.version_number),
                                                })
                                            }}</RouterLink
                                        >
                                        <span v-if="data.current_version?.id === version.id" class="data-table__meta">{{
                                            t('curriculum.detail.current')
                                        }}</span>
                                    </td>
                                    <td>
                                        {{ textOf(locale, version.textbook_title) }}
                                        <span class="data-table__meta">{{
                                            t('lessons.library.edition', { edition: version.textbook_edition })
                                        }}</span>
                                    </td>
                                    <td><StudioStatusBadge :status="version.status" /></td>
                                    <td>
                                        {{ version.author.display_name ?? t('studio.unnamed') }}
                                        <span v-if="version.is_own" class="data-table__meta">{{
                                            t('curriculum.detail.yours')
                                        }}</span>
                                    </td>
                                    <td class="data-table__nowrap">
                                        <span v-if="version.published_at">{{
                                            t('curriculum.detail.publishedOn', {
                                                date: formatDate(version.published_at),
                                            })
                                        }}</span>
                                        <span v-else-if="version.submitted_at">{{
                                            t('curriculum.detail.submittedOn', {
                                                date: formatDate(version.submitted_at),
                                            })
                                        }}</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="panel-card" aria-labelledby="curriculum-misconceptions">
                    <h2 id="curriculum-misconceptions" class="panel-card__title">
                        {{ t('studio.misconceptionCatalogue.title') }}
                    </h2>
                    <p class="panel-card__lede">{{ t('studio.misconceptionCatalogue.linkLede') }}</p>
                    <div class="p-actions">
                        <RouterLink
                            class="btn btn--ghost btn--sm"
                            :to="{ name: 'admin-curriculum-misconceptions', params: { curriculumId: data.id } }"
                            data-testid="misconception-catalogue-link"
                            >{{ t('studio.misconceptionCatalogue.open') }}</RouterLink
                        >
                    </div>
                </section>

                <section v-if="canViewCoverage" class="panel-card" aria-labelledby="curriculum-coverage">
                    <h2 id="curriculum-coverage" class="panel-card__title">{{ t('curriculum.coverage.title') }}</h2>
                    <p class="panel-card__lede">{{ t('curriculum.coverage.lede') }}</p>
                    <LoadState :loading="coverage.loading.value" :error="coverage.error.value" @retry="coverage.run">
                        <CoverageTable v-if="coverage.data.value" :coverage="coverage.data.value" />
                    </LoadState>
                </section>
            </template>
        </LoadState>

        <ConfirmDialog
            :open="creating"
            :title="t('curriculum.newVersion.title')"
            :text="t('curriculum.newVersion.text')"
            :confirm-label="t('studio.actions.newVersion')"
            :busy="busy"
            :error="dialogError"
            @close="creating = false"
            @confirm="create"
        >
            <FormField
                v-slot="{ id, describedBy, invalid }"
                :label="t('curriculum.fields.edition')"
                :hint="t('curriculum.fields.editionHint')"
                :error="errors.textbook_edition"
            >
                <input
                    :id="id"
                    v-model="draft.edition"
                    class="p-field__control"
                    name="textbook_edition"
                    maxlength="40"
                    required
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid ? 'true' : undefined"
                />
            </FormField>
            <FormField
                v-slot="{ id, describedBy, invalid }"
                :label="t('curriculum.fields.textbookTitleBn')"
                :error="errors['textbook_title.bn']"
            >
                <input
                    :id="id"
                    v-model="draft.titleBn"
                    class="p-field__control"
                    name="textbook_title_bn"
                    maxlength="150"
                    required
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid ? 'true' : undefined"
                />
            </FormField>
            <FormField
                v-slot="{ id, describedBy, invalid }"
                :label="t('curriculum.fields.textbookTitleEn')"
                :error="errors['textbook_title.en']"
                optional
            >
                <input
                    :id="id"
                    v-model="draft.titleEn"
                    class="p-field__control"
                    name="textbook_title_en"
                    maxlength="150"
                    lang="en"
                    dir="ltr"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid ? 'true' : undefined"
                />
            </FormField>
            <FormField
                v-slot="{ id, describedBy }"
                :label="t('curriculum.fields.sectionTerm')"
                :hint="t('curriculum.newVersion.termHint')"
                :error="errors.section_term"
                optional
            >
                <select
                    :id="id"
                    v-model="draft.term"
                    class="p-field__control"
                    name="section_term"
                    :aria-describedby="describedBy"
                >
                    <option value="">{{ t('curriculum.newVersion.termDefault') }}</option>
                    <option v-for="term in TERMS" :key="term" :value="term">
                        {{ t(`curriculum.sectionTermNames.${term}`) }}
                    </option>
                </select>
            </FormField>
        </ConfirmDialog>
    </PanelLayout>
</template>
