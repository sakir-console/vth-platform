<script setup lang="ts">
import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

import { useLocaleStore } from '@/stores/locale';

defineProps<{
    /** Login top bar variant with a surface background. */
    surface?: boolean;
}>();

const { t } = useI18n();
const localeStore = useLocaleStore();

/** The switch offers the other language, labelled in that language. */
const target = computed(() => (localeStore.locale === 'bn' ? 'en' : 'bn'));
const labelKey = computed(() => (target.value === 'en' ? 'language.switchToEnglish' : 'language.switchToBangla'));
</script>

<template>
    <!--
        Added in Phase 1B (the approved design has no language control).
        data-parity-exclude removes it from reference-parity screenshots only.
    -->
    <button
        type="button"
        class="icon-btn lang-switch"
        :class="{ 'icon-btn--surface': surface }"
        :lang="target"
        :aria-label="t(`${labelKey}.label`)"
        data-parity-exclude
        @click="localeStore.setLocale(target)"
    >
        <span aria-hidden="true">{{ t(`${labelKey}.short`) }}</span>
    </button>
</template>
