<script setup lang="ts">
/**
 * The guardian panel. It is reachable with no verified child, so a pending
 * guardian can follow applications and link requests and answer invitations.
 * Children listed here come only from verified links; an invitation shows the
 * institute and relationship alone until it is accepted.
 */
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import type { GuardianLink, GuardianLinkResponse, LinkInstitute } from '@/api/guardians';
import ConfirmDialog from '@/components/panel/ConfirmDialog.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import StatusBadge from '@/components/panel/StatusBadge.vue';
import { useDateFormat } from '@/composables/useDateFormat';
import { useGuardianApi } from '@/composables/useGuardianApi';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useGuardianNav } from '@/composables/usePanelNav';
import { vScrollRegion } from '@/directives/scrollRegion';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';
import { errorMessageOf } from '@/utils/apiErrors';
import { localizedName } from '@/utils/institutes';

const NOTICES: Record<GuardianLinkResponse, string> = {
    accept: 'guardians.dashboard.accepted',
    decline: 'guardians.dashboard.declined',
    withdraw: 'guardians.dashboard.withdrawn',
    revoke: 'guardians.dashboard.withdrawn',
};

const { t, locale } = useI18n();
const { formatDateTime } = useDateFormat();
const { formatNumber } = useLocaleFormat();
const auth = useAuthStore();
const api = useGuardianApi();
const nav = useGuardianNav();

const { data: overview, loading, error, run } = useLoader(() => api.overview());

const canApply = computed(() => auth.user?.guardian?.can_apply !== false);
const notice = ref('');
const actionError = ref('');
const busyId = ref<string | null>(null);
const declining = ref<GuardianLink | null>(null);

function instituteName(institute: LinkInstitute): string {
    return localizedName(locale.value, institute.name, institute.name_en);
}

async function respond(link: GuardianLink, response: GuardianLinkResponse): Promise<void> {
    busyId.value = link.id;
    notice.value = '';
    actionError.value = '';

    try {
        await api.respondToLink(link.id, response, link.version);
        declining.value = null;
        notice.value = t(NOTICES[response]);
        await Promise.all([run(), auth.bootstrap(true).catch(() => undefined)]);
    } catch (failure) {
        actionError.value = errorMessageOf(failure, t);
    } finally {
        busyId.value = null;
    }
}

onMounted(run);
</script>

