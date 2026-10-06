<script setup lang="ts">
/**
 * Institute Admin overview for the institute in the URL. The server resolves
 * the signed-in user's own membership for that institute on every request.
 */
import { computed, onMounted, ref } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute } from 'vue-router';

import ApplicationFieldsSummary from '@/components/panel/ApplicationFieldsSummary.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import StatusBadge from '@/components/panel/StatusBadge.vue';
import { useDateFormat } from '@/composables/useDateFormat';
import { useInstituteApi } from '@/composables/useInstituteApi';
import { useLoader } from '@/composables/useLoader';
import { useInstituteNav } from '@/composables/usePanelNav';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { errorMessageOf } from '@/utils/apiErrors';
import { localizedName, profileFields } from '@/utils/institutes';

const { t, locale } = useI18n();
const { formatDate } = useDateFormat();
const route = useRoute();
const api = useInstituteApi();

const id = computed(() => String(route.params.instituteId));
const nav = useInstituteNav(id);
const {
    data: institute,
    loading,
    error,
    run,
    sameScope,
} = useLoader((signal) => api.getInstitute(id.value, signal), {
    scope: useRouteScope('instituteId'),
    reset: () => {
        alert.value = '';
        notice.value = '';
    },
});

const completing = ref(false);
const alert = ref('');
const notice = ref('');
const pausedFeatures = computed(() =>
    // A feature never switched on here (O-11: not rolled out yet) was not paused, so it is not announced.
    (institute.value?.features ?? [])
        .filter((feature) => !feature.enabled && !feature.never_enabled)
        .map((feature) => feature.key),
);

const canComplete = computed(
    () =>
        institute.value !== null &&
        !institute.value.setup.profile_confirmed &&
        institute.value.membership.permissions.includes('institute.setup.complete'),
);

async function complete(): Promise<void> {
    const stillCurrent = sameScope();
    completing.value = true;
    alert.value = '';

    try {
        const updated = await api.completeSetup(id.value);
        if (!stillCurrent()) {
            return;
        }
        institute.value = updated;
        notice.value = t('institute.overview.complete');
    } catch (failure) {
        if (!stillCurrent()) {
            return;
        }
        alert.value = errorMessageOf(failure, t);
    } finally {
        completing.value = false;
    }
}

onMounted(run);
</script>

<template>
    <PanelLayout :title="t('institute.overview.title')" :nav="nav" :nav-label="t('institute.navLabel')">
        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="institute">
                <section class="panel-card" aria-labelledby="institute-name">
                    <h2 id="institute-name" class="panel-card__title">
                        {{ localizedName(locale, institute.name, institute.name_en) }}
                    </h2>
                    <p><StatusBadge kind="institute" :status="institute.status" /></p>
                    <PanelAlert
                        v-for="feature in pausedFeatures"
                        :key="feature"
                        tone="warning"
                        :message="t('features.paused.staff', { feature: t(`features.names.${feature}`) })"
                    />
                </section>

                <section class="panel-card" aria-labelledby="institute-setup">
                    <h2 id="institute-setup" class="panel-card__title">{{ t('institute.overview.setupHeading') }}</h2>
                    <PanelAlert v-if="alert" :message="alert" />
                    <PanelAlert v-if="notice" tone="success" :message="notice" />
                    <ol class="p-steps">
                        <li>
                            <span>{{ t('institute.overview.steps.approved') }}</span>
                            <span class="status-badge" :class="{ 'status-badge--success': institute.setup.approved }">{{
                                institute.setup.approved
                                    ? t('institute.overview.done')
                                    : t('institute.overview.pending')
                            }}</span>
                        </li>
                        <li>
                            <span>{{ t('institute.overview.steps.profile') }}</span>
                            <span
                                class="status-badge"
                                :class="{ 'status-badge--success': institute.setup.profile_confirmed }"
                                >{{
                                    institute.setup.profile_confirmed
                                        ? t('institute.overview.done')
                                        : t('institute.overview.pending')
                                }}</span
                            >
                        </li>
                    </ol>
                    <div v-if="canComplete" class="p-actions">
                        <button
                            type="button"
                            class="btn btn--brand"
                            :disabled="completing"
                            :aria-busy="completing ? 'true' : undefined"
                            @click="complete"
                        >
                            {{ completing ? t('institute.overview.confirming') : t('institute.overview.confirm') }}
                        </button>
                    </div>
                    <p class="p-note">{{ t('institute.overview.later') }}</p>
                </section>

                <section class="panel-card" aria-labelledby="institute-profile">
                    <h2 id="institute-profile" class="panel-card__title">
                        {{ t('institute.overview.profileHeading') }}
                    </h2>
                    <ApplicationFieldsSummary :fields="profileFields(institute)" />
                    <p class="p-note">{{ t('institute.overview.profileNote') }}</p>
                </section>

                <section class="panel-card" aria-labelledby="institute-membership">
                    <h2 id="institute-membership" class="panel-card__title">
                        {{ t('institute.overview.membershipHeading') }}
                    </h2>
                    <dl class="p-facts">
                        <div>
                            <dt>{{ t('institute.overview.roles') }}</dt>
                            <dd>{{ institute.membership.roles.map((role) => t(`panel.roles.${role}`)).join(', ') }}</dd>
                        </div>
                        <div>
                            <dt>{{ t('institute.members.columns.status') }}</dt>
                            <dd><StatusBadge kind="membership" :status="institute.membership.status" /></dd>
                        </div>
                        <div>
                            <dt>{{ t('institute.overview.since') }}</dt>
                            <dd>{{ formatDate(institute.membership.activated_at) }}</dd>
                        </div>
                    </dl>
                </section>
            </template>
        </LoadState>
    </PanelLayout>
</template>
