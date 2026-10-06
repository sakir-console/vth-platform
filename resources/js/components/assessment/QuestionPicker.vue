<script setup lang="ts">
/**
 * The teacher's question bank inside the check builder (T4, §9.3): filters by
 * topic, concept, mistake, type and "শুধু কাগজে দেওয়া যায় এমন", one page at
 * a time, each question with "যোগ করুন". Questions whose lineage is already
 * in the check are marked as added. Nothing is kept outside the mounted page.
 */
import '@css/panel/assessments.css';

import { computed, onMounted, reactive, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';

import type { AssessmentDelivery, BankQuery, BankQuestion } from '@/api/assessments';
import type { CheckQuestionType } from '@/api/learning';
import LoadState from '@/components/panel/LoadState.vue';
import PaginationNav from '@/components/panel/PaginationNav.vue';
import { useAssessmentsApi } from '@/composables/useAssessmentsApi';
import { useLoader } from '@/composables/useLoader';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

import BankQuestionCard from './BankQuestionCard.vue';

const props = withDefaults(
    defineProps<{
        instituteId: string;
        assignmentId: string;
        delivery: AssessmentDelivery;
        /** Lineages already in the check. */
        chosen: string[];
        /** The check holds the maximum number of items. */
        full?: boolean;
        max?: number;
    }>(),
    { full: false, max: 20 },
);

const emit = defineEmits<{ add: [question: BankQuestion] }>();

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();
const api = useAssessmentsApi();
const headingId = useId();

const TYPES: CheckQuestionType[] = ['choice', 'blank', 'number', 'order', 'match'];

const filters = reactive({
    topic: '',
    concept: '',
    mistake: '',
    type: '' as CheckQuestionType | '',
    paperOnly: props.delivery === 'paper',
});
const page = ref(1);

const query = computed<BankQuery>(() => ({
    ...(filters.topic ? { topic_lineage_id: filters.topic } : {}),
    ...(filters.concept ? { learning_concept_id: filters.concept } : {}),
    ...(filters.mistake ? { learning_misconception_id: filters.mistake } : {}),
    ...(filters.type ? { type: filters.type } : {}),
    ...(filters.paperOnly ? { paper_only: true } : {}),
    page: page.value,
}));

const { data, loading, error, run } = useLoader((signal) =>
    api.bank(props.instituteId, props.assignmentId, query.value, signal),
);

const chosenSet = computed(() => new Set(props.chosen));

// A paper check can only hold choice, blank and number questions: switching to paper narrows the bank.
watch(
    () => props.delivery,
    (delivery) => {
        if (delivery === 'paper') {
            filters.paperOnly = true;
        }
    },
);

watch(
    () => [filters.topic, filters.concept, filters.mistake, filters.type, filters.paperOnly],
    () => {
        if (page.value !== 1) {
            page.value = 1;

            return;
        }

        void run();
    },
);
watch(page, () => void run());

function addable(question: BankQuestion): boolean {
    return !(props.delivery === 'paper' && !question.markable_on_paper);
}

onMounted(run);
</script>

<template>
    <section class="check-section" :aria-labelledby="headingId" data-testid="question-picker">
        <h2 :id="headingId" class="check-section__title">{{ t('assessments.builder.bank') }}</h2>
        <fieldset class="p-filters bank-filters" :disabled="!data?.curriculum_available && data !== null">
            <legend class="sr-only">{{ t('assessments.builder.filters') }}</legend>
            <label class="p-field">
                <span class="p-field__label">{{ t('assessments.builder.filterTopic') }}</span>
                <select v-model="filters.topic" class="p-field__control" name="topic_lineage_id">
                    <option value="">{{ t('assessments.builder.filterAll') }}</option>
                    <option
                        v-for="topic in data?.filters.topics ?? []"
                        :key="topic.lineage_id"
                        :value="topic.lineage_id"
                    >
                        {{ topic.title }}
                    </option>
                </select>
            </label>
            <label class="p-field">
                <span class="p-field__label">{{ t('assessments.builder.filterConcept') }}</span>
                <select v-model="filters.concept" class="p-field__control" name="learning_concept_id">
                    <option value="">{{ t('assessments.builder.filterAll') }}</option>
                    <option
                        v-for="concept in data?.filters.concepts ?? []"
                        :key="concept.learning_concept_id"
                        :value="concept.learning_concept_id"
                    >
                        {{ concept.name }}
                    </option>
                </select>
            </label>
            <label class="p-field">
                <span class="p-field__label">{{ t('assessments.builder.filterMistake') }}</span>
                <select v-model="filters.mistake" class="p-field__control" name="learning_misconception_id">
                    <option value="">{{ t('assessments.builder.filterAll') }}</option>
                    <option
                        v-for="mistake in data?.filters.misconceptions ?? []"
                        :key="mistake.learning_misconception_id"
                        :value="mistake.learning_misconception_id"
                    >
                        {{ mistake.title }}
                    </option>
                </select>
            </label>
            <label class="p-field">
                <span class="p-field__label">{{ t('assessments.builder.filterType') }}</span>
                <select v-model="filters.type" class="p-field__control" name="type">
                    <option value="">{{ t('assessments.builder.filterAll') }}</option>
                    <option v-for="type in TYPES" :key="type" :value="type">
                        {{ t(`assessments.types.${type}`) }}
                    </option>
                </select>
            </label>
            <label class="p-check">
                <input v-model="filters.paperOnly" type="checkbox" name="paper_only" data-testid="paper-only" />
                <span>{{ t('assessments.builder.paperOnly') }}</span>
            </label>
        </fieldset>

        <p v-if="full" class="bank-card__note" role="status">
            {{ t('assessments.builder.full', { max: formatInteger(max) }) }}
        </p>

        <LoadState :loading="loading" :error="error" @retry="run">
            <template v-if="data">
                <p v-if="!data.curriculum_available" class="p-empty">{{ t('assessments.builder.noCurriculum') }}</p>
                <p v-else-if="data.data.length === 0" class="p-empty">{{ t('assessments.builder.bankEmpty') }}</p>
                <template v-else>
                    <ul class="bank-list">
                        <li v-for="question in data.data" :key="question.question_id">
                            <BankQuestionCard
                                :question="question"
                                addable
                                :added="chosenSet.has(question.lineage_id)"
                                :disabled="full || !addable(question)"
                                @add="emit('add', question)"
                            />
                        </li>
                    </ul>
                    <PaginationNav v-if="data.meta.last_page > 1" :meta="data.meta" @page="page = $event" />
                </template>
            </template>
        </LoadState>
    </section>
</template>
