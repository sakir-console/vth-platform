<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

import { errorMessageOf, isNotFound } from '@/utils/apiErrors';

import PanelAlert from './PanelAlert.vue';

const props = defineProps<{ loading: boolean; error: unknown }>();
const emit = defineEmits<{ retry: [] }>();

const { t } = useI18n();
const missing = computed(() => isNotFound(props.error));
const message = computed(() => (missing.value ? t('panel.errors.notFound') : errorMessageOf(props.error, t)));
</script>

<template>
    <p v-if="loading" class="p-empty" role="status">{{ t('panel.common.loading') }}</p>
    <div v-else-if="error" class="panel-card">
        <PanelAlert :message="message" />
        <div v-if="!missing" class="p-actions">
            <button type="button" class="btn btn--ghost btn--sm" @click="emit('retry')">
                {{ t('panel.common.retry') }}
            </button>
        </div>
    </div>
    <slot v-else />
</template>
