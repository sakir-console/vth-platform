<script setup lang="ts">
/**
 * A child's study days in this class subject (§9.3, child page): one square
 * per day, oldest first, with the day and its state in text. The tick is
 * decoration; the words carry the meaning. Learning only: class checks never
 * make a day active (§5.7).
 */
import '@css/panel/insights.css';

import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

import { useDateFormat } from '@/composables/useDateFormat';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { localDateInstant } from '@/utils/learning';

const props = defineProps<{ days: { date: string; active: boolean }[] }>();

const { t } = useI18n();
const { formatDate } = useDateFormat();
const { formatInteger } = useLocaleFormat();

const active = computed(() => props.days.filter((day) => day.active).length);
</script>

<template>
    <div class="insight-row" data-testid="study-days">
        <p>
            {{ t('insights.student.activeDays', { active: formatInteger(active), days: formatInteger(days.length) }) }}
        </p>
        <ol class="study-days">
            <li
                v-for="day in days"
                :key="day.date"
                class="study-days__day"
                :class="{ 'is-active': day.active }"
                :data-active="day.active ? 'true' : 'false'"
            >
                <span class="study-days__mark" aria-hidden="true">{{ day.active ? '✓' : '·' }}</span>
                <span class="sr-only">{{
                    t('insights.student.dayLabel', {
                        date: formatDate(localDateInstant(day.date)),
                        state: day.active ? t('insights.student.dayActive') : t('insights.student.dayInactive'),
                    })
                }}</span>
                <span aria-hidden="true">{{ formatInteger(Number(day.date.slice(8, 10))) }}</span>
            </li>
        </ol>
    </div>
</template>
