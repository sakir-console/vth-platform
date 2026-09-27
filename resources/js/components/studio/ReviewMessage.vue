<script setup lang="ts">
/**
 * The reviewer's latest word on a version: the requested changes while it is
 * back in draft, or the reason it was discarded or withdrawn. Shown as text.
 */
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

import type { History } from '@/api/contentTypes';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useDateFormat } from '@/composables/useDateFormat';

const props = defineProps<{ history: History; status: string }>();

const { t } = useI18n();
const { formatDateTime } = useDateFormat();

const TITLES: Record<string, string> = {
    changes_requested: 'studio.review.changesRequested',
    discarded: 'studio.review.discarded',
    withdrawn: 'studio.review.withdrawn',
};

/** Only the newest event counts: a later submission replaces an earlier request. */
const latest = computed(() => {
    const entry = props.history.entries[0];

    if (entry === undefined || entry.message === null || TITLES[entry.event] === undefined) {
        return null;
    }

    return entry.event === 'changes_requested' && props.status !== 'draft' ? null : entry;
});
</script>

<template>
    <PanelAlert
        v-if="latest"
        tone="warning"
        :title="t(TITLES[latest.event] ?? 'studio.review.changesRequested')"
        :message="latest.message ?? ''"
        data-testid="review-message"
    >
        <p class="p-note">
            {{
                t('studio.review.by', {
                    name: latest.actor.display_name ?? t('studio.unnamed'),
                    date: formatDateTime(latest.occurred_at),
                })
            }}
        </p>
    </PanelAlert>
</template>
