<script setup lang="ts">
/**
 * The student's learning home (L1): their own stars and days in a row, the
 * lesson to carry on, walks and offers to go back a step, today's refreshers
 * and one card per subject of this year's class. Without a current class it
 * suggests asking the teacher; the stars stay the child's own.
 */
import '@css/panel/learning.css';

import { computed, onMounted } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink, useRoute } from 'vue-router';

import ContinueCard from '@/components/learning/ContinueCard.vue';
import DueRefresherList from '@/components/learning/DueRefresherList.vue';
import FoundationOfferCard from '@/components/learning/FoundationOfferCard.vue';
import RewardSummary from '@/components/learning/RewardSummary.vue';
import SubjectCard from '@/components/learning/SubjectCard.vue';
import WalkCard from '@/components/learning/WalkCard.vue';
import LoadState from '@/components/panel/LoadState.vue';
import { useLearnerNav } from '@/composables/useLearnerNav';
import { useLearningApi } from '@/composables/useLearningApi';
import { useLoader } from '@/composables/useLoader';
import { useRouteScope } from '@/composables/useRouteScope';
import PanelLayout from '@/layouts/PanelLayout.vue';
import { localizedName } from '@/utils/institutes';

const { t, locale } = useI18n();
const route = useRoute();
const api = useLearningApi();

const instituteId = computed(() => String(route.params.instituteId));
const nav = useLearnerNav(instituteId);

const {
    data: home,
    loading,
    error,
    run,
} = useLoader((signal) => api.home(instituteId.value, signal), {
    scope: useRouteScope('instituteId'),
});

const className = computed(() => {
    const level = home.value?.current_class?.level;

    return level ? localizedName(locale.value, level.name, level.name_en) : '';
});

onMounted(run);
</script>

<template>
    <PanelLayout
        :title="t('learning.home.title')"
        :lede="t('learning.home.greeting')"
        :nav="nav"
        :nav-label="t('learning.nav.label')"
    >
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'student-workspace', params: { instituteId } }">{{
                t('learning.home.backToMyPage')
            }}</RouterLink>
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="home">
                <RewardSummary :rewards="home.rewards" :institute-id="instituteId" />

                <section
                    v-if="home.current_class === null"
                    class="panel-card learn-card"
                    aria-labelledby="learn-no-class"
                >
                    <h2 id="learn-no-class" class="panel-card__title">{{ t('learning.home.noClassTitle') }}</h2>
                    <p>{{ t('learning.home.noClass') }}</p>
                </section>

                <template v-else>
                    <p class="p-note">
                        {{
                            t('learning.home.classLine', {
                                class: className,
                                section: home.current_class.section.name,
                                session: home.current_class.session.name,
                            })
                        }}
                    </p>

                    <ContinueCard v-if="home.continue_run" :run="home.continue_run" :institute-id="instituteId" />

                    <WalkCard
                        v-for="walk in home.remediations"
                        :key="walk.id"
                        :walk="walk"
                        :institute-id="instituteId"
                    />
                    <FoundationOfferCard
                        v-for="offer in home.foundation_offers"
                        :key="`${offer.class_subject_id}-${offer.concept.learning_concept_id}`"
                        :institute-id="instituteId"
                        :class-subject-id="offer.class_subject_id"
                        :concept="offer.concept"
                    />

                    <DueRefresherList
                        :refreshers="home.refreshers_due"
                        :total="home.refreshers_due_total"
                        :institute-id="instituteId"
                    />

                    <section class="learn-subjects" aria-labelledby="learn-subjects">
                        <h2 id="learn-subjects" class="learn-section-title">
                            {{ t('learning.home.subjectsHeading') }}
                        </h2>
                        <p v-if="home.subjects.length === 0" class="p-empty">{{ t('learning.home.noSubjects') }}</p>
                        <div v-else class="learn-grid">
                            <SubjectCard
                                v-for="row in home.subjects"
                                :key="row.class_subject_id"
                                :row="row"
                                :institute-id="instituteId"
                            />
                        </div>
                    </section>

                    <div class="p-actions">
                        <RouterLink
                            class="btn btn--ghost learn-action"
                            :to="{ name: 'student-learn-progress', params: { instituteId } }"
                            >{{ t('learning.home.toProgress') }}</RouterLink
                        >
                    </div>
                </template>
            </template>
        </LoadState>
    </PanelLayout>
</template>
