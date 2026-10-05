<script setup lang="ts">
/**
 * One question of a check's results (T12, §9.3): for choice and blank, how
 * many children chose each letter (Latin A–D, as on the paper), the "সঠিক"
 * marker in text and the mistake beside each linked wrong letter; for number
 * questions, the wrong numbers with how many wrote each. Counts only: no
 * percentages, no names.
 */
import '@css/panel/assessments.css';

import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

import type { AssessmentResults } from '@/api/assessments';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { vScrollRegion } from '@/directives/scrollRegion';

const props = defineProps<{ item: AssessmentResults['items'][number] }>();

const { t } = useI18n();
const { formatInteger, formatNumber } = useLocaleFormat();

const caption = computed(() =>
    t('assessments.results.itemCaption', { position: formatInteger(props.item.position), prompt: props.item.prompt }),
);

function number(value: number): string {
    return formatNumber(value, { useGrouping: false, maximumFractionDigits: 3 });
}
</script>

<template>
    <div class="result-item" data-testid="letter-distribution">
        <h3 class="check-section__title" :lang="item.lang">{{ caption }}</h3>
        <p v-if="item.voided" class="p-note">{{ t('assessments.results.voided') }}</p>
        <template v-else>
            <p class="bank-card__meta">
                {{
                    t('assessments.results.itemSummary', {
                        answered: formatInteger(item.answered),
                        correct: formatInteger(item.correct),
                    })
                }}
                <template v-if="item.no_answer > 0">
                    · {{ t('assessments.results.noAnswer', { count: formatInteger(item.no_answer) }) }}
                </template>
            </p>

            <div v-if="item.letters.length > 0" v-scroll-region class="data-table-wrap">
                <table class="data-table">
                    <caption class="sr-only">
                        {{
                            caption
                        }}
                    </caption>
                    <thead>
                        <tr>
                            <th scope="col">{{ t('assessments.results.letter') }}</th>
                            <th scope="col">{{ t('assessments.results.chosen') }}</th>
                            <th scope="col">{{ t('assessments.results.mistake') }}</th>
                        </tr>
                    </thead>
                    <tbody>
                        <tr v-for="letter in item.letters" :key="letter.letter" data-testid="letter-row">
                            <th scope="row">
                                <span class="option-letter" dir="ltr">{{ letter.letter }}</span>
                                <span v-if="letter.is_correct" class="result-correct" data-testid="correct-marker">
                                    {{ t('assessments.results.correctMark') }}</span
                                >
                            </th>
                            <td>{{ formatInteger(letter.chosen) }}</td>
                            <td>
                                <span
                                    v-if="letter.misconception"
                                    class="mistake-chip"
                                    :lang="letter.misconception.lang"
                                    >{{ letter.misconception.title }}</span
                                >
                                <span v-else>{{ t('assessments.results.none') }}</span>
                            </td>
                        </tr>
                    </tbody>
                </table>
            </div>

            <template v-if="item.type === 'number'">
                <p v-if="item.wrong_numbers.length === 0" class="p-empty">
                    {{ t('assessments.results.noWrongNumbers') }}
                </p>
                <div v-else v-scroll-region class="data-table-wrap">
                    <table class="data-table">
                        <caption class="sr-only">
                            {{
                                `${caption} — ${t('assessments.results.wrongNumbers')}`
                            }}
                        </caption>
                        <thead>
                            <tr>
                                <th scope="col">{{ t('assessments.results.value') }}</th>
                                <th scope="col">{{ t('assessments.results.count') }}</th>
                                <th scope="col">{{ t('assessments.results.mistake') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            <tr v-for="wrong in item.wrong_numbers" :key="wrong.value" data-testid="wrong-number-row">
                                <th scope="row">{{ number(wrong.value) }}</th>
                                <td>{{ formatInteger(wrong.count) }}</td>
                                <td>
                                    <span
                                        v-if="wrong.misconception"
                                        class="mistake-chip"
                                        :lang="wrong.misconception.lang"
                                        >{{ wrong.misconception.title }}</span
                                    >
                                    <span v-else>{{ t('assessments.results.none') }}</span>
                                </td>
                            </tr>
                        </tbody>
                    </table>
                </div>
            </template>
        </template>
    </div>
</template>
