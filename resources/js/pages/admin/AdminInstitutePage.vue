<script setup lang="ts">
import { computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';

import ApplicationFieldsSummary from '@/components/panel/ApplicationFieldsSummary.vue';
import InstituteFeaturesCard from '@/components/panel/InstituteFeaturesCard.vue';
import LoadState from '@/components/panel/LoadState.vue';
import MemberTable from '@/components/panel/MemberTable.vue';
import StatusBadge from '@/components/panel/StatusBadge.vue';
import { useInstituteApi } from '@/composables/useInstituteApi';
import { useLoader } from '@/composables/useLoader';
import { useAdminNav } from '@/composables/usePanelNav';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { localizedName, profileFields } from '@/utils/institutes';

const { t, locale } = useI18n();
const route = useRoute();
const api = useInstituteApi();
const nav = useAdminNav();

const id = computed(() => String(route.params.instituteId));
const {
    data: institute,
    loading,
    error,
    run,
} = useLoader((signal) => api.getPlatformInstitute(id.value, signal), {
    scope: useRouteScope('instituteId'),
});

onMounted(run);
</script>

<template>
    <PanelLayout
        :title="institute ? localizedName(locale, institute.name, institute.name_en) : t('admin.institutes.title')"
        :nav="nav"
        :nav-label="t('admin.navLabel')"
    >
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'admin-institutes' }">{{
                t('admin.institute.back')
            }}</RouterLink>
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="institute">
                <section class="panel-card" aria-labelledby="institute-profile">
                    <h2 id="institute-profile" class="panel-card__title">{{ t('admin.institute.profileHeading') }}</h2>
                    <p class="p-tags">
                        <StatusBadge kind="institute" :status="institute.status" />
                        <span class="status-badge" :class="{ 'status-badge--success': institute.setup_completed_at }">{{
                            institute.setup_completed_at
                                ? t('admin.institute.setupComplete')
                                : t('admin.institute.setupPending')
                        }}</span>
                    </p>
                    <ApplicationFieldsSummary :fields="profileFields(institute)" />
                    <p v-if="institute.source_application" class="p-note">
                        {{ t('admin.institute.sourceApplication') }}:
                        <RouterLink
                            :to="{
                                name: 'admin-application',
                                params: { applicationId: institute.source_application.id },
                            }"
                            >{{ t('admin.institute.viewApplication') }}</RouterLink
                        >
                    </p>
                </section>

                <InstituteFeaturesCard :institute-id="institute.id" />

                <section class="panel-card" aria-labelledby="institute-members">
                    <h2 id="institute-members" class="panel-card__title">{{ t('admin.institute.membersHeading') }}</h2>
                    <MemberTable :members="institute.memberships" />
                </section>
            </template>
        </LoadState>
    </PanelLayout>
</template>
