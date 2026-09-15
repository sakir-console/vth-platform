<script setup lang="ts">
import { useI18n } from 'vue-i18n';

import type { Paginated } from '@/api/institutes';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

defineProps<{ meta: Paginated<unknown>['meta'] }>();
const emit = defineEmits<{ page: [page: number] }>();

const { t } = useI18n();
const { formatNumber } = useLocaleFormat();
</script>

<template>
    <nav class="p-pagination" :aria-label="t('panel.common.pagination')">
        <p>
            {{
                t('panel.common.pageOf', {
                    current: formatNumber(meta.current_page),
                    last: formatNumber(Math.max(1, meta.last_page)),
                })
            }}
            · {{ t('panel.common.total', { count: formatNumber(meta.total) }) }}
        </p>
        <div class="p-actions">
            <button
                type="button"
                class="btn btn--ghost btn--sm"
                :disabled="meta.current_page <= 1"
                @click="emit('page', meta.current_page - 1)"
            >
                {{ t('panel.common.previous') }}
            </button>
            <button
                type="button"
                class="btn btn--ghost btn--sm"
                :disabled="meta.current_page >= meta.last_page"
                @click="emit('page', meta.current_page + 1)"
            >
                {{ t('panel.common.next') }}
            </button>
        </div>
    </nav>
</template>
