<script setup lang="ts">
/** The approved application behind this institute: visible notes only, document metadata without downloads. */
import { computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import { useRoute } from 'vue-router';

import ApplicationFieldsSummary from '@/components/panel/ApplicationFieldsSummary.vue';
import DocumentList from '@/components/panel/DocumentList.vue';
import HistoryTimeline from '@/components/panel/HistoryTimeline.vue';
import LoadState from '@/components/panel/LoadState.vue';
import StatusBadge from '@/components/panel/StatusBadge.vue';
import { useInstituteApi } from '@/composables/useInstituteApi';
import { useLoader } from '@/composables/useLoader';
import { useInstituteNav } from '@/composables/usePanelNav';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';

const { t } = useI18n();
const route = useRoute();
const api = useInstituteApi();

const id = computed(() => String(route.params.instituteId));
const nav = useInstituteNav(id);
const {
    data: application,
    loading,
    error,
    run,
} = useLoader((signal) => api.getInstituteApplication(id.value, signal), {
    scope: useRouteScope('instituteId'),
});

onMounted(run);
</script>

<template>
    <PanelLayout
        :title="t('institute.application.title')"
        :lede="t('institute.application.lede')"
        :nav="nav"
        :nav-label="t('institute.navLabel')"
    >
        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="application">
                <section class="panel-card" aria-labelledby="source-details">
                    <h2 id="source-details" class="panel-card__title">{{ t('applications.detail.detailsHeading') }}</h2>
                    <p><StatusBadge kind="application" :status="application.status" /></p>
                    <ApplicationFieldsSummary :fields="application.fields" />
                </section>

                <section class="panel-card" aria-labelledby="source-documents">
                    <h2 id="source-documents" class="panel-card__title">
                        {{ t('applications.detail.documentsHeading') }}
                    </h2>
                    <DocumentList :documents="application.documents" />
                </section>

                <section class="panel-card" aria-labelledby="source-history">
                    <h2 id="source-history" class="panel-card__title">{{ t('applications.detail.historyHeading') }}</h2>
                    <HistoryTimeline :entries="application.history" />
                </section>
            </template>
        </LoadState>
    </PanelLayout>
</template>
