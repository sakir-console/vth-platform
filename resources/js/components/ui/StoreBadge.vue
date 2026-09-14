<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

import { STORE_BADGES, type StoreKey } from '@/content/home';

import AppIcon from './AppIcon.vue';
import ComingSoonLink from './ComingSoonLink.vue';

const props = defineProps<{
    store: StoreKey;
    /** Footer variant uses the shorter "DOWNLOAD ON" caption for the App Store. */
    short?: boolean;
}>();

const { t } = useI18n();

const icon = computed(() => STORE_BADGES.find((badge) => badge.key === props.store)?.icon ?? '');
const prefix = computed(() =>
    props.short && props.store === 'appStore' ? t('stores.appStore.prefixShort') : t(`stores.${props.store}.prefix`),
);
</script>

<template>
    <!-- App downloads are not published yet. -->
    <ComingSoonLink class="store-card">
        <AppIcon :name="icon" viewBox="0 0 24 24" />
        <div>
            <small>{{ prefix }}</small
            ><b>{{ t(`stores.${store}.name`) }}</b>
        </div>
    </ComingSoonLink>
</template>
