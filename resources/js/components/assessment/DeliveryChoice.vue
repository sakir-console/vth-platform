<script setup lang="ts">
/** "ফোনে" or "ছাপানো কাগজে" as two large radio cards, each with a one-line explanation. */
import '@css/panel/assessments.css';

import { useId } from 'vue';
import { useI18n } from 'vue-i18n';

import type { AssessmentDelivery } from '@/api/assessments';

withDefaults(defineProps<{ legend: string; disabled?: boolean }>(), { disabled: false });

const delivery = defineModel<AssessmentDelivery>({ required: true });

const { t } = useI18n();
const name = useId();
const DELIVERIES: AssessmentDelivery[] = ['in_app', 'paper'];
</script>

<template>
    <fieldset class="delivery-cards" :disabled="disabled" data-testid="delivery-choice">
        <legend>{{ legend }}</legend>
        <label v-for="option in DELIVERIES" :key="option" class="delivery-card">
            <input v-model="delivery" type="radio" :name="name" :value="option" :data-testid="`delivery-${option}`" />
            <span class="delivery-card__title">{{ t(`assessments.delivery.${option}`) }}</span>
            <span class="delivery-card__hint">{{ t(`assessments.deliveryHint.${option}`) }}</span>
        </label>
    </fieldset>
</template>
