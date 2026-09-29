<script setup lang="ts">
/**
 * Days in a row (D-195): the last seven days as icon + text (studied, rest
 * day, not yet), the current and the best run of days. A broken run is never
 * announced as lost: it only invites a new start. A child who has never
 * had a day in a row is invited to a first day instead.
 */
import '@css/panel/learning.css';

import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

import type { LearnerRewards, StreakDay } from '@/api/learning';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { DEFAULT_LOCALE, isSupportedLocale, LOCALE_TAGS } from '@/i18n';
import { localDateInstant } from '@/utils/learning';

import StreakIcon from './StreakIcon.vue';

const props = defineProps<{ streak: LearnerRewards['streak']; today: string }>();

const { t, locale } = useI18n();
const { formatInteger } = useLocaleFormat();

const weekday = computed(
    () =>
        new Intl.DateTimeFormat(LOCALE_TAGS[isSupportedLocale(locale.value) ? locale.value : DEFAULT_LOCALE].intl, {
            weekday: 'short',
            timeZone: 'Asia/Dhaka',
        }),
);

type Mark = 'studied' | 'rest' | 'notYet';

function mark(day: StreakDay): Mark {
    if (day.studied) {
        return 'studied';
    }

    return day.rest ? 'rest' : 'notYet';
}

const hasRest = computed(() => props.streak.days.some((day) => day.rest));
</script>

<template>
    <section class="panel-card learn-card streak-strip" data-testid="streak-strip" aria-labelledby="streak-title">
        <h2 id="streak-title" class="panel-card__title">{{ t('learning.rewards.streakHeading') }}</h2>
        <p class="streak-strip__current">
            <StreakIcon class="learn-icon learn-icon--streak learn-icon--big" />
            <span>{{
                streak.current > 0
                    ? t('learning.rewards.streak', { count: formatInteger(streak.current) })
                    : streak.best === 0
                      ? t('learning.rewards.firstStart')
                      : t('learning.rewards.newStart')
            }}</span>
        </p>
        <p v-if="streak.current > 0 && streak.best > 0" class="learn-card__meta">
            {{ t('learning.rewards.streakBest', { count: formatInteger(streak.best) }) }}
        </p>
        <ol class="streak-strip__days">
            <li
                v-for="day in streak.days"
                :key="day.date"
                class="streak-day"
                :class="`streak-day--${mark(day)}`"
                :data-mark="mark(day)"
                :aria-current="day.date === today ? 'date' : undefined"
            >
                <span class="streak-day__name">{{ weekday.format(new Date(localDateInstant(day.date))) }}</span>
                <svg class="streak-day__icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                    <path v-if="mark(day) === 'studied'" d="M5 12.5l4.5 4.5L19 7.5" />
                    <path v-else-if="mark(day) === 'rest'" d="M15.5 4.5a8 8 0 1 0 4 11 6.5 6.5 0 0 1-4-11z" />
                    <circle v-else cx="12" cy="12" r="6" fill="none" stroke="currentColor" stroke-width="2" />
                </svg>
                {{ ' '
                }}<span class="streak-day__text">{{
                    day.date === today && mark(day) === 'notYet'
                        ? t('learning.rewards.dayToday')
                        : t(`learning.rewards.day.${mark(day)}`)
                }}</span>
            </li>
        </ol>
        <p v-if="streak.studied_today" class="p-note">{{ t('learning.rewards.studiedToday') }}</p>
        <p v-if="hasRest" class="p-note">{{ t('learning.rewards.streakRest') }}</p>
    </section>
</template>
