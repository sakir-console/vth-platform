<script setup lang="ts">
/**
 * The student's own progress (L3): per subject, the lessons finished of
 * those placed and each idea's state, next refresher and, for an earlier
 * class's idea, where it comes from. Never a score, a percentage or a rank.
 */
import '@css/panel/learning.css';

import { computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';

import type { MasteryState } from '@/api/learning';
import ConceptProgressList from '@/components/learning/ConceptProgressList.vue';
import ConceptStateBadge from '@/components/learning/ConceptStateBadge.vue';
import LoadState from '@/components/panel/LoadState.vue';
import { useLearnerNav } from '@/composables/useLearnerNav';
import { useLearningApi } from '@/composables/useLearningApi';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { localizedName } from '@/utils/institutes';

const { t, locale } = useI18n();
const { formatInteger } = useLocaleFormat();
const route = useRoute();
const api = useLearningApi();

const instituteId = computed(() => String(route.params.instituteId));
const nav = useLearnerNav(instituteId);

const { data, loading, error, run } = useLoader((signal) => api.progress(instituteId.value, signal), {
    scope: useRouteScope('instituteId'),
});

const STATES: MasteryState[] = ['not_started', 'learning', 'struggling', 'provisional', 'mastered'];

onMounted(run);
</script>

<template>
    <PanelLayout
        :title="t('learning.progress.title')"
        :lede="t('learning.progress.lede')"
        :nav="nav"
        :nav-label="t('learning.nav.label')"
    >
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'student-learn', params: { instituteId } }">{{
                t('learning.home.back')
            }}</RouterLink>
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="data">
                <section
                    v-if="data.current_class === null"
                    class="panel-card learn-card"
                    aria-labelledby="progress-none"
                >
                    <h2 id="progress-none" class="panel-card__title">{{ t('learning.home.noClassTitle') }}</h2>
                    <p>{{ t('learning.home.noClass') }}</p>
                </section>
                <p v-else-if="data.subjects.length === 0" class="p-empty">{{ t('learning.home.noSubjects') }}</p>
                <section
                    v-for="subject in data.subjects"
                    :key="subject.class_subject_id"
                    class="panel-card learn-card"
                    :aria-labelledby="`progress-${subject.class_subject_id}`"
                    data-testid="progress-subject"
                >
                    <h2 :id="`progress-${subject.class_subject_id}`" class="panel-card__title">
                        {{ localizedName(locale, subject.subject.name, subject.subject.name_en) }}
                    </h2>
                    <p v-if="subject.lessons.placed > 0">
                        {{
                            t('learning.home.lessonsFinished', {
                                finished: formatInteger(subject.lessons.finished),
                                placed: formatInteger(subject.lessons.placed),
                            })
                        }}
                    </p>
                    <!-- As on the learn home: a subject without placed lessons says so instead of "0 of 0". -->
                    <p v-else class="p-note" data-testid="subject-no-lessons">{{ t('learning.home.noTextbook') }}</p>
                    <ConceptProgressList :concepts="subject.concepts" :today="data.today" />
                    <div class="p-actions">
                        <RouterLink
                            class="btn btn--ghost learn-action"
                            :to="{
                                name: 'student-learn-subject',
                                params: { instituteId, classSubjectId: subject.class_subject_id },
                            }"
                            >{{ t('learning.home.openSubject') }}</RouterLink
                        >
                    </div>
                </section>

                <section class="panel-card learn-card" aria-labelledby="progress-legend">
                    <h2 id="progress-legend" class="panel-card__title">{{ t('learning.progress.legend') }}</h2>
                    <ul class="learn-list">
                        <li v-for="state in STATES" :key="state" class="learn-legend">
                            <ConceptStateBadge :state="state" />
                            <span class="learn-card__meta">{{ t(`learning.stateHelp.${state}`) }}</span>
                        </li>
                    </ul>
                </section>
            </template>
        </LoadState>
    </PanelLayout>
</template>
