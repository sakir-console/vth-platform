<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

import type { InstituteMember } from '@/api/institutes';
import { useDateFormat } from '@/composables/useDateFormat';

import StatusBadge from './StatusBadge.vue';

const props = defineProps<{ members: InstituteMember[] }>();
const emit = defineEmits<{ reissue: [member: InstituteMember] }>();

const { t } = useI18n();
const { formatDate } = useDateFormat();

/** The server marks the accounts whose unused temporary password may be replaced. */
const hasActions = computed(() => props.members.some((member) => member.temporary_password_reissuable === true));

function name(member: InstituteMember): string {
    return member.user.display_name ?? t('institute.members.unnamed');
}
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
                    <th v-if="hasActions" scope="col">{{ t('instructors.credentials.actionsColumn') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="member in members" :key="member.id">
                    <td>{{ name(member) }}</td>
                    <td>{{ member.roles.map((role) => t(`panel.roles.${role}`)).join(', ') }}</td>
                    <td><StatusBadge kind="membership" :status="member.status" /></td>
                    <td>{{ formatDate(member.activated_at) }}</td>
                    <td v-if="hasActions">
                        <button
                            v-if="member.temporary_password_reissuable"
                            type="button"
                            class="btn btn--ghost btn--sm"
                            :aria-label="t('instructors.credentials.reissueFor', { name: name(member) })"
                            @click="emit('reissue', member)"
                        >
                            {{ t('instructors.credentials.reissue') }}
                        </button>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
