<script setup lang="ts">
/**
 * Application documents. Download links point to authorised API endpoints
 * that answer with private attachments; nothing is served from public storage.
 */
import { useI18n } from 'vue-i18n';

import type { ApplicationDocument } from '@/api/institutes';
import { useDateFormat } from '@/composables/useDateFormat';
import { vScrollRegion } from '@/directives/scrollRegion';

withDefaults(
    defineProps<{
        documents: ApplicationDocument[];
        hrefFor?: (document: ApplicationDocument) => string;
        deletable?: boolean;
        busyId?: string | null;
    }>(),
    { hrefFor: undefined, deletable: false, busyId: null },
);

const emit = defineEmits<{ delete: [document: ApplicationDocument] }>();

const { t } = useI18n();
const { formatFileSize, formatDateTime } = useDateFormat();
</script>

<template>
    <div v-if="documents.length" v-scroll-region class="data-table-wrap">
        <table class="data-table">
            <caption class="sr-only">
                {{
                    t('applications.documents.caption')
                }}
            </caption>
            <thead>
                <tr>
                    <th scope="col">{{ t('applications.documents.columns.name') }}</th>
                    <th scope="col">{{ t('applications.documents.columns.size') }}</th>
                    <th scope="col">{{ t('applications.documents.columns.state') }}</th>
                    <th v-if="deletable" scope="col">{{ t('applications.documents.columns.actions') }}</th>
                </tr>
            </thead>
            <tbody>
                <tr v-for="document in documents" :key="document.id">
                    <td>
                        <a
                            v-if="hrefFor"
                            :href="hrefFor(document)"
                            :aria-label="t('applications.documents.download', { name: document.original_name })"
                            >{{ document.original_name }}</a
                        >
                        <span v-else>{{ document.original_name }}</span>
                        <span class="data-table__meta">{{ formatDateTime(document.created_at) }}</span>
                    </td>
                    <td>{{ formatFileSize(document.size_bytes) }}</td>
                    <td>
                        <span v-if="document.removed_at">{{ t('applications.documents.removed') }}</span>
                        <span v-else>{{
                            document.submitted_at
                                ? t('applications.documents.submitted')
                                : t('applications.documents.notSubmitted')
                        }}</span>
                        <span v-if="document.scan_status === 'not_scanned'" class="data-table__meta">{{
                            t('applications.documents.notScanned')
                        }}</span>
                    </td>
                    <td v-if="deletable">
                        <button
                            v-if="document.can_delete"
                            type="button"
                            class="btn btn--ghost btn--sm"
                            :disabled="busyId === document.id"
                            :aria-label="t('applications.documents.delete', { name: document.original_name })"
                            @click="emit('delete', document)"
                        >
                            {{ t('applications.documents.deleteShort') }}
                        </button>
                    </td>
                </tr>
            </tbody>
        </table>
    </div>
    <p v-else class="p-empty">{{ t('applications.documents.empty') }}</p>
</template>
