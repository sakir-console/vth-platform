<script setup lang="ts">
/**
 * A verified guardian's view of a child's learning at the link's institute
 * (L15, §6.11): this week in big numbers with icons and one plain sentence
 * each, the ideas going well and those needing a little help, and this
 * week's stars and badges earned there. No percentages, scores, ranks,
 * answers or other children. It loads itself, like the academic card.
 */
import '@css/panel/learning.css';

import { onMounted } from 'vue';
import { useI18n } from 'vue-i18n';

import type { ConceptName } from '@/api/learning';
import LoadState from '@/components/panel/LoadState.vue';
import { useLearningApi } from '@/composables/useLearningApi';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useRouteScope } from '@/composables/useRouteScope';
import { localizedName } from '@/utils/institutes';

import BadgeName from './rewards/BadgeName.vue';
import StarIcon from './rewards/StarIcon.vue';
import StreakIcon from './rewards/StreakIcon.vue';

const props = defineProps<{ studentId: string }>();

const { t, locale } = useI18n();
const { formatInteger } = useLocaleFormat();
const api = useLearningApi();

const { data, loading, error, run } = useLoader((signal) => api.childLearning(props.studentId, signal), {
    scope: useRouteScope('studentId'),
});

onMounted(run);

function names(list: ConceptName[]): ConceptName[] {
    return list.slice(0, 3);
}
</script>

<template>
    <section
        class="panel-card learn-card child-learning"
        data-testid="child-learning-card"
        aria-labelledby="child-learning"
    >
        <h2 id="child-learning" class="panel-card__title">{{ t('learning.guardian.title') }}</h2>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="data">
                <p v-if="data.paused" class="p-note" data-testid="child-learning-paused">
                    {{ t('learning.guardian.paused') }}
                </p>
                <p v-if="!data.available" class="p-empty" data-testid="child-learning-not-here">
                    {{ t('learning.guardian.notHere') }}
                </p>
                <template v-else>
                    <ul class="child-learning__figures">
                        <li class="child-learning__figure">
                            <StreakIcon class="learn-icon learn-icon--streak learn-icon--big" />
                            <span class="child-learning__number" aria-hidden="true">{{
                                formatInteger(data.week.active_days)
                            }}</span>
                            <span>{{
                                t('learning.guardian.activeDays', { count: formatInteger(data.week.active_days) })
                            }}</span>
                        </li>
                        <li class="child-learning__figure">
                            <svg
                                class="learn-icon learn-icon--big"
                                viewBox="0 0 24 24"
                                aria-hidden="true"
                                focusable="false"
                            >
                                <path
                                    d="M4 6c3-1.5 5.5-1.5 8 .5 2.5-2 5-2 8-.5v12c-3-1.5-5.5-1.5-8 .5-2.5-2-5-2-8-.5z"
                                />
                            </svg>
                            <span class="child-learning__number" aria-hidden="true">{{
                                formatInteger(data.week.lessons_finished)
                            }}</span>
                            <span>{{
                                t('learning.guardian.lessonsFinished', {
                                    count: formatInteger(data.week.lessons_finished),
                                })
                            }}</span>
                        </li>
                        <li class="child-learning__figure">
                            <StarIcon class="learn-icon learn-icon--star learn-icon--big" />
                            <span class="child-learning__number" aria-hidden="true">{{
                                formatInteger(data.rewards.stars_week)
                            }}</span>
                            <span>{{
                                t('learning.guardian.starsWeek', { count: formatInteger(data.rewards.stars_week) })
                            }}</span>
                        </li>
                    </ul>

                    <p v-if="data.rewards.badges_week.length" class="child-learning__badges">
                        {{ t('learning.guardian.badgesWeek') }}
                        <template v-for="(badge, index) in data.rewards.badges_week.slice(0, 3)" :key="index">
                            <span v-if="index > 0">, </span>
                            <BadgeName :badge="badge" />
                        </template>
                    </p>

                    <div v-for="subject in data.subjects" :key="subject.subject.id" class="child-learning__subject">
                        <h3 class="learn-subheading">
                            {{ localizedName(locale, subject.subject.name, subject.subject.name_en) }}
                        </h3>
                        <p v-if="subject.doing_well.length">
                            {{ t('learning.guardian.doingWell') }}
                            <template v-for="(concept, index) in names(subject.doing_well)" :key="index">
                                <span v-if="index > 0">, </span>
                                <span :lang="concept.lang">{{ concept.name }}</span>
                            </template>
                        </p>
                        <p v-if="subject.needs_help.length">
                            {{ t('learning.guardian.needsHelp') }}
                            <template v-for="(concept, index) in names(subject.needs_help)" :key="index">
                                <span v-if="index > 0">, </span>
                                <span :lang="concept.lang">{{ concept.name }}</span>
                            </template>
                        </p>
                        <p v-if="subject.refreshers_waiting > 0">
                            {{
                                t('learning.guardian.refreshersWaiting', {
                                    count: formatInteger(subject.refreshers_waiting),
                                })
                            }}
                        </p>
                        <p
                            v-if="
                                !subject.doing_well.length &&
                                !subject.needs_help.length &&
                                subject.refreshers_waiting === 0
                            "
                            class="p-empty"
                        >
                            {{ t('learning.guardian.nothingYet') }}
                        </p>
                    </div>
                </template>
            </template>
        </LoadState>
    </section>
</template>
