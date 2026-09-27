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
import { useAcademicApi } from '@/composables/useAcademicApi';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { localizedName } from '@/utils/institutes';

const { t, locale } = useI18n();
const { formatNumber } = useLocaleFormat();
const route = useRoute();
const api = useAcademicApi();
const auth = useAuthStore();

const instituteId = computed(() => String(route.params.instituteId));
/** The lesson library for a class needs both the academics and the content library features (§9.3). */
const canViewCurriculum = computed(() =>
    auth.hasInstitutePermission(instituteId.value, 'institute.assigned_content.view'),
);
const { data, loading, error, run } = useLoader(() => api.myClasses(instituteId.value), {
    scope: useRouteScope('instituteId'),
});

onMounted(run);
</script>

<template>
    <PanelLayout :title="t('academics.myClasses.title')" :lede="t('academics.myClasses.lede')">
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'instructor-workspace', params: { instituteId } }">{{
                t('instructors.workspace.title')
            }}</RouterLink>
        </template>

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
                    </div>
                </section>
            </template>
        </LoadState>
    </PanelLayout>
</template>
