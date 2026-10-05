<script setup lang="ts">
/**
 * One subject of the student's class (L2): the textbook page search kept in
 * the address, the subject's refreshers and walk or offers, the mistakes that
 * keep coming back with their practice (Phase 5), and the
 * curriculum tree whose lessons open the lesson launcher, each with the
 * child's own status.
 */
import '@css/panel/learning.css';
import '@css/panel/lesson.css';

import { computed, onMounted, watch } from 'vue';
import { useI18n } from 'vue-i18n';
import { type RouteLocationRaw, RouterLink, useRoute, useRouter } from 'vue-router';

import DueRefresherList from '@/components/learning/DueRefresherList.vue';
import FoundationOfferCard from '@/components/learning/FoundationOfferCard.vue';
import MistakeList from '@/components/learning/MistakeList.vue';
import WalkCard from '@/components/learning/WalkCard.vue';
import CurriculumTree from '@/components/library/CurriculumTree.vue';
import PageSearch from '@/components/library/PageSearch.vue';
import LoadState from '@/components/panel/LoadState.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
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
const router = useRouter();
const api = useLearningApi();

const instituteId = computed(() => String(route.params.instituteId));
const classSubjectId = computed(() => String(route.params.classSubjectId));
const nav = useLearnerNav(instituteId);

/** The searched page from the address; anything that is not a page number 1–999 is ignored. */
const textbookPage = computed<number | null>(() => {
    const value = route.query.textbook_page;
    const page = typeof value === 'string' && /^\d{1,3}$/.test(value) ? Number(value) : 0;

    return page >= 1 && page <= 999 ? page : null;
});

const scope = useRouteScope('instituteId', 'classSubjectId');
const { data, loading, error, run } = useLoader(
    (signal) => api.subject(instituteId.value, classSubjectId.value, textbookPage.value, signal),
    { scope },
);

const title = computed(() => {
    if (data.value === null) {
        return t('learning.subject.loading');
    }

    const { subject, level } = data.value.class_subject;

    return t('learning.subject.title', {
        subject: localizedName(locale.value, subject.name, subject.name_en),
        class: localizedName(locale.value, level.name, level.name_en),
    });
});

function linkFor(contentId: string): RouteLocationRaw {
    return {
        name: 'student-learn-lesson',
        params: { instituteId: instituteId.value, classSubjectId: classSubjectId.value, contentId },
    };
}

function statusFor(contentId: string): string | null {
    const status = data.value?.lesson_progress[contentId];

    return status === undefined ? null : t(`learning.subject.status.${status}`);
}

function search(page: number | null): void {
    const query = { ...route.query };

    if (page === null) {
        delete query.textbook_page;
    } else {
        query.textbook_page = String(page);
    }

    void router.replace({ query });
}

const nothingOnPage = computed(
    () =>
        textbookPage.value !== null &&
        data.value?.curriculum !== null &&
        data.value?.curriculum !== undefined &&
        data.value.curriculum.chapters.length === 0,
);

// A new search reloads the same subject; a page that is being left never loads.
watch(textbookPage, (next, previous) => {
    if (next !== previous && scope() !== null) {
        void run();
    }
});
onMounted(run);
</script>

<template>
    <PanelLayout :title="title" :nav="nav" :nav-label="t('learning.nav.label')">
        <template #back>
            <RouterLink class="panel-back" :to="{ name: 'student-learn', params: { instituteId } }">{{
                t('learning.home.back')
            }}</RouterLink>
        </template>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="data">
                <DueRefresherList :refreshers="data.refreshers_due" :institute-id="instituteId" />
                <WalkCard v-if="data.remediation" :walk="data.remediation" :institute-id="instituteId" />
                <template v-else>
                    <FoundationOfferCard
                        v-for="offer in data.foundation_offers"
                        :key="offer.concept.learning_concept_id"
                        :institute-id="instituteId"
                        :class-subject-id="offer.class_subject_id"
                        :concept="offer.concept"
                    />
                </template>

                <MistakeList :mistakes="data.mistakes" :institute-id="instituteId" />

                <PanelAlert v-if="data.curriculum === null" tone="info" :message="t('learning.subject.noCurriculum')" />
                <template v-else>
                    <p class="p-note">
                        <span :lang="data.curriculum.locale">{{ data.curriculum.textbook_title }}</span>
                    </p>
                    <PageSearch :model-value="textbookPage" @search="search" />
                    <PanelAlert
                        v-if="nothingOnPage && textbookPage !== null"
                        tone="info"
                        :message="t('lessons.search.none', { page: formatInteger(textbookPage) })"
                    />
                    <p v-else-if="textbookPage !== null" class="p-note" role="status">
                        {{ t('lessons.search.showing', { page: formatInteger(textbookPage) }) }}
                    </p>
                    <CurriculumTree :curriculum="data.curriculum" :link-for="linkFor" :status-for="statusFor" />
                </template>
            </template>
        </LoadState>
    </PanelLayout>
</template>
