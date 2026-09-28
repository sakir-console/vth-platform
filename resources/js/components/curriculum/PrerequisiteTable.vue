<script setup lang="ts">
/**
 * The prerequisite graph as a plain table of edges: "concept needs concept".
 * The server refuses a cycle; the refused cycle is shown with concept names.
 */
import '@css/panel/studio.css';

import { computed, nextTick, ref } from 'vue';
import { useI18n } from 'vue-i18n';

import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

import { conceptName, type CurriculumDraft, uid } from './draft';

const props = withDefaults(
    defineProps<{ draft: CurriculumDraft; errors?: Record<string, string>; cycle?: string[] | null }>(),
    { errors: () => ({}), cycle: null },
);

const { t, locale } = useI18n();
const { formatInteger } = useLocaleFormat();
const announcement = ref('');

function nameOfUid(conceptUid: string): string {
    return conceptName(
        props.draft.concepts.find((concept) => concept.uid === conceptUid),
        locale.value,
    );
}

/** The refused cycle (concept keys, the first repeated at the end) as concept names. */
const cycleText = computed(() =>
    (props.cycle ?? [])
        .map(
            (key) =>
                conceptName(
                    props.draft.concepts.find((concept) => concept.key.trim() === key),
                    locale.value,
                ) || key,
        )
        .join(' → '),
);

function add(): void {
    const [first, second] = props.draft.concepts;
    props.draft.prerequisites.push({
        uid: uid(),
        concept: first?.uid ?? '',
        requires: second?.uid ?? first?.uid ?? '',
    });
    announcement.value = '';
    void nextTick(() => {
        announcement.value = t('curriculum.prerequisites.added', {
            position: formatInteger(props.draft.prerequisites.length),
        });
    });
}

function remove(index: number): void {
    props.draft.prerequisites.splice(index, 1);
    announcement.value = '';
    void nextTick(() => {
        announcement.value = t('curriculum.prerequisites.removed', { position: formatInteger(index + 1) });
    });
}

const path = (n: number, field: string) => `prerequisites.${n}.${field}`;
</script>

<template>
    <section
        class="panel-card studio-editor-section"
        aria-labelledby="prerequisites-title"
        data-testid="prerequisite-table"
    >
        <h2 id="prerequisites-title" class="panel-card__title">{{ t('curriculum.prerequisites.title') }}</h2>
        <p class="panel-card__lede">{{ t('curriculum.prerequisites.lede') }}</p>
        <p class="sr-only" aria-live="polite">{{ announcement }}</p>

        <PanelAlert
            v-if="cycle && cycle.length"
            :title="t('curriculum.prerequisites.cycleTitle')"
            :message="t('curriculum.prerequisites.cycle', { path: cycleText })"
            data-testid="prerequisite-cycle"
        />
        <p v-if="errors.prerequisites" class="p-field__error">{{ errors.prerequisites }}</p>

        <p v-if="draft.concepts.length < 2" class="p-note">{{ t('curriculum.prerequisites.needTwo') }}</p>
        <p v-else-if="draft.prerequisites.length === 0" class="p-empty">{{ t('curriculum.prerequisites.empty') }}</p>

        <div v-if="draft.prerequisites.length" class="data-table-wrap">
            <table class="data-table studio-edges-table">
                <caption class="sr-only">
                    {{
                        t('curriculum.prerequisites.title')
                    }}
                </caption>
                <thead>
                    <tr>
                        <th scope="col">{{ t('curriculum.prerequisites.concept') }}</th>
                        <th scope="col">{{ t('curriculum.prerequisites.requires') }}</th>
                        <th scope="col">{{ t('curriculum.prerequisites.actions') }}</th>
                    </tr>
                </thead>
                <tbody>
                    <tr v-for="(edge, n) in draft.prerequisites" :key="edge.uid">
                        <td>
                            <span class="studio-edges-table__label" aria-hidden="true">{{
                                t('curriculum.prerequisites.concept')
                            }}</span>
                            <select
                                v-model="edge.concept"
                                class="p-field__control"
                                name="prerequisite_concept"
                                :aria-label="
                                    t('curriculum.prerequisites.conceptOf', { position: formatInteger(n + 1) })
                                "
                                :aria-describedby="`${edge.uid}-concept-error`"
                                :aria-invalid="errors[path(n, 'concept')] ? 'true' : undefined"
                            >
                                <option v-for="concept in draft.concepts" :key="concept.uid" :value="concept.uid">
                                    {{ conceptName(concept, locale) }}
                                </option>
                            </select>
                            <span :id="`${edge.uid}-concept-error`" class="p-field__error">{{
                                errors[path(n, 'concept')]
                            }}</span>
                        </td>
                        <td>
                            <span class="studio-edges-table__label" aria-hidden="true">{{
                                t('curriculum.prerequisites.requires')
                            }}</span>
                            <select
                                v-model="edge.requires"
                                class="p-field__control"
                                name="prerequisite_requires"
                                :aria-label="
                                    t('curriculum.prerequisites.requiresOf', { position: formatInteger(n + 1) })
                                "
                                :aria-describedby="`${edge.uid}-requires-error`"
                                :aria-invalid="errors[path(n, 'requires')] ? 'true' : undefined"
                            >
                                <option v-for="concept in draft.concepts" :key="concept.uid" :value="concept.uid">
                                    {{ conceptName(concept, locale) }}
                                </option>
                            </select>
                            <span :id="`${edge.uid}-requires-error`" class="p-field__error">{{
                                errors[path(n, 'requires')]
                            }}</span>
                        </td>
                        <td>
                            <button
                                type="button"
                                class="btn btn--ghost btn--sm"
                                :aria-label="
                                    t('curriculum.prerequisites.removeNamed', {
                                        concept: nameOfUid(edge.concept),
                                        requires: nameOfUid(edge.requires),
                                    })
                                "
                                @click="remove(n)"
                            >
                                {{ t('curriculum.outline.remove') }}
                            </button>
                        </td>
                    </tr>
                </tbody>
            </table>
        </div>

        <div class="p-actions">
            <button type="button" class="btn btn--ghost btn--sm" :disabled="draft.concepts.length < 2" @click="add">
                {{ t('curriculum.prerequisites.add') }}
            </button>
        </div>
    </section>
</template>
