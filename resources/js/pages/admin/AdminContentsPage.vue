<script setup lang="ts">
/**
 * Every lesson and refresher with its published and open versions. A lesson
 * published on an older curriculum version is marked as outdated. Authors
 * start new lessons here; the API decides who may.
 */
import '@css/panel/authoring.css';

import { computed, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import type { ContentListQuery, ContentListRow } from '@/api/content';
import type { ContentAnchor, ContentKind } from '@/api/contentTypes';
import FormField from '@/components/panel/FormField.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PaginationNav from '@/components/panel/PaginationNav.vue';
import StudioStatusBadge from '@/components/studio/StudioStatusBadge.vue';
import { useContentApi } from '@/composables/useContentApi';
import { useDateFormat } from '@/composables/useDateFormat';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useAdminNav } from '@/composables/usePanelNav';
import { vScrollRegion } from '@/directives/scrollRegion';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { localizedName } from '@/utils/institutes';
import { textOf } from '@/utils/studio';

const STATUSES = ['any', 'published', 'open', 'draft', 'in_review', 'withdrawn'] as const;
const KINDS: readonly ContentKind[] = ['lesson', 'refresher', 'practice', 'question_set'];
const ANCHORS: readonly ContentAnchor[] = ['topic', 'concept'];

const { t, locale } = useI18n();
const { formatDate } = useDateFormat();
const { formatInteger, formatDigits } = useLocaleFormat();
const auth = useAuthStore();
const api = useContentApi();
const nav = useAdminNav();

const canAuthor = computed(() => auth.hasPlatformPermission('platform.content.author'));

const filters = reactive<{
    status: (typeof STATUSES)[number];
    kind: ContentKind | '';
    anchor: ContentAnchor | '';
    q: string;
}>({ status: 'any', kind: '', anchor: '', q: '' });
const query = ref<ContentListQuery>({ page: 1 });

const { data: page, loading, error, run } = useLoader((signal) => api.contents(query.value, signal));

function apply(): void {
    query.value = {
        status: filters.status === 'any' ? undefined : filters.status,
        kind: filters.kind || undefined,
        anchor: filters.anchor || undefined,
        q: filters.q.trim() || undefined,
        page: 1,
    };
    void run();
}

function go(target: number): void {
    query.value = { ...query.value, page: target };
    void run();
}

function titleOf(row: ContentListRow): string {
    return textOf(locale.value, row.title) || t('authoring.list.untitled');
}

function curriculumOf(row: ContentListRow): string {
    const { subject, level } = row.curriculum;

    return `${localizedName(locale.value, subject.name, subject.name_en)} — ${localizedName(locale.value, level.name, level.name_en)}`;
}

/** "Chapter 4 · topic · Page 28 · Problem 3", or the concepts of a concept lesson. */
function placeOf(row: ContentListRow): string {
    if (row.topic === null) {
        return row.concepts.map((concept) => textOf(locale.value, concept.name) || concept.key).join(', ');
    }

    return [
        t('authoring.list.chapter', { number: formatInteger(row.topic.chapter_number) }),
        textOf(locale.value, row.topic.title),
        row.exercise
            ? t('lessons.textbook.exercise', {
                  page: formatInteger(row.exercise.page_number),
                  label: formatDigits(row.exercise.label),
              })
            : '',
    ]
        .filter((part) => part !== '')
        .join(' · ');
}

onMounted(run);
</script>

