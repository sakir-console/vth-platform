<script setup lang="ts">
/**
 * The student panel for the institute in the URL: the institute, the
 * student's own profile and membership, and verified guardians by name and
 * relationship, with the way into the learning pages (Phase 4) and the class
 * checks (Phase 5). The API never
 * takes another student's identifier; nothing here is simulated.
 */
import { computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';

import LoadState from '@/components/panel/LoadState.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import StatusBadge from '@/components/panel/StatusBadge.vue';
import StudentAcademicCard from '@/components/panel/StudentAcademicCard.vue';
import { useDateFormat } from '@/composables/useDateFormat';
import { useGuardianApi } from '@/composables/useGuardianApi';
import { useLearnerNav } from '@/composables/useLearnerNav';
import { useLoader } from '@/composables/useLoader';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { localizedName } from '@/utils/institutes';
import { instituteLocation } from '@/utils/instructors';

const { t, locale } = useI18n();
const { formatDate } = useDateFormat();
const route = useRoute();
const api = useGuardianApi();
const auth = useAuthStore();

const id = computed(() => String(route.params.instituteId));
const nav = useLearnerNav(id);
const {
    data: workspace,
    loading,
    error,
    run,
} = useLoader((signal) => api.getStudentWorkspace(id.value, signal), {
    scope: useRouteScope('instituteId'),
});

/** The learning pages, from /me: a link when permitted, a note while the institute has paused them. */
const learningAllowed = computed(() => auth.hasInstitutePermission(id.value, 'institute.learning.use'));
const learningPaused = computed(() =>
    auth.instituteContexts.some(
        (context) =>
            context.institute_id.toLowerCase() === id.value.toLowerCase() &&
            (context.paused_permissions ?? []).includes('institute.learning.use'),
    ),
);

/** The class checks (Phase 5), from /me: a link with `institute.assessments.take`, also while learning is off. */
const checksAllowed = computed(() => auth.hasInstitutePermission(id.value, 'institute.assessments.take'));

onMounted(run);
</script>

<template>
    <PanelLayout
        :nav="nav"
        :nav-label="t('learning.nav.label')"
        :title="t('guardians.student.title')"
        :lede="t('guardians.student.lede')"
    >
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'account' }">{{ t('panel.common.backToAccount') }}</RouterLink>
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="workspace">
                <section class="panel-card" aria-labelledby="student-institute">
                    <h2 id="student-institute" class="panel-card__title">
                        {{ localizedName(locale, workspace.institute.name, workspace.institute.name_en) }}
                    </h2>
                    <p><StatusBadge kind="institute" :status="workspace.institute.status" /></p>
                    <dl class="p-facts">
                        <div>
                            <dt>{{ t('guardians.student.type') }}</dt>
                            <dd>{{ t(`panel.instituteTypes.${workspace.institute.type}`) }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('guardians.student.location') }}</dt>
                            <dd>{{ instituteLocation(workspace.institute, t) }}</dd>
                        </div>
                    </dl>
                </section>

                <section class="panel-card" aria-labelledby="student-profile">
                    <h2 id="student-profile" class="panel-card__title">{{ t('guardians.student.profileHeading') }}</h2>
                    <dl class="p-facts">
                        <div>
                            <dt>{{ t('guardians.student.name') }}</dt>
                            <dd>{{ workspace.profile.display_name ?? t('panel.common.notProvided') }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('guardians.student.username') }}</dt>
                            <dd>
                                <code dir="ltr" translate="no">{{ workspace.profile.username }}</code>
                            </dd>
                        </div>
                        <div>
                            <dt>{{ t('guardians.student.accountStatus') }}</dt>
                            <dd><StatusBadge kind="account" :status="workspace.profile.account_status" /></dd>
                        </div>
                    </dl>
                    <div class="p-actions">
                        <RouterLink class="btn btn--ghost btn--sm" :to="{ name: 'account-password' }">{{
                            t('guardians.student.changePassword')
                        }}</RouterLink>
                    </div>
                </section>

                <section class="panel-card" aria-labelledby="student-membership">
                    <h2 id="student-membership" class="panel-card__title">
                        {{ t('guardians.student.membershipHeading') }}
                    </h2>
                    <dl class="p-facts">
                        <div>
                            <dt>{{ t('guardians.student.roles') }}</dt>
                            <dd>{{ workspace.membership.roles.map((role) => t(`panel.roles.${role}`)).join(', ') }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('guardians.student.status') }}</dt>
                            <dd><StatusBadge kind="membership" :status="workspace.membership.status" /></dd>
                        </div>
                        <div>
                            <dt>{{ t('guardians.student.since') }}</dt>
                            <dd>{{ formatDate(workspace.membership.activated_at) }}</dd>
                        </div>
                    </dl>
                </section>

                <section v-if="learningAllowed || learningPaused" class="panel-card" aria-labelledby="student-learning">
                    <h2 id="student-learning" class="panel-card__title">{{ t('learning.workspace.title') }}</h2>
                    <p v-if="learningAllowed">{{ t('learning.workspace.text') }}</p>
                    <PanelAlert v-else tone="info" :message="t('learning.workspace.paused')" />
                    <div v-if="learningAllowed" class="p-actions">
                        <RouterLink
                            class="btn btn--brand btn--sm"
                            data-testid="workspace-learn"
                            :to="{ name: 'student-learn', params: { instituteId: id } }"
                            >{{ t('learning.workspace.go') }}</RouterLink
                        >
                    </div>
                </section>

                <section v-if="checksAllowed" class="panel-card" aria-labelledby="student-checks">
                    <h2 id="student-checks" class="panel-card__title">{{ t('learning.assessments.title') }}</h2>
                    <p>{{ t('learning.assessments.workspaceText') }}</p>
                    <div class="p-actions">
                        <RouterLink
                            class="btn btn--brand btn--sm"
                            data-testid="workspace-checks"
                            :to="{ name: 'student-assessments', params: { instituteId: id } }"
                            >{{ t('learning.assessments.toList') }}</RouterLink
                        >
                    </div>
                </section>

                <StudentAcademicCard
                    :institute-id="id"
                    heading-id="student-academic"
                    :heading="t('academics.student.heading')"
                    :empty-text="t('academics.student.none')"
                />

                <section class="panel-card" aria-labelledby="student-guardians">
                    <h2 id="student-guardians" class="panel-card__title">
                        {{ t('guardians.student.guardiansHeading') }}
                    </h2>
                    <p v-if="workspace.guardians.length === 0" class="p-empty">
                        {{ t('guardians.student.guardiansEmpty') }}
                    </p>
                    <dl v-else class="p-facts">
                        <div v-for="(guardian, index) in workspace.guardians" :key="index">
                            <dt>{{ t(`guardians.relationship.${guardian.relationship}`) }}</dt>
                            <dd>
                                {{ guardian.display_name ?? t('institute.members.unnamed') }}
                                <span v-if="guardian.is_primary" class="p-facts__meta">{{
                                    t('guardians.primary')
                                }}</span>
                            </dd>
                        </div>
                    </dl>
                </section>
            </template>
        </LoadState>
    </PanelLayout>
</template>
