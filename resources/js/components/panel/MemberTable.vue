<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import type { InstituteMember } from '@/api/institutes';
import { useDateFormat } from '@/composables/useDateFormat';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

import StatusBadge from './StatusBadge.vue';

const props = withDefaults(
    defineProps<{
        members: InstituteMember[];
        /** Set when the viewer may add guardians; links appear on active student members. */
        guardianInstituteId?: string | null;
    }>(),
    { guardianInstituteId: null },
);
const emit = defineEmits<{ reissue: [member: InstituteMember] }>();

const { t } = useI18n();
const { formatDate } = useDateFormat();
const { formatNumber } = useLocaleFormat();

function canAddGuardian(member: InstituteMember): boolean {
    return props.guardianInstituteId !== null && member.status === 'active' && member.roles.includes('student');
}

/** The label follows the server's verified-guardian count; the API still decides every addition. */
function hasGuardians(member: InstituteMember): boolean {
    return (member.verified_guardians ?? 0) > 0;
}

/** The server marks the accounts whose unused temporary password may be replaced. */
const hasActions = computed(() =>
    props.members.some((member) => member.temporary_password_reissuable === true || canAddGuardian(member)),
);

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
                        <RouterLink
                            v-if="canAddGuardian(member)"
                            class="btn btn--ghost btn--sm"
                            :to="{
                                name: 'institute-student-guardian-new',
                                params: { instituteId: guardianInstituteId, membershipId: member.id },
                            }"
                            :aria-label="
                                t(
                                    hasGuardians(member)
                                        ? 'guardians.addGuardian.linkAnotherFor'
                                        : 'guardians.addGuardian.linkFor',
                                    { name: name(member) },
                                )
                            "
                            >{{
                                t(
                                    hasGuardians(member)
                                        ? 'guardians.addGuardian.linkAnother'
                                        : 'guardians.addGuardian.link',
                                )
                            }}</RouterLink
                        >
                        <span
                            v-if="canAddGuardian(member) && member.verified_guardians !== undefined"
                            class="data-table__meta"
                            >{{
                                t('guardians.addGuardian.verifiedCount', {
                                    count: formatNumber(member.verified_guardians),
                                })
                            }}</span
                        >
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
</template>
