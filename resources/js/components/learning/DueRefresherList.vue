<script setup lang="ts">
/**
 * Refreshers due today (§6.7): each button starts or resumes the review run
 * of its idea (L5) and opens it.
 */
import '@css/panel/learning.css';

import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';

import type { DueRefresher } from '@/api/learning';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useLearningApi } from '@/composables/useLearningApi';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { localizedName } from '@/utils/institutes';

import { useLearnerWrite } from './useLearnerWrite';

const props = withDefaults(defineProps<{ refreshers: DueRefresher[]; total?: number; instituteId: string }>(), {
    total: 0,
});

const { t, locale } = useI18n();
const { formatInteger } = useLocaleFormat();
const router = useRouter();
const api = useLearningApi();
const { pending, error, note, write } = useLearnerWrite();

async function start(refresher: DueRefresher): Promise<void> {
    const outcome = await write(`review:${refresher.concept.learning_concept_id}`, (request_key) =>
        api.startReview(props.instituteId, refresher.class_subject_id, {
            request_key,
            learning_concept_id: refresher.concept.learning_concept_id,
        }),
    );

    if (outcome?.ok) {
        await router.push({
            name: 'student-learn-run',
            params: { instituteId: props.instituteId, runId: outcome.value.id },
        });
    }
}
</script>

<template>
    <section v-if="refreshers.length" class="panel-card learn-card" aria-labelledby="learn-refreshers">
        <h2 id="learn-refreshers" class="panel-card__title">{{ t('learning.home.refreshersHeading') }}</h2>
        <PanelAlert v-if="error" :message="error" />
        <p v-if="note" class="p-note" role="status">{{ note }}</p>
        <ul class="learn-list">
            <li
                v-for="refresher in refreshers"
                :key="`${refresher.class_subject_id}-${refresher.concept.learning_concept_id}`"
                class="learn-list__item"
            >
                <p>
                    <span class="learn-card__lead" :lang="refresher.concept.lang">{{
                        refresher.concept.name || refresher.concept.key
                    }}</span>
                    {{ ' '
                    }}<span class="learn-card__meta">
                        · {{ localizedName(locale, refresher.subject.name, refresher.subject.name_en) }}</span
                    >
                </p>
                <button
                    type="button"
                    class="btn btn--brand learn-action"
                    :disabled="pending"
                    :aria-disabled="pending ? 'true' : undefined"
                    @click="start(refresher)"
                >
                    {{ t('learning.home.startRefresher', { minutes: formatInteger(refresher.estimated_minutes) }) }}
                </button>
            </li>
        </ul>
        <p v-if="total > refreshers.length" class="p-note">
            {{ t('learning.home.moreRefreshers', { count: formatInteger(total - refreshers.length) }) }}
        </p>
    </section>
</template>
