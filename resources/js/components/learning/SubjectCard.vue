<script setup lang="ts">
/**
 * One subject of the child's class: its textbook, the lessons finished of
 * the lessons placed, and how many ideas are in each state (icon + text). A
 * subject without placed lessons says that its lessons are still being made,
 * with or without a textbook, and shows no counts until the child has
 * started one of its ideas.
 */
import '@css/panel/learning.css';

import { computed } from 'vue';
import { useI18n } from 'vue-i18n';
import { RouterLink } from 'vue-router';

import type { LearnerSubjectRow, MasteryState } from '@/api/learning';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { localizedName } from '@/utils/institutes';

import ConceptStateBadge from './ConceptStateBadge.vue';

const props = defineProps<{ row: LearnerSubjectRow; instituteId: string }>();

const { t, locale } = useI18n();
const { formatInteger } = useLocaleFormat();

const ORDER: MasteryState[] = ['mastered', 'provisional', 'learning', 'struggling', 'not_started'];
const counts = computed(() => ORDER.filter((state) => props.row.concepts[state] > 0));
const hasLessons = computed(() => props.row.curriculum !== null && props.row.lessons_placed > 0);
/** Without lessons, only ideas the child has already started (for example from an earlier lesson) are counted. */
const shownCounts = computed(() =>
    hasLessons.value ? counts.value : counts.value.filter((state) => state !== 'not_started'),
);
const headingId = computed(() => `learn-subject-${props.row.class_subject_id}`);
</script>

<template>
    <section class="panel-card learn-card learn-subject" :aria-labelledby="headingId">
        <h3 :id="headingId" class="learn-subject__title">
            {{ localizedName(locale, row.subject.name, row.subject.name_en) }}
        </h3>
        <p v-if="row.curriculum" class="learn-card__meta">{{ row.curriculum.textbook_title }}</p>
        <p v-if="hasLessons">
            {{
                t('learning.home.lessonsFinished', {
                    finished: formatInteger(row.lessons_finished),
                    placed: formatInteger(row.lessons_placed),
                })
            }}
        </p>
        <p v-else class="p-note" data-testid="subject-no-lessons">{{ t('learning.home.noTextbook') }}</p>
        <ul v-if="shownCounts.length" class="learn-counts" :aria-label="t('learning.home.conceptCounts')">
            <li v-for="state in shownCounts" :key="state" class="learn-counts__item">
                <ConceptStateBadge :state="state" />
                {{ ' '
                }}<span class="learn-counts__number">{{
                    t('learning.home.conceptCount', { count: formatInteger(row.concepts[state]) })
                }}</span>
            </li>
        </ul>
        <div class="p-actions">
            <RouterLink
                class="btn btn--ghost learn-action"
                :to="{ name: 'student-learn-subject', params: { instituteId, classSubjectId: row.class_subject_id } }"
                >{{ t('learning.home.openSubject') }}</RouterLink
            >
        </div>
    </section>
</template>
