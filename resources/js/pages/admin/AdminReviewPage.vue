<script setup lang="ts">
/**
 * What waits for review, oldest first: curriculum versions (for curriculum
 * reviewers) and lessons (for lesson reviewers). A version the viewer wrote
 * is marked and offers no action: another reviewer must review it (four
 * eyes). The API enforces this again on every review action.
 */
import '@css/panel/authoring.css';

import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import type { ContentListRow } from '@/api/content';
import type { CurriculumOffering } from '@/api/curriculum';
import LoadState from '@/components/panel/LoadState.vue';
import PaginationNav from '@/components/panel/PaginationNav.vue';
import { useContentApi } from '@/composables/useContentApi';
import { useCurriculumApi } from '@/composables/useCurriculumApi';
import { useDateFormat } from '@/composables/useDateFormat';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useAdminNav } from '@/composables/usePanelNav';
import { vScrollRegion } from '@/directives/scrollRegion';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { localizedName } from '@/utils/institutes';
import { textOf } from '@/utils/studio';

const { t, locale } = useI18n();
const { formatDateTime } = useDateFormat();
const { formatInteger } = useLocaleFormat();
const auth = useAuthStore();
const contentApi = useContentApi();
const curriculumApi = useCurriculumApi();
const nav = useAdminNav();

const reviewsCurricula = computed(() => auth.hasPlatformPermission('platform.curriculum.review'));
const reviewsLessons = computed(() => auth.hasPlatformPermission('platform.content.review'));
const lessonPage = ref(1);

const curricula = useLoader((signal) => curriculumApi.offerings(signal));
const lessons = useLoader((signal) =>
    contentApi.contents({ status: 'in_review', sort: 'submitted', page: lessonPage.value }, signal),
);

type InReview = CurriculumOffering & {
    curriculum: NonNullable<CurriculumOffering['curriculum']> & {
        open_version: NonNullable<NonNullable<CurriculumOffering['curriculum']>['open_version']>;
    };
};

const curriculumRows = computed(() =>
    (
        (curricula.data.value ?? []).filter(
            (offering) => offering.curriculum?.open_version?.status === 'in_review',
        ) as InReview[]
    ).sort((a, b) =>
        (a.curriculum.open_version.submitted_at ?? '').localeCompare(b.curriculum.open_version.submitted_at ?? ''),
    ),
);

function offeringName(level: CurriculumOffering['level'], subject: CurriculumOffering['subject']): string {
    return `${localizedName(locale.value, subject.name, subject.name_en)} — ${localizedName(locale.value, level.name, level.name_en)}`;
}

function lessonTitle(row: ContentListRow): string {
    return textOf(locale.value, row.title) || t('authoring.list.untitled');
}

function goLessons(target: number): void {
    lessonPage.value = target;
    void lessons.run();
}

onMounted(() => {
    if (reviewsCurricula.value) {
        void curricula.run();
    }

    if (reviewsLessons.value) {
        void lessons.run();
    }
});
</script>

