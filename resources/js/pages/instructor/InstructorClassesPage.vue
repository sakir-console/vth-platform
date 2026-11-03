<script setup lang="ts">
/**
 * The classes the signed-in instructor teaches in the current session. The
 * API resolves the assignment again for every request, so a class disappears
 * as soon as the assignment ends.
 */
import { computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';

import LoadState from '@/components/panel/LoadState.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useAcademicApi } from '@/composables/useAcademicApi';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useInstructorNav } from '@/composables/usePanelNav';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { pausedClassTools } from '@/utils/assessments';
import { localizedName } from '@/utils/institutes';

const { t, locale } = useI18n();
const { formatNumber } = useLocaleFormat();
const route = useRoute();
const api = useAcademicApi();
const auth = useAuthStore();

const instituteId = computed(() => String(route.params.instituteId));
const nav = useInstructorNav(instituteId);
/** The lesson library for a class needs both the academics and the content library features (§9.3). */
const canViewCurriculum = computed(() =>
    auth.hasInstitutePermission(instituteId.value, 'institute.assigned_content.view'),
);
/** Phase 5 class tools, each behind its own permission from /me (§9.2); navigation only. */
const canViewInsights = computed(() => auth.hasInstitutePermission(instituteId.value, 'institute.class_insights.view'));
const canManageChecks = computed(() => auth.hasInstitutePermission(instituteId.value, 'institute.assessments.manage'));
/** Class tools the institute has paused (D-101): explained instead of silently missing. */
const pausedTools = computed(() => pausedClassTools(auth.instituteContexts, instituteId.value));

const { data, loading, error, run } = useLoader(() => api.myClasses(instituteId.value), {
    scope: useRouteScope('instituteId'),
});

onMounted(run);
</script>

<template>
    <PanelLayout :nav="nav" :title="t('academics.myClasses.title')" :lede="t('academics.myClasses.lede')">
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'instructor-workspace', params: { instituteId } }">{{
                t('instructors.workspace.title')
            }}</RouterLink>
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
                <p v-if="data.classes.length === 0" class="p-empty">{{ t('academics.myClasses.empty') }}</p>
                <section
                    v-for="entry in data.classes"
                    :key="entry.assignment_id"
                    class="panel-card"
                    :aria-labelledby="`class-${entry.assignment_id}`"
                >
                    <h2 :id="`class-${entry.assignment_id}`" class="panel-card__title">
                        {{ localizedName(locale, entry.subject.name, entry.subject.name_en) }}
                    </h2>
                    <dl class="p-facts">
                        <div>
                            <dt>{{ t('academics.student.class') }}</dt>
                            <dd>{{ localizedName(locale, entry.class.level.name, entry.class.level.name_en) }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('academics.student.section') }}</dt>
                            <dd>{{ entry.section.name }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('academics.class.students') }}</dt>
                            <dd>{{ t('academics.myClasses.students', { count: formatNumber(entry.students) }) }}</dd>
                        </div>
                    </dl>
                    <div class="p-actions">
                        <RouterLink
                            class="btn btn--ghost btn--sm"
                            :to="{
                                name: 'instructor-class-roster',
                                params: { instituteId, assignmentId: entry.assignment_id },
                            }"
                            >{{ t('academics.myClasses.openRoster') }}</RouterLink
                        >
                        <RouterLink
                            v-if="canViewCurriculum"
                            class="btn btn--ghost btn--sm"
                            :to="{
                                name: 'instructor-class-curriculum',
                                params: { instituteId, assignmentId: entry.assignment_id },
                            }"
                            :aria-label="
                                t('lessons.library.openCurriculumFor', {
                                    subject: localizedName(locale, entry.subject.name, entry.subject.name_en),
                                    section: entry.section.name,
                                })
                            "
                            >{{ t('lessons.library.openCurriculum') }}</RouterLink
                        >
                        <RouterLink
                            v-if="canViewInsights"
                            class="btn btn--ghost btn--sm"
                            :to="{
                                name: 'instructor-class-insights',
                                params: { instituteId, assignmentId: entry.assignment_id },
                            }"
                            data-testid="class-insights-link"
                            >{{ t('insights.nav.classInsights') }}</RouterLink
                        >
                        <RouterLink
                            v-if="canManageChecks"
                            class="btn btn--ghost btn--sm"
                            :to="{
                                name: 'instructor-assessments',
                                params: { instituteId, assignmentId: entry.assignment_id },
                            }"
                            data-testid="class-checks-link"
                            >{{ t('assessments.nav') }}</RouterLink
                        >
                    </div>
                </section>
            </template>
        </LoadState>
    </PanelLayout>
</template>