<template>
    <PanelLayout
        :title="t('authoring.list.title')"
        :lede="t('authoring.list.lede')"
        :nav="nav"
        :nav-label="t('admin.navLabelContent')"
    >
        <template v-if="canAuthor" #actions>
            <RouterLink class="btn btn--brand" :to="{ name: 'admin-content-new' }">{{
                t('authoring.list.new')
            }}</RouterLink>
        </template>

        <form class="panel-card" role="search" novalidate @submit.prevent="apply">
            <div class="p-filters">
                <FormField v-slot="{ id }" :label="t('authoring.list.filters.search')">
                    <input
                        :id="id"
                        v-model="filters.q"
                        class="p-field__control"
                        type="search"
                        name="q"
                        maxlength="100"
                    />
                </FormField>
                <FormField v-slot="{ id }" :label="t('authoring.list.filters.status')">
                    <select :id="id" v-model="filters.status" class="p-field__control" name="status">
                        <option v-for="status in STATUSES" :key="status" :value="status">
                            {{ t(`authoring.list.statuses.${status}`) }}
                        </option>
                    </select>
                </FormField>
                <FormField v-slot="{ id }" :label="t('authoring.list.filters.kind')">
                    <select :id="id" v-model="filters.kind" class="p-field__control" name="kind">
                        <option value="">{{ t('panel.common.all') }}</option>
                        <option v-for="kind in KINDS" :key="kind" :value="kind">
                            {{ t(`lessons.kinds.${kind}`) }}
                        </option>
                    </select>
                </FormField>
                <FormField v-slot="{ id }" :label="t('authoring.list.filters.anchor')">
                    <select :id="id" v-model="filters.anchor" class="p-field__control" name="anchor">
                        <option value="">{{ t('panel.common.all') }}</option>
                        <option v-for="anchor in ANCHORS" :key="anchor" :value="anchor">
                            {{ t(`authoring.anchors.${anchor}`) }}
                        </option>
                    </select>
                </FormField>
                <div class="p-actions">
                    <button type="submit" class="btn btn--ghost">{{ t('authoring.list.filters.apply') }}</button>
                </div>
            </div>
        </form>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="page">
                <p v-if="page.data.length === 0" class="p-empty">{{ t('authoring.list.empty') }}</p>
                <div v-else v-scroll-region class="data-table-wrap">
                    <table class="data-table" data-testid="contents-table">
                        <caption class="sr-only">
                            {{
                                t('authoring.list.title')
                            }}
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ t('authoring.list.columns.lesson') }}</th>
                                <th scope="col">{{ t('authoring.list.columns.place') }}</th>
                                <th scope="col">{{ t('authoring.list.columns.published') }}</th>
                                <th scope="col">{{ t('authoring.list.columns.open') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in page.data" :key="row.id">
                                <td>
                                    <RouterLink
                                        :to="{
                                            name: 'admin-content-version',
                                            params: { contentVersionId: row.latest_version_id },
                                        }"
                                        >{{ titleOf(row) }}</RouterLink
                                    >
                                    <span class="data-table__meta">
                                        {{ t(`lessons.kinds.${row.kind}`) }} · {{ curriculumOf(row) }}
                                    </span>
                                </td>
                                <td>
                                    <span class="data-table__meta">{{ t(`authoring.anchors.${row.anchor}`) }}</span>
                                    {{ placeOf(row) }}
                                </td>
                                <td>
                                    <template v-if="row.published">
                                        <RouterLink
                                            :to="{
                                                name: 'admin-content-version',
                                                params: { contentVersionId: row.published.version_id },
                                            }"
                                            >{{
                                                t('authoring.versionNumber', {
                                                    number: formatInteger(row.published.version_number),
                                                })
                                            }}</RouterLink
                                        >
                                        <span class="data-table__meta">
                                            {{ formatDate(row.published.published_at) }} ·
                                            {{
                                                t('authoring.list.variantCount', {
                                                    count: formatInteger(row.published.variants.length),
                                                })
                                            }}
                                        </span>
                                        <span
                                            v-if="row.published.outdated"
                                            class="authoring-outdated"
                                            data-testid="outdated"
                                            >{{ t('authoring.list.outdated') }}</span
                                        >
                                    </template>
                                    <span v-else class="p-note">{{ t('authoring.list.noPublished') }}</span>
                                </td>
                                <td>
                                    <template v-if="row.open">
                                        <RouterLink
                                            :to="{
                                                name: 'admin-content-version',
                                                params: { contentVersionId: row.open.version_id },
                                            }"
                                            >{{
                                                t('authoring.versionNumber', {
                                                    number: formatInteger(row.open.version_number),
                                                })
                                            }}</RouterLink
                                        >
                                        <StudioStatusBadge :status="row.open.status" />
                                        <span class="data-table__meta">
                                            {{ row.open.author.display_name ?? t('studio.unnamed') }}
                                            <template v-if="row.open.is_own"> · {{ t('authoring.yours') }}</template>
                                        </span>
                                    </template>
                                    <span v-else class="p-note">—</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
                <PaginationNav v-if="page.meta.last_page > 1" :meta="page.meta" @page="go" />
            </template>
        </LoadState>
    </PanelLayout>
</template>
