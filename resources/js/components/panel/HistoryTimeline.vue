<script setup lang="ts">
import { useI18n } from 'vue-i18n';

import type { StudentHistoryEntry } from '@/api/guardians';
import type { ApplicationHistoryEntry } from '@/api/institutes';
import type { InstructorHistoryEntry } from '@/api/instructors';
import { useDateFormat } from '@/composables/useDateFormat';

import StatusBadge from './StatusBadge.vue';

withDefaults(
    defineProps<{
        entries: (ApplicationHistoryEntry | InstructorHistoryEntry | StudentHistoryEntry)[];
        internal?: boolean;
        kind?: 'application' | 'instructorApplication' | 'studentApplication';
    }>(),
    { internal: false, kind: 'application' },
);

const { t } = useI18n();
const { formatDateTime } = useDateFormat();
</script>

<template>
    <ol v-if="entries.length" class="p-timeline">
        <li v-for="entry in entries" :key="entry.id">
            <div class="p-timeline__head">
                <StatusBadge :kind="kind" :status="entry.to_status" />
                <span
                    >{{ t(`panel.actorRoles.${entry.actor_role}`)
                    }}<template v-if="internal && entry.actor?.display_name">
                        · {{ entry.actor.display_name }}</template
                    ></span
                >
                <time class="p-timeline__time" :datetime="entry.created_at">{{
                    formatDateTime(entry.created_at)
                }}</time>
            </div>
            <p v-if="entry.note" class="p-timeline__note">
                <strong>{{ t('applications.history.note') }}:</strong> {{ entry.note }}
            </p>
            <p v-if="internal && entry.internal_note" class="p-timeline__internal">
                <strong>{{ t('applications.history.internalNote') }}:</strong> {{ entry.internal_note }}
            </p>
        </li>
    </ol>
    <p v-else class="p-empty">{{ t('applications.history.empty') }}</p>
</template>
