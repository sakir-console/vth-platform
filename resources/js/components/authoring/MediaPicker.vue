<script setup lang="ts">
/**
 * Chooses a stored image or recording for a block. A modal dialog: focus
 * moves in, stays inside while it is open, Escape closes it, and focus
 * returns to the control that opened it. Authors can upload a new file here
 * and it is chosen at once.
 */
import '@css/panel/authoring.css';

import { computed, ref, toRef, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';

import type { MediaAsset } from '@/api/content';
import type { MediaKind } from '@/api/contentTypes';
import FormField from '@/components/panel/FormField.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PaginationNav from '@/components/panel/PaginationNav.vue';
import { useContentApi } from '@/composables/useContentApi';
import { useDateFormat } from '@/composables/useDateFormat';
import { useFocusTrap } from '@/composables/useFocusTrap';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useAuthStore } from '@/stores/auth';

import MediaUploader from './MediaUploader.vue';

const props = defineProps<{ open: boolean; kind: MediaKind }>();
const emit = defineEmits<{ close: []; select: [asset: MediaAsset] }>();

const { t } = useI18n();
const { formatFileSize } = useDateFormat();
const { formatInteger } = useLocaleFormat();
const auth = useAuthStore();
const api = useContentApi();
const titleId = useId();

const dialog = ref<HTMLElement | null>(null);
const search = ref('');
const query = ref<{ q?: string; page: number }>({ page: 1 });

const { data, loading, error, run } = useLoader((signal) =>
    api.media({ kind: props.kind, q: query.value.q, page: query.value.page, per_page: 12 }, signal),
);

const canUpload = computed(() => auth.hasPlatformPermission('platform.content.author'));

useFocusTrap(dialog, toRef(props, 'open'), {
    initialFocus: () => dialog.value?.querySelector<HTMLElement>('input[type="search"]'),
});

watch(
    () => props.open,
    (open) => {
        if (open) {
            search.value = '';
            query.value = { page: 1 };
            void run();
        }
    },
    { immediate: true },
);

function apply(): void {
    query.value = { q: search.value.trim() || undefined, page: 1 };
    void run();
}

function go(page: number): void {
    query.value = { ...query.value, page };
    void run();
}

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        event.stopPropagation();
        emit('close');
    }
}

function dimensions(asset: MediaAsset): string {
    return asset.width !== null && asset.height !== null
        ? t('authoring.media.dimensions', { width: formatInteger(asset.width), height: formatInteger(asset.height) })
        : '';
}
</script>

<template>
    <div v-if="open" class="p-dialog-backdrop" @keydown="onKeydown">
        <div
            ref="dialog"
            class="p-dialog authoring-picker"
            role="dialog"
            aria-modal="true"
            :aria-labelledby="titleId"
            data-testid="media-picker"
        >
            <h2 :id="titleId" class="p-dialog__title">
                {{ kind === 'image' ? t('authoring.media.pickImage') : t('authoring.media.pickAudio') }}
            </h2>

            <form class="authoring-picker__search" role="search" novalidate @submit.prevent.stop="apply">
                <FormField v-slot="{ id }" :label="t('authoring.media.search')">
                    <input
                        :id="id"
                        v-model="search"
                        class="p-field__control"
                        type="search"
                        name="q"
                        maxlength="120"
                        autocomplete="off"
                    />
                </FormField>
                <button type="submit" class="btn btn--ghost btn--sm">{{ t('authoring.media.searchSubmit') }}</button>
            </form>

            <LoadState :loading="loading" :error="error" @retry="run">
                <template v-if="data">
                    <p v-if="data.data.length === 0" class="p-empty">{{ t('authoring.media.empty') }}</p>
                    <ul v-else class="authoring-media-grid">
                        <li v-for="asset in data.data" :key="asset.id" class="authoring-media">
                            <img
                                v-if="asset.kind === 'image'"
                                class="authoring-media__preview"
                                :src="asset.url"
                                alt=""
                                :width="asset.width ?? undefined"
                                :height="asset.height ?? undefined"
                                loading="lazy"
                            />
                            <p class="authoring-media__label">{{ asset.label }}</p>
                            <p class="authoring-media__meta">
                                {{ [formatFileSize(asset.size_bytes), dimensions(asset)].filter(Boolean).join(' · ') }}
                            </p>
                            <button
                                type="button"
                                class="btn btn--brand btn--sm"
                                :aria-label="t('authoring.media.chooseNamed', { label: asset.label })"
                                @click="emit('select', asset)"
                            >
                                {{ t('authoring.media.choose') }}
                            </button>
                        </li>
                    </ul>
                    <PaginationNav v-if="data.meta.last_page > 1" :meta="data.meta" @page="go" />
                </template>
            </LoadState>

            <details v-if="canUpload" class="authoring-picker__upload">
                <summary>{{ t('authoring.media.uploadNew') }}</summary>
                <MediaUploader :kind="kind" @uploaded="emit('select', $event)" />
            </details>

            <div class="p-actions">
                <button type="button" class="btn btn--ghost" @click="emit('close')">
                    {{ t('authoring.media.close') }}
                </button>
            </div>
        </div>
    </div>
</template>
