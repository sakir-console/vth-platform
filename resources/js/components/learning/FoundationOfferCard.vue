<script setup lang="ts">
/**
 * An offer to go back to an earlier step first (D-164): starting it (L11)
 * opens the walk page. The concept name is curriculum text with its language.
 */
import '@css/panel/learning.css';

import { useI18n } from 'vue-i18n';
import { useRouter } from 'vue-router';

import type { ConceptRef } from '@/api/learning';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useLearningApi } from '@/composables/useLearningApi';

import { useLearnerWrite } from './useLearnerWrite';

const props = withDefaults(
    defineProps<{ instituteId: string; classSubjectId: string; concept: ConceptRef; plain?: boolean }>(),
    { plain: false },
);

const { t } = useI18n();
const router = useRouter();
const api = useLearningApi();
const { pending, error, note, write } = useLearnerWrite();

async function start(): Promise<void> {
    const outcome = await write(`walk:${props.concept.learning_concept_id}`, (request_key) =>
        api.startRemediation(props.instituteId, props.classSubjectId, {
            request_key,
            learning_concept_id: props.concept.learning_concept_id,
        }),
    );

    if (outcome?.ok) {
        await router.push({
            name: 'student-learn-remediation',
            params: { instituteId: props.instituteId, remediationId: outcome.value.id },
        });
    }
}
</script>

<template>
    <div class="learn-offer" :class="{ 'panel-card learn-card': !plain }" data-testid="foundation-offer">
        <i18n-t keypath="learning.next.foundationOffer" tag="p" class="learn-offer__text" scope="global">
            <template #concept>
                <span :lang="concept.lang">{{ concept.name || concept.key }}</span>
            </template>
        </i18n-t>
        <PanelAlert v-if="error" :message="error" />
        <p v-if="note" class="p-note" role="status">{{ note }}</p>
        <div class="p-actions">
            <button
                type="button"
                class="btn btn--brand learn-action"
                :disabled="pending"
                :aria-disabled="pending ? 'true' : undefined"
                @click="start"
            >
                {{ t('learning.next.startFoundation') }}
            </button>
        </div>
    </div>
</template>
