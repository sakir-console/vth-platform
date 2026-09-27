<script setup lang="ts">
/**
 * The institute's lesson library: every class subject of its draft and
 * active sessions with the published curriculum for it. Read-only; the API
 * scopes the list to this institute.
 */
import { computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';

import LoadState from '@/components/panel/LoadState.vue';
import { useDateFormat } from '@/composables/useDateFormat';
import { useLibraryApi } from '@/composables/useLibraryApi';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useInstituteNav } from '@/composables/usePanelNav';
import { useRouteScope } from '@/composables/useRouteScope';
import { vScrollRegion } from '@/directives/scrollRegion';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { localizedName } from '@/utils/institutes';

const { t, locale } = useI18n();
const { formatDate } = useDateFormat();
const { formatNumber } = useLocaleFormat();
const route = useRoute();
const api = useLibraryApi();

const instituteId = computed(() => String(route.params.instituteId));
const nav = useInstituteNav(instituteId);

const { data, loading, error, run } = useLoader((signal) => api.librarySubjects(instituteId.value, signal), {
    scope: useRouteScope('instituteId'),
});

onMounted(run);
</script>

<template>
    <PanelLayout
        :title="t('lessons.library.title')"
        :lede="t('lessons.library.lede')"
        :nav="nav"
        :nav-label="t('institute.navLabel')"
    >
        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="data">
                <p v-if="data.length === 0" class="p-empty">{{ t('lessons.library.empty') }}</p>
                <div v-else v-scroll-region class="data-table-wrap">
                    <table class="data-table">
                        <caption class="sr-only">
                            {{
                                t('lessons.library.title')
                            }}
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ t('lessons.library.columns.subject') }}</th>
                                <th scope="col">{{ t('lessons.library.columns.class') }}</th>
                                <th scope="col">{{ t('lessons.library.columns.session') }}</th>
                                <th scope="col">{{ t('lessons.library.columns.textbook') }}</th>
                                <th scope="col">{{ t('lessons.library.columns.lessons') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="row in data" :key="row.class_subject.id">
                                <td>
                                    <RouterLink
                                        :to="{
                                            name: 'institute-library-subject',
                                            params: { instituteId, classSubjectId: row.class_subject.id },
                                        }"
                                        >{{
                                            localizedName(
                                                locale,
                                                row.class_subject.subject.name,
                                                row.class_subject.subject.name_en,
                                            )
                                        }}</RouterLink
                                    >
                                </td>
                                <td>
                                    {{
                                        localizedName(
                                            locale,
                                            row.class_subject.level.name,
                                            row.class_subject.level.name_en,
                                        )
                                    }}
                                </td>
                                <td>
                                    {{ row.class_subject.session.name }}
                                    <span class="data-table__meta">{{
                                        t(`lessons.library.sessionStatus.${row.class_subject.session.status}`)
                                    }}</span>
                                </td>
                                <td>
                                    <template v-if="row.curriculum">
                                        {{ row.curriculum.textbook_title }}
                                        <span class="data-table__meta">{{
                                            t('lessons.library.edition', { edition: row.curriculum.textbook_edition })
                                        }}</span>
                                        <span class="data-table__meta">{{
                                            t('lessons.library.published', {
                                                date: formatDate(row.curriculum.published_at),
                                            })
                                        }}</span>
                                    </template>
                                    <span v-else class="p-note">{{ t('lessons.library.noCurriculumShort') }}</span>
                                </td>
                                <td class="data-table__nowrap">
                                    {{
                                        row.curriculum
                                            ? t('lessons.library.lessonCount', {
                                                  count: formatNumber(row.curriculum.lesson_count),
                                              })
                                            : '—'
                                    }}
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>
        </LoadState>
    </PanelLayout>
</template>
