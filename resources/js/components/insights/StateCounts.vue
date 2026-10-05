<script setup lang="ts">
/**
 * How many children of the section are in each state of one concept: a
 * stacked CSS bar (decoration only), every count in text, and a table
 * alternative behind a toggle (§9.3, §9.6). Never a child's name.
 */
import '@css/panel/insights.css';

import { computed, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';

import type { MasteryCounts, MasteryState } from '@/api/learning';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

const props = defineProps<{ counts: MasteryCounts; label: string }>();

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();
const tableId = useId();
const showTable = ref(false);

/** Help first, then the path from learning to mastered, then children who have not started. */
const ORDER: MasteryState[] = ['struggling', 'learning', 'provisional', 'mastered', 'not_started'];

const rows = computed(() => ORDER.map((state) => ({ state, count: props.counts[state] })));
const total = computed(() => rows.value.reduce((sum, row) => sum + row.count, 0));
</script>

<template>
    <div class="state-counts" data-testid="state-counts">
        <div class="state-bar" aria-hidden="true">
            <span
                v-for="row in rows.filter((entry) => entry.count > 0)"
                :key="row.state"
                class="state-bar__seg"
                :class="`state--${row.state}`"
                :style="{ flexGrow: row.count }"
            />
        </div>
        <ul class="state-counts__list" :aria-label="t('insights.class.countsLabel', { concept: label })">
            <li v-for="row in rows" :key="row.state" :data-state="row.state">
                <span class="state-counts__swatch" :class="`state--${row.state}`" aria-hidden="true" />
                {{
                    t('insights.class.countLine', {
                        state: t(`insights.states.${row.state}`),
                        count: formatInteger(row.count),
                    })
                }}
            </li>
        </ul>
        <button
            type="button"
            class="btn btn--ghost btn--sm insight-disclosure"
            :aria-expanded="showTable ? 'true' : 'false'"
            :aria-controls="tableId"
            data-testid="state-table-toggle"
            @click="showTable = !showTable"
        >
            {{ showTable ? t('insights.class.hideTable') : t('insights.class.showTable') }}
        </button>
        <div v-show="showTable" :id="tableId" class="data-table-wrap state-counts__table">
            <table class="data-table">
                <caption class="sr-only">
                    {{
                        t('insights.class.countsLabel', { concept: label })
                    }}
                </caption>
                <thead>
                    <tr>
                        <th scope="col">{{ t('insights.class.columns.state') }}</th>
                        <th scope="col">{{ t('insights.class.columns.children') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="row in rows" :key="row.state">
                        <th scope="row">{{ t(`insights.states.${row.state}`) }}</th>
                        <td>{{ formatInteger(row.count) }}</td>
                    </tr>
                    <tr>
                        <th scope="row">{{ t('insights.class.columns.children') }}</th>
                        <td>{{ formatInteger(total) }}</td>
                    </tr>
                </tbody>
            </table>
        </div>
    </div>
</template>
