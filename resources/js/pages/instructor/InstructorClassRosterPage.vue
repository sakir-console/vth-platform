<script setup lang="ts">
/**
 * The students of one class the instructor teaches: name, roll number and
 * enrollment status only. The API refuses any assignment that is not the
 * instructor's own and active.
 */
import { computed, onMounted, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';

import LoadState from '@/components/panel/LoadState.vue';
import PaginationNav from '@/components/panel/PaginationNav.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useAcademicApi } from '@/composables/useAcademicApi';
import { useLoader } from '@/composables/useLoader';
import { useRouteScope } from '@/composables/useRouteScope';
import { vScrollRegion } from '@/directives/scrollRegion';
import { useInstructorNav } from '@/composables/usePanelNav';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { pausedClassTools } from '@/utils/assessments';
import { localizedName } from '@/utils/institutes';

const { t, locale } = useI18n();
const route = useRoute();
const router = useRouter();
const api = useAcademicApi();
const auth = useAuthStore();

const instituteId = computed(() => String(route.params.instituteId));
const nav = useInstructorNav(instituteId);
const assignmentId = computed(() => String(route.params.assignmentId));
const page = computed(() => Number(route.query.page ?? 1));
/** The lesson library for a class needs both the academics and the content library features (§9.3). */
const canViewCurriculum = computed(() =>
    auth.hasInstitutePermission(instituteId.value, 'institute.assigned_content.view'),
);

/** Phase 5 class tools, each behind its own permission from /me (§9.2); navigation only. */
const canViewInsights = computed(() => auth.hasInstitutePermission(instituteId.value, 'institute.class_insights.view'));
const canManageChecks = computed(() => auth.hasInstitutePermission(instituteId.value, 'institute.assessments.manage'));
/** Class tools the institute has paused (D-101): explained instead of silently missing. */
const pausedTools = computed(() => pausedClassTools(auth.instituteContexts, instituteId.value));

const { data, loading, error, run } = useLoader(
    () => api.myClassStudents(instituteId.value, assignmentId.value, { page: page.value }),
    {
        scope: useRouteScope('instituteId', 'assignmentId'),
    },
);

const title = computed(() =>
    data.value === null
        ? t('academics.myClasses.title')
        : t('academics.myClasses.rosterTitle', {
              subject: localizedName(locale.value, data.value.meta.subject.name, data.value.meta.subject.name_en),
              section: data.value.meta.section.name,
          }),
);

function go(next: number): void {
    void router.replace({ query: { ...route.query, page: String(next) } });
}

watch(page, run);
onMounted(run);
</script>

<template>
    <PanelLayout :nav="nav" :title="title">
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'instructor-classes', params: { instituteId } }">{{
                t('academics.myClasses.rosterBack')
            }}</RouterLink>
        </template>

        <template v-if="canViewCurriculum || canViewInsights || canManageChecks" #actions>
            <RouterLink
                v-if="canViewCurriculum"
                class="btn btn--ghost btn--sm"
                :to="{ name: 'instructor-class-curriculum', params: { instituteId, assignmentId } }"
                >{{ t('lessons.library.openCurriculum') }}</RouterLink
            >
            <RouterLink
                v-if="canViewInsights"
                class="btn btn--ghost btn--sm"
                :to="{ name: 'instructor-class-insights', params: { instituteId, assignmentId } }"
                data-testid="class-insights-link"
                >{{ t('insights.nav.classInsights') }}</RouterLink
            >
            <RouterLink
                v-if="canManageChecks"
                class="btn btn--ghost btn--sm"
                :to="{ name: 'instructor-assessments', params: { instituteId, assignmentId } }"
                data-testid="class-checks-link"
                >{{ t('assessments.nav') }}</RouterLink
            >
        </template>

        <PanelAlert
            v-for="feature in pausedTools"
            :key="feature"
            tone="warning"
            :message="t('features.paused.staff', { feature: t(`features.names.${feature}`) })"
            data-testid="class-tool-paused"
        />

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="data">
                <p v-if="data.data.length === 0" class="p-empty">{{ t('academics.myClasses.rosterEmpty') }}</p>
                <template v-else>
                    <div v-scroll-region class="data-table-wrap">
                        <table class="data-table">
                            <caption class="sr-only">
                                {{
                                    title
                                }}
                            </caption>
                            <thead>
                                <tr>
                                    <th scope="col">{{ t('academics.myClasses.columns.roll') }}</th>
                                    <th scope="col">{{ t('academics.myClasses.columns.student') }}</th>
                                    <th scope="col">{{ t('academics.myClasses.columns.status') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="student in data.data" :key="student.enrollment_id">
                                    <td class="data-table__nowrap" dir="ltr">
                                        {{ student.roll_number ?? t('academics.roster.noRoll') }}
                                    </td>
                                    <td>{{ student.display_name ?? t('institute.members.unnamed') }}</td>
                                    <td>
                                        <span class="status-badge status-badge--success">{{
                                            t(`academics.status.${student.status}`)
                                        }}</span>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                    <PaginationNav :meta="data.meta" @page="go" />
                </template>
            </template>
        </LoadState>
    </PanelLayout>
</template>
