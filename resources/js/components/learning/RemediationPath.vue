<script setup lang="ts">
/**
 * The way back through earlier steps (§10.4): "first {earliest}, then … then
 * {root}". The walk's path is root first and deepest last, so it is read in
 * reverse. Concept names are curriculum text with their language.
 */
import '@css/panel/learning.css';

import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

import type { ConceptRef } from '@/api/learning';

const props = defineProps<{ path: ConceptRef[]; current?: string | null }>();

const { t } = useI18n();

const steps = computed(() => [...props.path].reverse());
</script>

<template>
    <ol class="remediation-path" data-testid="remediation-path" :aria-label="t('learning.remediation.path')">
        <li
            v-for="(concept, index) in steps"
            :key="concept.learning_concept_id"
            class="remediation-path__step"
            :class="{ 'is-current': concept.learning_concept_id === current }"
            :aria-current="concept.learning_concept_id === current ? 'step' : undefined"
        >
            <span class="remediation-path__marker" aria-hidden="true">
                <svg viewBox="0 0 24 24" focusable="false">
                    <circle v-if="concept.learning_concept_id === current" cx="12" cy="12" r="7" />
                    <circle v-else cx="12" cy="12" r="6" fill="none" stroke="currentColor" stroke-width="2" />
                </svg>
            </span>
            <span class="remediation-path__word">{{
                index === 0 ? t('learning.remediation.pathFirst') : t('learning.remediation.pathThen')
            }}</span>
            {{ ' '
            }}<span class="remediation-path__concept" :lang="concept.lang">{{ concept.name || concept.key }}</span>
        </li>
    </ol>
</template>
