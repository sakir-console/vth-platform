<script setup lang="ts">
/**
 * A child the signed-in guardian is verified for. The API answers 404 for any
 * other student, so nothing here is shown before verification. Removing the
 * link ends only this guardian's access; the child's account and membership
 * stay as they are. The weekly summary (Phase 5, G1) sits above the Phase 4
 * learning card.
 */
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute, useRouter } from 'vue-router';

import ChildLearningCard from '@/components/learning/ChildLearningCard.vue';
import WeeklySummaryCard from '@/components/learning/WeeklySummaryCard.vue';
import ConfirmDialog from '@/components/panel/ConfirmDialog.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import StatusBadge from '@/components/panel/StatusBadge.vue';
import StudentAcademicCard from '@/components/panel/StudentAcademicCard.vue';
import { useDateFormat } from '@/composables/useDateFormat';
import { useGuardianApi } from '@/composables/useGuardianApi';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useGuardianNav } from '@/composables/usePanelNav';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { errorMessageOf } from '@/utils/apiErrors';
import { localizedName } from '@/utils/institutes';
import { instituteLocation } from '@/utils/instructors';

const { t, locale } = useI18n();
const { formatDate } = useDateFormat();
const { formatNumber } = useLocaleFormat();
const route = useRoute();
const router = useRouter();
const auth = useAuthStore();
const api = useGuardianApi();
const nav = useGuardianNav();

const studentId = computed(() => String(route.params.studentId));
const {
    data: child,
    loading,
    error,
    run,
    sameScope,
} = useLoader((signal) => api.getChild(studentId.value, signal), {
    scope: useRouteScope('studentId'),
    reset: () => {
        revokeOpen.value = false;
        revokeError.value = '';
    },
});

const revokeOpen = ref(false);
const revoking = ref(false);
const revokeError = ref('');

async function revoke(): Promise<void> {
    const stillCurrent = sameScope();
    if (child.value === null) {
        return;
    }

    revoking.value = true;
    revokeError.value = '';

    try {
        await api.respondToLink(child.value.link.id, 'revoke', child.value.link.version);
        if (!stillCurrent()) {
            return;
        }
        revokeOpen.value = false;
        await auth.bootstrap(true).catch(() => undefined);
        await router.replace({ name: 'guardian' });
    } catch (failure) {
        if (!stillCurrent()) {
            return;
        }
        revokeError.value = errorMessageOf(failure, t);
    } finally {
        revoking.value = false;
    }
}

onMounted(run);
</script>

<template>
    <PanelLayout :title="t('guardians.child.title')" :nav="nav" :nav-label="t('guardians.nav.overview')">
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'guardian' }">{{ t('guardians.child.back') }}</RouterLink>
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="child">
                <section class="panel-card" aria-labelledby="child-profile">
                    <h2 id="child-profile" class="panel-card__title">
                        {{ child.student.display_name ?? t('institute.members.unnamed') }}
                    </h2>
                    <dl class="p-facts">
                        <div>
                            <dt>{{ t('guardians.child.username') }}</dt>
                            <dd>
                                <code dir="ltr" translate="no">{{ child.student.username }}</code>
                            </dd>
                        </div>
                        <div>
                            <dt>{{ t('guardians.child.accountStatus') }}</dt>
                            <dd><StatusBadge kind="account" :status="child.student.account_status" /></dd>
                        </div>
                        <div>
                            <dt>{{ t('guardians.child.credentials') }}</dt>
                            <dd>
                                {{ t(`guardians.credentialsState.${child.student.credentials_state}`) }}
                                <span class="p-facts__meta">{{
                                    t(`guardians.child.credentialsHelp.${child.student.credentials_state}`)
                                }}</span>
                            </dd>
                        </div>
                    </dl>
                </section>

                <StudentAcademicCard
                    :student-id="studentId"
                    heading-id="child-academic"
                    :heading="t('academics.child.heading')"
                    :empty-text="t('academics.child.none')"
                />

                <WeeklySummaryCard :student-id="studentId" :child-name="child.student.display_name" />
                <ChildLearningCard :student-id="studentId" />

                <section class="panel-card" aria-labelledby="child-institute">
                    <h2 id="child-institute" class="panel-card__title">
                        {{ localizedName(locale, child.institute.name, child.institute.name_en) }}
                    </h2>
                    <dl class="p-facts">
                        <div>
                            <dt>{{ t('guardians.child.type') }}</dt>
                            <dd>{{ t(`panel.instituteTypes.${child.institute.type}`) }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('guardians.child.location') }}</dt>
                            <dd>{{ instituteLocation(child.institute, t) }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('guardians.child.membershipStatus') }}</dt>
                            <dd><StatusBadge kind="membership" :status="child.membership.status" /></dd>
                        </div>
                        <div>
                            <dt>{{ t('guardians.child.since') }}</dt>
                            <dd>{{ formatDate(child.membership.activated_at) }}</dd>
                        </div>
                    </dl>
                </section>

                <section class="panel-card" aria-labelledby="child-link">
                    <h2 id="child-link" class="panel-card__title">{{ t('guardians.child.linkHeading') }}</h2>
                    <dl class="p-facts">
                        <div>
                            <dt>{{ t('guardians.child.relationship') }}</dt>
                            <dd>{{ t(`guardians.relationship.${child.link.relationship}`) }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('guardians.child.primary') }}</dt>
                            <dd>{{ child.link.is_primary ? t('guardians.child.yes') : t('guardians.child.no') }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('guardians.child.verifiedAt') }}</dt>
                            <dd>{{ formatDate(child.link.verified_at) }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('guardians.child.guardians') }}</dt>
                            <dd>{{ formatNumber(child.verified_guardians) }}</dd>
                        </div>
                    </dl>
                    <div class="p-actions">
                        <button type="button" class="btn btn--ghost" @click="revokeOpen = true">
                            {{ t('guardians.child.revoke') }}
                        </button>
                    </div>
                </section>

                <ConfirmDialog
                    :open="revokeOpen"
                    :title="t('guardians.child.revokeTitle')"
                    :text="t('guardians.child.revokeText')"
                    :confirm-label="t('guardians.child.revokeConfirm')"
                    :busy="revoking"
                    :error="revokeError"
                    danger
                    @close="revokeOpen = false"
                    @confirm="revoke"
                >
                    <PanelAlert
                        v-if="child.is_last_verified_guardian"
                        tone="warning"
                        :message="t('guardians.child.revokeLast')"
                    />
                </ConfirmDialog>
            </template>
        </LoadState>
    </PanelLayout>
</template>
