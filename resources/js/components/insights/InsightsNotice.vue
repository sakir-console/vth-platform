<script setup lang="ts">
/**
 * The notice on every teacher insight page (J2, §9.3): whose data this is,
 * that children are shown one by one in roll order, that every view is
 * recorded, and from which day the data is folded (`data_since`, D-235).
 */
import '@css/panel/insights.css';

import { useI18n } from 'vue-i18n';

import { useDateFormat } from '@/composables/useDateFormat';
import { localDateInstant } from '@/utils/learning';

defineProps<{ dataSince: string }>();

const { t } = useI18n();
const { formatDate } = useDateFormat();
</script>

<template>
    <div class="insight-notice" role="note" data-testid="insights-notice">
        <p class="insight-notice__title">{{ t('insights.noticeTitle') }}</p>
        <p>{{ t('insights.notice') }}</p>
        <p class="insight-notice__since" data-testid="data-since">
            {{ t('insights.dataSince', { date: formatDate(localDateInstant(dataSince)) }) }}
        </p>
    </div>
</template>
