<script setup lang="ts">
import { useI18n } from 'vue-i18n';

import type { InstituteMember } from '@/api/institutes';
import { useDateFormat } from '@/composables/useDateFormat';

import StatusBadge from './StatusBadge.vue';

defineProps<{ members: InstituteMember[] }>();

const { t } = useI18n();
const { formatDate } = useDateFormat();
</script>

<template>
    <div class="data-table-wrap">
        <table class="data-table">
            <caption class="sr-only">
                {{
                    t('institute.members.caption')
                }}
            </caption>
            <thead>
                <tr>
                    <th scope="col">{{ t('institute.members.columns.name') }}</th>
                    <th scope="col">{{ t('institute.members.columns.roles') }}</th>
                    <th scope="col">{{ t('institute.members.columns.status') }}</th>
                    <th scope="col">{{ t('institute.members.columns.since') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="member in members" :key="member.id">
                    <td>{{ member.user.display_name ?? t('institute.members.unnamed') }}</td>
                    <td>{{ member.roles.map((role) => t(`panel.roles.${role}`)).join(', ') }}</td>
                    <td><StatusBadge kind="membership" :status="member.status" /></td>
                    <td>{{ formatDate(member.activated_at) }}</td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
