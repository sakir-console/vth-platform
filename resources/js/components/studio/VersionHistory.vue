<script setup lang="ts">
/**
 * The append-only history of a version, newest first. The version carries its
 * latest ten events; the whole history loads page by page on request.
 * Messages are shown as text.
 */
import '@css/panel/studio.css';

import { computed, ref, shallowRef, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';

import type { History, Paginated, VersionEvent } from '@/api/contentTypes';
import PaginationNav from '@/components/panel/PaginationNav.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useDateFormat } from '@/composables/useDateFormat';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { errorMessageOf } from '@/utils/apiErrors';

import StudioStatusBadge from './StudioStatusBadge.vue';

const props = defineProps<{
    history: History;
    load?: (page: number) => Promise<Paginated<VersionEvent>>;
}>();

const EVENTS = ['created', 'submitted', 'changes_requested', 'published', 'superseded', 'discarded', 'withdrawn'];

const { t } = useI18n();
const { formatDateTime } = useDateFormat();
const { formatNumber } = useLocaleFormat();
const titleId = useId();

const page = shallowRef<Paginated<VersionEvent> | null>(null);
const loading = ref(false);
const error = ref('');

const entries = computed(() => page.value?.data ?? props.history.entries);
/** Requests started before the history last changed; their pages are stale. */
let generation = 0;

// A transition returns the version with its new history: a page loaded earlier ("Show all") no longer
// lists every event, so the version's own latest events are shown again.
watch(
    () => props.history,
    () => {
        generation += 1;
        page.value = null;
        error.value = '';
        loading.value = false;
    },
);

function eventLabel(event: string): string {
    return EVENTS.includes(event) ? t(`studio.events.${event}`) : t('studio.events.unknown');
}

async function show(target: number): Promise<void> {
    if (props.load === undefined) {
        return;
    }

    const current = generation;
    loading.value = true;
    error.value = '';

    try {
        const loaded = await props.load(target);

        if (current === generation) {
            page.value = loaded;
        }
    } catch (failure) {
        if (current === generation) {
            error.value = errorMessageOf(failure, t);
        }
    } finally {
        if (current === generation) {
            loading.value = false;
        }
    }
}
</script>

<template>
    <section class="panel-card" :aria-labelledby="titleId">
        <h2 :id="titleId" class="panel-card__title">{{ t('studio.history.title') }}</h2>
        <ol v-if="entries.length" class="p-timeline">
            <li v-for="entry in entries" :key="entry.id">
                <div class="p-timeline__head">
                    <strong>{{ eventLabel(entry.event) }}</strong>
                    <StudioStatusBadge v-if="entry.to_status" :status="entry.to_status" />
                    <span>{{ entry.actor.display_name ?? t('studio.unnamed') }}</span>
                    <time class="p-timeline__time" :datetime="entry.occurred_at">{{
                        formatDateTime(entry.occurred_at)
                    }}</time>
                </div>
                <p v-if="entry.message" class="p-timeline__note">{{ entry.message }}</p>
            </li>
        </ol>
        <p v-else class="p-empty">{{ t('studio.history.empty') }}</p>

        <PanelAlert v-if="error" :message="error" />
        <PaginationNav v-if="page && page.meta.last_page > 1" :meta="page.meta" @page="show" />
        <div v-else-if="!page && load && history.total > history.entries.length" class="p-actions">
            <button type="button" class="btn btn--ghost btn--sm" :disabled="loading" @click="show(1)">
                {{ t('studio.history.showAll', { count: formatNumber(history.total) }) }}
            </button>
        </div>
    </section>
</template>
