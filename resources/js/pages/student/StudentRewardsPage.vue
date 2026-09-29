<script setup lang="ts">
/**
 * The child's own stars, days in a row and badges (L16, D-193…D-196). It
 * works without a current class. No other child, position, rank or
 * comparison appears anywhere on the page.
 */
import '@css/panel/learning.css';

import { computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';

import BadgeGrid from '@/components/learning/rewards/BadgeGrid.vue';
import StarTotal from '@/components/learning/rewards/StarTotal.vue';
import StreakStrip from '@/components/learning/rewards/StreakStrip.vue';
import LoadState from '@/components/panel/LoadState.vue';
import { useLearnerNav } from '@/composables/useLearnerNav';
import { useLearningApi } from '@/composables/useLearningApi';
import { useLoader } from '@/composables/useLoader';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';

const { t } = useI18n();
const route = useRoute();
const api = useLearningApi();

const instituteId = computed(() => String(route.params.instituteId));
const nav = useLearnerNav(instituteId);

const { data, loading, error, run } = useLoader((signal) => api.rewards(instituteId.value, signal), {
    scope: useRouteScope('instituteId'),
});

onMounted(run);
</script>

<template>
    <PanelLayout
        :title="t('learning.rewards.title')"
        :lede="t('learning.rewards.lede')"
        :nav="nav"
        :nav-label="t('learning.nav.label')"
    >
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'student-learn', params: { instituteId } }">{{
                t('learning.home.back')
            }}</RouterLink>
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="data">
                <StarTotal :stars="data.stars" />
                <StreakStrip :streak="data.streak" :today="data.today" />
                <BadgeGrid :badges="data.badges" :next="data.next_badges" />
            </template>
        </LoadState>
    </PanelLayout>
</template>
