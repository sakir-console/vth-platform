<script setup lang="ts">
/**
 * The instructor panel for the institute in the URL: the institute, the
 * person's own profile, their membership and the approval that granted the
 * Instructor role. Class and student data arrive only with Phase 2
 * assignments; nothing here is simulated.
 */
import { computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';

import HistoryTimeline from '@/components/panel/HistoryTimeline.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import StatusBadge from '@/components/panel/StatusBadge.vue';
import { useDateFormat } from '@/composables/useDateFormat';
import { useInstructorApi } from '@/composables/useInstructorApi';
import { useLoader } from '@/composables/useLoader';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout, { type PanelNavItem } from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { localizedName } from '@/utils/institutes';
import { instituteLocation } from '@/utils/instructors';

const { t, locale } = useI18n();
const { formatDate } = useDateFormat();
const route = useRoute();
const auth = useAuthStore();
const api = useInstructorApi();

const id = computed(() => String(route.params.instituteId));
const {
    data: workspace,
    loading,
    error,
    run,
} = useLoader((signal) => api.getWorkspace(id.value, signal), {
    scope: useRouteScope('instituteId'),
});

/** Pages an Institute Admin delegated to this instructor, from the effective permissions in /me. */
const tools = computed<PanelNavItem[]>(() => {
    const params = { instituteId: id.value };

    return [
        ...(auth.hasInstitutePermission(id.value, 'institute.assigned_classes.view')
            ? [{ to: { name: 'instructor-classes', params }, label: t('academics.nav.myClasses') }]
            : []),
        ...(auth.hasInstitutePermission(id.value, 'institute.profile.view')
            ? [{ to: { name: 'institute-overview', params }, label: t('features.delegated.profile') }]
            : []),
        ...(auth.hasInstitutePermission(id.value, 'institute.instructor_applications.view')
            ? [
                  {
                      to: { name: 'institute-instructor-applications', params },
                      label: t('features.delegated.instructorApplications'),
                  },
              ]
            : []),
    ];
});

/** Delegated instructor-application permissions paused because the institute's feature is off. */
const instructorOnboardingPaused = computed(() =>
    auth.instituteContexts.some(
        (context) =>
            context.institute_id.toLowerCase() === id.value.toLowerCase() &&
            (context.paused_permissions ?? []).some((key) => key.startsWith('institute.instructor_applications.')),
    ),
);

onMounted(run);
</script>

<template>
    <PanelLayout :title="t('instructors.workspace.title')" :lede="t('instructors.workspace.lede')">
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'account' }">{{ t('panel.common.backToAccount') }}</RouterLink>
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="workspace">
                <section
                    v-if="tools.length > 0 || instructorOnboardingPaused"
                    class="panel-card"
                    aria-labelledby="workspace-delegated"
                >
                    <h2 id="workspace-delegated" class="panel-card__title">{{ t('features.delegated.heading') }}</h2>
                    <p class="panel-card__lede">{{ t('features.delegated.lede') }}</p>
                    <PanelAlert
                        v-if="instructorOnboardingPaused"
                        tone="warning"
                        :message="t('features.paused.staff', { feature: t('features.names.instructor_onboarding') })"
                    />
                    <div v-if="tools.length > 0" class="p-actions">
                        <RouterLink
                            v-for="tool in tools"
                            :key="tool.label"
                            class="btn btn--ghost btn--sm"
                            :to="tool.to"
                            >{{ tool.label }}</RouterLink
                        >
                    </div>
                </section>

                <section class="panel-card" aria-labelledby="workspace-institute">
                    <h2 id="workspace-institute" class="panel-card__title">
                        {{ localizedName(locale, workspace.institute.name, workspace.institute.name_en) }}
                    </h2>
                    <p><StatusBadge kind="institute" :status="workspace.institute.status" /></p>
                    <dl class="p-facts">
                        <div>
                            <dt>{{ t('instructors.workspace.type') }}</dt>
                            <dd>{{ t(`panel.instituteTypes.${workspace.institute.type}`) }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('instructors.workspace.location') }}</dt>
                            <dd>{{ instituteLocation(workspace.institute, t) }}</dd>
                        </div>
                    </dl>
                </section>

                <section class="panel-card" aria-labelledby="workspace-profile">
                    <h2 id="workspace-profile" class="panel-card__title">
                        {{ t('instructors.workspace.profileHeading') }}
                    </h2>
                    <dl class="p-facts">
                        <div>
                            <dt>{{ t('instructors.workspace.name') }}</dt>
                            <dd>{{ workspace.profile.display_name ?? t('panel.common.notProvided') }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('instructors.workspace.accountStatus') }}</dt>
                            <dd><StatusBadge kind="account" :status="workspace.profile.account_status" /></dd>
                        </div>
                        <div>
                            <dt>{{ t('instructors.workspace.designation') }}</dt>
                            <dd>{{ workspace.professional.designation ?? t('panel.common.notProvided') }}</dd>
                        </div>
                        <div v-for="identity in workspace.profile.identities" :key="identity.type">
                            <dt>{{ t(`auth.account.identityTypes.${identity.type}`) }}</dt>
                            <dd>
                                <span dir="ltr">{{ identity.value }}</span>
                                <span v-if="!identity.verified" class="p-facts__meta">{{
                                    t('instructors.workspace.notVerified')
                                }}</span>
                            </dd>
                        </div>
                    </dl>
                    <div class="p-actions">
                        <RouterLink class="btn btn--ghost btn--sm" :to="{ name: 'account-password' }">{{
                            t('instructors.workspace.changePassword')
                        }}</RouterLink>
                    </div>
                </section>

                <section class="panel-card" aria-labelledby="workspace-membership">
                    <h2 id="workspace-membership" class="panel-card__title">
                        {{ t('instructors.workspace.membershipHeading') }}
                    </h2>
                    <dl class="p-facts">
                        <div>
                            <dt>{{ t('instructors.workspace.roles') }}</dt>
                            <dd>{{ workspace.membership.roles.map((role) => t(`panel.roles.${role}`)).join(', ') }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('instructors.workspace.status') }}</dt>
                            <dd><StatusBadge kind="membership" :status="workspace.membership.status" /></dd>
                        </div>
                        <div>
                            <dt>{{ t('instructors.workspace.since') }}</dt>
                            <dd>{{ formatDate(workspace.membership.activated_at) }}</dd>
                        </div>
                    </dl>
                </section>

                <section class="panel-card" aria-labelledby="workspace-approval">
                    <h2 id="workspace-approval" class="panel-card__title">
                        {{ t('instructors.workspace.approvalHeading') }}
                    </h2>
                    <template v-if="workspace.approval">
                        <dl class="p-facts">
                            <div>
                                <dt>{{ t('instructors.workspace.approvalStatus') }}</dt>
                                <dd>
                                    <StatusBadge kind="instructorApplication" :status="workspace.approval.status" />
                                </dd>
                            </div>
                            <div>
                                <dt>{{ t('instructors.workspace.origin') }}</dt>
                                <dd>{{ t(`instructors.review.origin.${workspace.approval.origin}`) }}</dd>
                            </div>
                            <div>
                                <dt>{{ t('instructors.workspace.decidedAt') }}</dt>
                                <dd>{{ formatDate(workspace.approval.decided_at) }}</dd>
                            </div>
                        </dl>
                        <HistoryTimeline :entries="workspace.approval.history" kind="instructorApplication" />
                    </template>
                    <p v-else class="p-note">{{ t('instructors.workspace.noApproval') }}</p>
                </section>
            </template>
        </LoadState>
    </PanelLayout>
</template>
