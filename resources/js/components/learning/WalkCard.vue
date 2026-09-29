<script setup lang="ts">
/** An active walk back through earlier steps, linking to its page. */
import '@css/panel/learning.css';

import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import type { RemediationSummary } from '@/api/learning';

defineProps<{ walk: RemediationSummary; instituteId: string }>();

const { t } = useI18n();
</script>

<template>
    <div class="panel-card learn-card learn-walk">
        <i18n-t keypath="learning.home.walk" tag="p" class="learn-walk__text" scope="global">
            <template #concept>
                <span :lang="walk.root.lang">{{ walk.root.name || walk.root.key }}</span>
            </template>
        </i18n-t>
        <i18n-t
            v-if="walk.next_concept"
            keypath="learning.home.walkNext"
            tag="p"
            class="learn-card__meta"
            scope="global"
        >
            <template #concept>
                <span :lang="walk.next_concept.lang">{{ walk.next_concept.name || walk.next_concept.key }}</span>
            </template>
        </i18n-t>
        <div class="p-actions">
            <RouterLink
                class="btn btn--brand learn-action"
                :to="{ name: 'student-learn-remediation', params: { instituteId, remediationId: walk.id } }"
                >{{ t('learning.home.walkContinue') }}</RouterLink
            >
        </div>
    </div>
</template>
