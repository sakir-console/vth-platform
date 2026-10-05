<script setup lang="ts">
/**
 * A child count for the Institute Admin (D-214): the number in text, with an
 * optional CSS bar beside it, or "দেখানো হয় না" when the server suppressed
 * it. A suppressed count is never shown as a number, a bar or a range.
 */
import '@css/panel/insights.css';

import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

import type { CountBand } from '@/api/insights';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

const props = withDefaults(defineProps<{ band: CountBand; of?: number | null }>(), { of: null });

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();

const value = computed(() => (props.band.suppressed ? null : props.band.value));
const width = computed(() =>
    value.value === null || props.of === null || props.of <= 0
        ? null
        : `${Math.min(100, Math.round((value.value / props.of) * 100))}%`,
);
</script>

<template>
    <span class="count-band" data-testid="count-band">
        <template v-if="value !== null">
            <span v-if="width !== null" class="count-band__bar" aria-hidden="true">
                <span class="count-band__fill" :style="{ width }" />
            </span>
            <span class="count-band__value">{{
                t('insights.overview.children', { count: formatInteger(value) })
            }}</span>
        </template>
        <span v-else class="count-band__hidden" data-testid="count-hidden">{{ t('insights.overview.hidden') }}</span>
    </span>
</template>
