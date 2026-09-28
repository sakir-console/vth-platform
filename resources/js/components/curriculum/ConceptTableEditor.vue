<script setup lang="ts">
/**
 * The version's concepts: an immutable key from the subject's registry, the
 * role, the class level of a foundation concept, names and descriptions.
 * Removing a concept also removes its topic links and prerequisites.
 */
import '@css/panel/studio.css';

import { nextTick, ref } from 'vue';
import { useI18n } from 'vue-i18n';

import type { ConceptRole } from '@/api/contentTypes';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

import { conceptName, type CurriculumDraft, emptyConcept, move, removeConcept } from './draft';
import DraftInput from './DraftInput.vue';

const props = withDefaults(defineProps<{ draft: CurriculumDraft; errors?: Record<string, string> }>(), {
    errors: () => ({}),
});

const ROLES: readonly ConceptRole[] = ['taught', 'foundation'];

const { t, locale } = useI18n();
const { formatInteger } = useLocaleFormat();
const announcement = ref('');
const root = ref<HTMLElement | null>(null);

function label(index: number): string {
    const concept = props.draft.concepts[index];

    return conceptName(concept, locale.value) || t('curriculum.concepts.number', { number: formatInteger(index + 1) });
}

function announce(message: string): void {
    announcement.value = '';
    void nextTick(() => {
        announcement.value = message;
    });
}

function add(): void {
    const concept = emptyConcept();
    props.draft.concepts.push(concept);
    announce(t('curriculum.concepts.added', { position: formatInteger(props.draft.concepts.length) }));
    void nextTick(() => document.querySelector<HTMLElement>(`[data-row="${concept.uid}"] input`)?.focus());
}

function shift(index: number, delta: -1 | 1): void {
    const concept = props.draft.concepts[index];
    const target = move(props.draft.concepts, index, delta);

    if (concept !== undefined && target !== null) {
        // Vue re-inserts the moved row, which drops focus: keep it on the same button, or the other one at an end.
        void nextTick(() => {
            const row = root.value?.querySelector<HTMLElement>(`[data-row="${concept.uid}"]`);
            const own = row?.querySelector<HTMLButtonElement>(`[data-move="${delta}"]`);
            const other = row?.querySelector<HTMLButtonElement>(`[data-move="${-delta}"]`);
            (own && !own.disabled ? own : other)?.focus();
        });
        announce(
            t('curriculum.outline.moved', {
                name: label(target),
                position: formatInteger(target + 1),
                total: formatInteger(props.draft.concepts.length),
            }),
        );
    }
}

function remove(index: number): void {
    const concept = props.draft.concepts[index];

    if (concept !== undefined) {
        const name = label(index);
        removeConcept(props.draft, concept.uid);
        announce(t('curriculum.concepts.removed', { name }));
        void nextTick(() => root.value?.querySelector<HTMLElement>('[data-action="add-concept"]')?.focus());
    }
}

const path = (n: number, rest: string) => `concepts.${n}${rest}`;
</script>

<template>
    <section
        ref="root"
        class="panel-card studio-editor-section"
        aria-labelledby="concepts-title"
        data-testid="concept-editor"
    >
        <h2 id="concepts-title" class="panel-card__title">{{ t('curriculum.concepts.title') }}</h2>
        <p class="panel-card__lede">{{ t('curriculum.concepts.lede') }}</p>
        <p class="sr-only" aria-live="polite" data-testid="concept-announcement">{{ announcement }}</p>
        <p v-if="errors.concepts" class="p-field__error">{{ errors.concepts }}</p>

        <p v-if="draft.concepts.length === 0" class="p-empty">{{ t('curriculum.concepts.empty') }}</p>

        <fieldset v-for="(concept, n) in draft.concepts" :key="concept.uid" class="studio-row" :data-row="concept.uid">
            <legend class="studio-row__legend">
                {{
                    t('curriculum.concepts.legend', {
                        name: label(n),
                        position: formatInteger(n + 1),
                        total: formatInteger(draft.concepts.length),
                    })
                }}
            </legend>
            <div class="studio-grid">
                <DraftInput
                    v-model="concept.key"
                    :label="t('curriculum.concepts.key')"
                    :hint="t('curriculum.concepts.keyHint')"
                    name="concept_key"
                    :maxlength="64"
                    :error="errors[path(n, '.key')]"
                />
                <div class="p-field">
                    <label class="p-field__label" :for="`${concept.uid}-role`">{{
                        t('curriculum.concepts.role')
                    }}</label>
                    <select
                        :id="`${concept.uid}-role`"
                        v-model="concept.role"
                        class="p-field__control"
                        name="concept_role"
                        :aria-describedby="`${concept.uid}-role-error`"
                    >
                        <option v-for="role in ROLES" :key="role" :value="role">
                            {{ t(`curriculum.roles.${role}`) }}
                        </option>
                    </select>
                    <span :id="`${concept.uid}-role-error`" class="p-field__error">{{ errors[path(n, '.role')] }}</span>
                </div>
                <DraftInput
                    v-if="concept.role === 'foundation'"
                    v-model="concept.level_number"
                    :label="t('curriculum.concepts.level')"
                    :hint="t('curriculum.concepts.levelHint')"
                    name="concept_level"
                    numeric
                    :error="errors[path(n, '.level_number')]"
                />
                <DraftInput
                    v-model="concept.name.bn"
                    :label="t('curriculum.concepts.nameBn')"
                    name="concept_name_bn"
                    :maxlength="120"
                    :error="errors[path(n, '.name.bn')]"
                />
                <DraftInput
                    v-model="concept.name.en"
                    :label="t('curriculum.concepts.nameEn')"
                    name="concept_name_en"
                    lang="en"
                    optional
                    :maxlength="120"
                    :error="errors[path(n, '.name.en')]"
                />
                <DraftInput
                    v-model="concept.description.bn"
                    :label="t('curriculum.concepts.descriptionBn')"
                    name="concept_description_bn"
                    optional
                    multiline
                    :maxlength="500"
                    :error="errors[path(n, '.description.bn')]"
                />
                <DraftInput
                    v-model="concept.description.en"
                    :label="t('curriculum.concepts.descriptionEn')"
                    name="concept_description_en"
                    lang="en"
                    optional
                    multiline
                    :maxlength="500"
                    :error="errors[path(n, '.description.en')]"
                />
            </div>
            <div class="p-actions">
                <button
                    type="button"
                    class="btn btn--ghost btn--sm"
                    :disabled="n === 0"
                    data-move="-1"
                    :aria-label="t('curriculum.outline.moveUpNamed', { name: label(n) })"
                    @click="shift(n, -1)"
                >
                    {{ t('curriculum.outline.moveUp') }}
                </button>
                <button
                    type="button"
                    class="btn btn--ghost btn--sm"
                    :disabled="n === draft.concepts.length - 1"
                    data-move="1"
                    :aria-label="t('curriculum.outline.moveDownNamed', { name: label(n) })"
                    @click="shift(n, 1)"
                >
                    {{ t('curriculum.outline.moveDown') }}
                </button>
                <button
                    type="button"
                    class="btn btn--ghost btn--sm"
                    :aria-label="t('curriculum.outline.removeNamed', { name: label(n) })"
                    @click="remove(n)"
                >
                    {{ t('curriculum.outline.remove') }}
                </button>
            </div>
        </fieldset>

        <div class="p-actions">
            <button type="button" class="btn btn--ghost btn--sm" data-action="add-concept" @click="add">
                {{ t('curriculum.concepts.add') }}
            </button>
        </div>
    </section>
</template>
