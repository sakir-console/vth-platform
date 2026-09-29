<script setup lang="ts">
/**
 * The ideas of a subject with their state, the next refresher and, for an
 * earlier-class idea, the class it comes from. Concept names are curriculum
 * text and carry their language.
 */
import '@css/panel/learning.css';

import { useI18n } from 'vue-i18n';

import type { ConceptProgress } from '@/api/learning';
import { useDateFormat } from '@/composables/useDateFormat';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { localDateInstant, relativeDay } from '@/utils/learning';

import ConceptStateBadge from './ConceptStateBadge.vue';

defineProps<{ concepts: ConceptProgress[]; today: string }>();

const { t, te } = useI18n();
const { formatDate } = useDateFormat();
const { formatInteger } = useLocaleFormat();

function due(date: string, today: string): string {
    const day = relativeDay(date, today);

    return day === 'other' ? formatDate(localDateInstant(date)) : t(`learning.progress.days.${day}`);
}

function level(value: number): string {
    const key = `learning.progress.ordinals.n${value}`;

    return te(key) ? t(key) : formatInteger(value);
}
</script>

<template>
    <ul v-if="concepts.length" class="learn-concepts">
        <li v-for="item in concepts" :key="item.concept.learning_concept_id" class="learn-concept">
            <span class="learn-concept__name" :lang="item.concept.lang">{{
                item.concept.name || item.concept.key
            }}</span>
            {{ ' ' }}<ConceptStateBadge :state="item.state" /> {{ ' '
            }}<span v-if="item.review_due_on" class="learn-concept__meta">{{
                t('learning.progress.refresher', { date: due(item.review_due_on, today) })
            }}</span>
            {{ ' '
            }}<span
                v-if="item.concept.role === 'foundation' && item.concept.level_number !== null"
                class="learn-concept__meta"
                >{{ t('learning.progress.foundationLevel', { level: level(item.concept.level_number) }) }}</span
            >
        </li>
    </ul>
    <p v-else class="p-empty">{{ t('learning.progress.noConcepts') }}</p>
</template>
