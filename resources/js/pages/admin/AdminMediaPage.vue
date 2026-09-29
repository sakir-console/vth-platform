<script setup lang="ts">
/**
 * The stored images, recordings and Lottie animations lessons may use.
 * Authors upload new files here; the server checks each file, converts images
 * to WebP, checks and normalises animations, and stores it privately, so
 * every file is served only to signed-in staff and to the libraries that show
 * a published lesson using it. An animation shows its first frame and moves
 * only while its play toggle is pressed; one plays at a time.
 */
import '@css/panel/authoring.css';

import { computed, onMounted, reactive, ref } from 'vue';
import { useI18n } from 'vue-i18n';

import type { MediaAsset, MediaQuery } from '@/api/content';
import type { MediaKind } from '@/api/contentTypes';
import MediaUploader from '@/components/authoring/MediaUploader.vue';
import FormField from '@/components/panel/FormField.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PaginationNav from '@/components/panel/PaginationNav.vue';
import LottieView from '@/components/slides/LottieView.vue';
import { useContentApi } from '@/composables/useContentApi';
import { useDateFormat } from '@/composables/useDateFormat';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useAdminNav } from '@/composables/usePanelNav';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { useAuthStore } from '@/stores/auth';

const KINDS: readonly MediaKind[] = ['image', 'audio', 'lottie'];

const { t } = useI18n();
const { formatDate, formatFileSize } = useDateFormat();
const { formatInteger, formatNumber } = useLocaleFormat();
const auth = useAuthStore();
const api = useContentApi();
const nav = useAdminNav();

const canUpload = computed(() => auth.hasPlatformPermission('platform.content.author'));

const filters = reactive<{ kind: MediaKind | ''; q: string }>({ kind: '', q: '' });
const query = ref<MediaQuery>({ page: 1 });
/** The animation playing now, if any. */
const playing = ref<string | null>(null);

function setPlaying(id: string, play: boolean): void {
    if (play) {
        playing.value = id;
    } else if (playing.value === id) {
        playing.value = null;
    }
}

const { data: page, loading, error, run } = useLoader((signal) => api.media(query.value, signal));

function apply(): void {
    query.value = { kind: filters.kind || undefined, q: filters.q.trim() || undefined, page: 1 };
    void run();
}

function go(target: number): void {
    query.value = { ...query.value, page: target };
    void run();
}

function onUploaded(): void {
    query.value = { ...query.value, page: 1 };
    void run();
}

function details(asset: MediaAsset): string {
    return [
        t(`authoring.media.kinds.${asset.kind}`),
        formatFileSize(asset.size_bytes),
        asset.duration_ms !== null
            ? t('authoring.media.duration', { seconds: formatNumber(Math.round(asset.duration_ms / 100) / 10) })
            : '',
        asset.width !== null && asset.height !== null
            ? t('authoring.media.dimensions', {
                  width: formatInteger(asset.width),
                  height: formatInteger(asset.height),
              })
            : '',
    ]
        .filter((part) => part !== '')
        .join(' · ');
}

onMounted(run);
</script>

<template>
    <PanelLayout
        :title="t('authoring.mediaPage.title')"
        :lede="t('authoring.mediaPage.lede')"
        :nav="nav"
        :nav-label="t('admin.navLabelContent')"
    >
        <section v-if="canUpload" class="panel-card" data-testid="media-upload">
            <MediaUploader @uploaded="onUploaded" />
        </section>

        <form class="panel-card" role="search" novalidate @submit.prevent="apply">
            <div class="p-filters">
                <FormField v-slot="{ id }" :label="t('authoring.mediaPage.search')">
                    <input
                        :id="id"
                        v-model="filters.q"
                        class="p-field__control"
                        type="search"
                        name="q"
                        maxlength="120"
                    />
                </FormField>
                <FormField v-slot="{ id }" :label="t('authoring.mediaPage.kind')">
                    <select :id="id" v-model="filters.kind" class="p-field__control" name="kind">
                        <option value="">{{ t('panel.common.all') }}</option>
                        <option v-for="kind in KINDS" :key="kind" :value="kind">
                            {{ t(`authoring.media.kinds.${kind}`) }}
                        </option>
                    </select>
                </FormField>
                <div class="p-actions">
                    <button type="submit" class="btn btn--ghost">{{ t('authoring.list.filters.apply') }}</button>
                </div>
            </div>
        </form>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="page">
                <p v-if="page.data.length === 0" class="p-empty">{{ t('authoring.mediaPage.empty') }}</p>
                <ul v-else class="authoring-media-grid" data-testid="media-list">
                    <li v-for="asset in page.data" :key="asset.id" class="authoring-media">
                        <img
                            v-if="asset.kind === 'image'"
                            class="authoring-media__preview"
                            :src="asset.url"
                            alt=""
                            :width="asset.width ?? undefined"
                            :height="asset.height ?? undefined"
                            loading="lazy"
                        />
                        <LottieView
                            v-else-if="asset.kind === 'lottie'"
                            class="authoring-media__preview"
                            :url="asset.url"
                            :alt="asset.label"
                            still-frame="first"
                            controls
                            :play="playing === asset.id"
                            @update:play="setPlaying(asset.id, $event)"
                        />
                        <audio
                            v-else
                            class="authoring-media__audio"
                            controls
                            preload="none"
                            :src="asset.url"
                            :aria-label="asset.label"
                        ></audio>
                        <p class="authoring-media__label">{{ asset.label }}</p>
                        <p class="authoring-media__meta">{{ details(asset) }}</p>
                        <p class="authoring-media__meta">
                            {{
                                t('authoring.media.uploadedBy', {
                                    name: asset.uploaded_by.display_name ?? t('studio.unnamed'),
                                    date: formatDate(asset.created_at),
                                })
                            }}
                        </p>
                    </li>
                </ul>
                <PaginationNav v-if="page.meta.last_page > 1" :meta="page.meta" @page="go" />
            </template>
        </LoadState>
    </PanelLayout>
</template>
