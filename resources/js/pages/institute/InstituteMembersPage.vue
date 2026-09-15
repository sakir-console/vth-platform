<script setup lang="ts">
import { computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute } from 'vue-router';

import LoadState from '@/components/panel/LoadState.vue';
import MemberTable from '@/components/panel/MemberTable.vue';
import { useInstituteApi } from '@/composables/useInstituteApi';
import { useLoader } from '@/composables/useLoader';
import { useInstituteNav } from '@/composables/usePanelNav';
import PanelLayout from '@/layouts/PanelLayout.vue';

const { t } = useI18n();
const route = useRoute();
const api = useInstituteApi();

const id = computed(() => String(route.params.instituteId));
const nav = useInstituteNav(id);
const { data: members, loading, error, run } = useLoader(() => api.getMembers(id.value));

onMounted(run);
</script>

<template>
    <PanelLayout
        :title="t('institute.members.title')"
        :lede="t('institute.members.lede')"
        :nav="nav"
        :nav-label="t('institute.navLabel')"
    >
        <LoadState :loading="loading" :error="error" @retry="run">
            <MemberTable v-if="members" :members="members" />
        </LoadState>
    </PanelLayout>
</template>