<template>
    <PanelLayout
        :title="t('guardians.dashboard.title')"
        :lede="t('guardians.dashboard.lede')"
        :nav="nav"
        :nav-label="t('guardians.nav.overview')"
    >
        <template #actions>
            <RouterLink v-if="canApply" class="btn btn--brand" :to="{ name: 'guardian-enrolment-new' }">{{
                t('guardians.dashboard.enrol')
            }}</RouterLink>
            <p v-else class="p-note">
                {{
                    t('guardians.dashboard.limitReached', {
                        max: formatNumber(auth.user?.guardian?.max_open_student_applications ?? 0),
                    })
                }}
            </p>
            <RouterLink class="btn btn--ghost" :to="{ name: 'guardian-link-new' }">{{
                t('guardians.dashboard.link')
            }}</RouterLink>
        </template>

        <PanelAlert v-if="notice" tone="success" :message="notice" />
        <PanelAlert v-if="actionError" :message="actionError" />

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="overview">
                <section class="panel-card" aria-labelledby="guardian-children">
                    <h2 id="guardian-children" class="panel-card__title">
                        {{ t('guardians.dashboard.childrenHeading') }}
                    </h2>
                    <p v-if="overview.children.length === 0" class="p-empty">
                        {{ t('guardians.dashboard.childrenEmpty') }}
                    </p>
                    <div v-else v-scroll-region class="data-table-wrap">
                        <table class="data-table">
                            <caption class="sr-only">
                                {{
                                    t('guardians.dashboard.childrenHeading')
                                }}
                            </caption>
                            <thead>
                                <tr>
                                    <th scope="col">{{ t('guardians.dashboard.columns.child') }}</th>
                                    <th scope="col">{{ t('guardians.dashboard.columns.institute') }}</th>
                                    <th scope="col">{{ t('guardians.dashboard.columns.relationship') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="child in overview.children" :key="child.link_id">
                                    <td>
                                        <RouterLink
                                            :to="{ name: 'guardian-child', params: { studentId: child.student.id } }"
                                            >{{
                                                child.student.display_name ?? t('institute.members.unnamed')
                                            }}</RouterLink
                                        >
                                        <span v-if="child.is_primary" class="data-table__meta">{{
                                            t('guardians.primary')
                                        }}</span>
                                        <span v-if="!child.usable" class="data-table__meta">{{
                                            t('guardians.dashboard.childUnavailable')
                                        }}</span>
                                    </td>
                                    <td>{{ instituteName(child.institute) }}</td>
                                    <td>{{ t(`guardians.relationship.${child.relationship}`) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section
                    v-if="overview.invitations.length > 0"
                    class="panel-card"
                    aria-labelledby="guardian-invitations"
                >
                    <h2 id="guardian-invitations" class="panel-card__title">
                        {{ t('guardians.dashboard.invitationsHeading') }}
                    </h2>
                    <div v-scroll-region class="data-table-wrap">
                        <table class="data-table">
                            <caption class="sr-only">
                                {{
                                    t('guardians.dashboard.invitationsHeading')
                                }}
                            </caption>
                            <thead>
                                <tr>
                                    <th scope="col">{{ t('guardians.dashboard.columns.institute') }}</th>
                                    <th scope="col">{{ t('guardians.dashboard.columns.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="invitation in overview.invitations" :key="invitation.id">
                                    <td>
                                        {{
                                            t('guardians.dashboard.invitationText', {
                                                institute: instituteName(invitation.institute),
                                                relationship: t(`guardians.relationship.${invitation.relationship}`),
                                            })
                                        }}
                                        <span class="data-table__meta">{{
                                            formatDateTime(invitation.created_at)
                                        }}</span>
                                        <span v-if="invitation.paused" class="data-table__meta">{{
                                            t('features.paused.invitation')
                                        }}</span>
                                    </td>
                                    <td>
                                        <div class="p-actions">
                                            <button
                                                v-if="invitation.allowed_actions.accept"
                                                type="button"
                                                class="btn btn--brand btn--sm"
                                                :disabled="busyId === invitation.id"
                                                :aria-label="
                                                    t('guardians.dashboard.acceptFor', {
                                                        institute: instituteName(invitation.institute),
                                                    })
                                                "
                                                @click="respond(invitation, 'accept')"
                                            >
                                                {{ t('guardians.dashboard.accept') }}
                                            </button>
                                            <button
                                                v-if="invitation.allowed_actions.decline"
                                                type="button"
                                                class="btn btn--ghost btn--sm"
                                                :disabled="busyId === invitation.id"
                                                :aria-label="
                                                    t('guardians.dashboard.declineFor', {
                                                        institute: instituteName(invitation.institute),
                                                    })
                                                "
                                                @click="declining = invitation"
                                            >
                                                {{ t('guardians.dashboard.decline') }}
                                            </button>
                                        </div>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="panel-card" aria-labelledby="guardian-applications">
                    <h2 id="guardian-applications" class="panel-card__title">
                        {{ t('guardians.dashboard.applicationsHeading') }}
                    </h2>
                    <p v-if="overview.applications.length === 0" class="p-empty">
                        {{ t('guardians.dashboard.applicationsEmpty') }}
                    </p>
                    <div v-else v-scroll-region class="data-table-wrap">
                        <table class="data-table">
                            <caption class="sr-only">
                                {{
                                    t('guardians.dashboard.applicationsCaption')
                                }}
                            </caption>
                            <thead>
                                <tr>
                                    <th scope="col">{{ t('guardians.dashboard.columns.child') }}</th>
                                    <th scope="col">{{ t('guardians.dashboard.columns.status') }}</th>
                                    <th scope="col">{{ t('guardians.dashboard.columns.updated') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="application in overview.applications" :key="application.id">
                                    <td>
                                        <RouterLink
                                            :to="{
                                                name: 'guardian-enrolment',
                                                params: { applicationId: application.id },
                                            }"
                                            >{{ application.student_display_name }}</RouterLink
                                        >
                                        <span class="data-table__meta">{{
                                            localizedName(
                                                locale,
                                                application.institute.name,
                                                application.institute.name_en,
                                            )
                                        }}</span>
                                    </td>
                                    <td><StatusBadge kind="studentApplication" :status="application.status" /></td>
                                    <td>{{ formatDateTime(application.updated_at) }}</td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>

                <section class="panel-card" aria-labelledby="guardian-link-requests">
                    <h2 id="guardian-link-requests" class="panel-card__title">
                        {{ t('guardians.dashboard.requestsHeading') }}
                    </h2>
                    <p v-if="overview.link_requests.length === 0" class="p-empty">
                        {{ t('guardians.dashboard.requestsEmpty') }}
                    </p>
                    <div v-else v-scroll-region class="data-table-wrap">
                        <table class="data-table">
                            <caption class="sr-only">
                                {{
                                    t('guardians.dashboard.requestsCaption')
                                }}
                            </caption>
                            <thead>
                                <tr>
                                    <th scope="col">{{ t('guardians.dashboard.columns.username') }}</th>
                                    <th scope="col">{{ t('guardians.dashboard.columns.status') }}</th>
                                    <th scope="col">{{ t('guardians.dashboard.columns.actions') }}</th>
                                </tr>
                            </thead>
                            <tbody>
                                <tr v-for="request in overview.link_requests" :key="request.id">
                                    <td>
                                        <span dir="ltr">{{ request.requested_student_username }}</span>
                                        <span class="data-table__meta">{{ instituteName(request.institute) }}</span>
                                        <span v-if="request.visible_reason" class="data-table__meta">{{
                                            request.visible_reason
                                        }}</span>
                                    </td>
                                    <td><StatusBadge kind="guardianLink" :status="request.status" /></td>
                                    <td>
                                        <button
                                            v-if="request.allowed_actions.withdraw"
                                            type="button"
                                            class="btn btn--ghost btn--sm"
                                            :disabled="busyId === request.id"
                                            :aria-label="
                                                t('guardians.dashboard.withdrawRequestFor', {
                                                    username: request.requested_student_username,
                                                })
                                            "
                                            @click="respond(request, 'withdraw')"
                                        >
                                            {{ t('guardians.dashboard.withdrawRequest') }}
                                        </button>
                                    </td>
                                </tr>
                            </tbody>
                        </table>
                    </div>
                </section>
            </template>
        </LoadState>

        <ConfirmDialog
            :open="declining !== null"
            :title="t('guardians.dashboard.declineTitle')"
            :text="t('guardians.dashboard.declineText')"
            :confirm-label="t('guardians.dashboard.decline')"
            :busy="busyId !== null"
            :error="actionError"
            danger
            @close="declining = null"
            @confirm="declining && respond(declining, 'decline')"
        />
    </PanelLayout>
</template>