<template>
    <PanelLayout
        :title="t('authoring.review.title')"
        :lede="t('authoring.review.lede')"
        :nav="nav"
        :nav-label="t('admin.navLabelContent')"
    >
        <section
            v-if="reviewsCurricula"
            class="panel-card"
            aria-labelledby="review-curricula"
            data-testid="review-curricula"
        >
            <h2 id="review-curricula" class="panel-card__title">{{ t('authoring.review.curricula') }}</h2>
            <LoadState :loading="curricula.loading.value" :error="curricula.error.value" @retry="curricula.run">
                <p v-if="curriculumRows.length === 0" class="p-empty">{{ t('authoring.review.emptyCurricula') }}</p>
                <div v-else v-scroll-region class="data-table-wrap">
                    <table class="data-table">
                        <caption class="sr-only">
                            {{
                                t('authoring.review.curricula')
                            }}
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ t('authoring.review.columns.item') }}</th>
                                <th scope="col">{{ t('authoring.review.columns.author') }}</th>
                                <th scope="col">{{ t('authoring.review.columns.submitted') }}</th>
                                <th scope="col">{{ t('authoring.review.columns.action') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in curriculumRows" :key="row.curriculum.open_version.id">
                                <td>
                                    {{ offeringName(row.level, row.subject) }}
                                    <span class="data-table__meta">
                                        {{
                                            t('authoring.versionNumber', {
                                                number: formatInteger(row.curriculum.open_version.version_number),
                                            })
                                        }}
                                        · {{ row.curriculum.open_version.textbook_edition }}
                                    </span>
                                </td>
                                <td>
                                    {{ row.curriculum.open_version.author.display_name ?? t('studio.unnamed') }}
                                    <span v-if="row.curriculum.open_version.is_own" class="authoring-own">{{
                                        t('authoring.review.own')
                                    }}</span>
                                </td>
                                <td>
                                    {{
                                        row.curriculum.open_version.submitted_at
                                            ? formatDateTime(row.curriculum.open_version.submitted_at)
                                            : '—'
                                    }}
                                </td>
                                <td>
                                    <span v-if="row.curriculum.open_version.is_own" class="p-note">—</span>
                                    <RouterLink
                                        v-else
                                        class="btn btn--brand btn--sm"
                                        :to="{
                                            name: 'admin-curriculum-version',
                                            params: { curriculumVersionId: row.curriculum.open_version.id },
                                        }"
                                        :aria-label="
                                            t('authoring.review.openNamed', {
                                                name: offeringName(row.level, row.subject),
                                            })
                                        "
                                        >{{ t('authoring.review.open') }}</RouterLink
                                    >
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </LoadState>
        </section>

        <section v-if="reviewsLessons" class="panel-card" aria-labelledby="review-lessons" data-testid="review-lessons">
            <h2 id="review-lessons" class="panel-card__title">{{ t('authoring.review.lessons') }}</h2>
            <LoadState :loading="lessons.loading.value" :error="lessons.error.value" @retry="lessons.run">
                <template v-if="lessons.data.value">
                    <p v-if="lessons.data.value.data.length === 0" class="p-empty">
                        {{ t('authoring.review.emptyLessons') }}
                    </p>
                    <div v-else v-scroll-region class="data-table-wrap">
                        <table class="data-table">
                            <caption class="sr-only">
                                {{
                                    t('authoring.review.lessons')
                                }}
                            </caption>
                            <thead>
                                <tr>
                                    <th scope="col">{{ t('authoring.review.columns.item') }}</th>
                                    <th scope="col">{{ t('authoring.review.columns.author') }}</th>
                                    <th scope="col">{{ t('authoring.review.columns.submitted') }}</th>
                                    <th scope="col">{{ t('authoring.review.columns.action') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="row in lessons.data.value.data" :key="row.id">
                                    <td>
                                        {{ lessonTitle(row) }}
                                        <span class="data-table__meta">
                                            {{ t(`lessons.kinds.${row.kind}`) }} ·
                                            {{ offeringName(row.curriculum.level, row.curriculum.subject) }}
                                            <template v-if="row.open">
                                                ·
                                                {{
                                                    t('authoring.versionNumber', {
                                                        number: formatInteger(row.open.version_number),
                                                    })
                                                }}
                                            </template>
                                        </span>
                                    </td>
                                    <td>
                                        {{ row.open?.author.display_name ?? t('studio.unnamed') }}
                                        <span v-if="row.open?.is_own" class="authoring-own">{{
                                            t('authoring.review.own')
                                        }}</span>
                                    </td>
                                    <td>{{ row.open?.submitted_at ? formatDateTime(row.open.submitted_at) : '—' }}</td>
                                    <td>
                                        <span v-if="!row.open || row.open.is_own" class="p-note">—</span>
                                        <RouterLink
                                            v-else
                                            class="btn btn--brand btn--sm"
                                            :to="{
                                                name: 'admin-content-version',
                                                params: { contentVersionId: row.open.version_id },
                                            }"
                                            :aria-label="t('authoring.review.openNamed', { name: lessonTitle(row) })"
                                            >{{ t('authoring.review.open') }}</RouterLink
                                        >
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <PaginationNav
                        v-if="lessons.data.value.meta.last_page > 1"
                        :meta="lessons.data.value.meta"
                        @page="goLessons"
                    />
                </template>
            </LoadState>
        </section>
    </PanelLayout>
</template>
