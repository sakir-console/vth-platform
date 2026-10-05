<script setup lang="ts">
/**
 * The version's misconception catalogue (Phase 5, D-201): per row a key, the
 * concept it belongs to, and four texts in Bangla and English — the staff
 * title, the child-facing name (worded as a skill to practise, never a
 * label for the child), the teacher's tip and the guardian's tip — each with
 * a length counter. Rows are moved and removed with buttons, every change
 * is announced, and the list order is the position the API stores.
 */
import '@css/panel/studio.css';

import { computed, nextTick, ref } from 'vue';
import { useI18n } from 'vue-i18n';

import { useLocaleFormat } from '@/composables/useLocaleFormat';

import {
    conceptName,
    type CurriculumDraft,
    type DraftMisconception,
    emptyMisconception,
    MISCONCEPTION_LIMITS,
    MISCONCEPTION_TEXTS,
    type MisconceptionText,
    move,
} from './draft';
import DraftInput from './DraftInput.vue';

const props = withDefaults(defineProps<{ draft: CurriculumDraft; errors?: Record<string, string> }>(), {
    errors: () => ({}),
});

const TEXTS = Object.keys(MISCONCEPTION_TEXTS) as MisconceptionText[];

const { t, locale } = useI18n();
const { formatInteger } = useLocaleFormat();
const announcement = ref('');
const root = ref<HTMLElement | null>(null);

const full = computed(() => props.draft.misconceptions.length >= MISCONCEPTION_LIMITS.perVersion);

function label(index: number): string {
    const misconception = props.draft.misconceptions[index];
    const title =
        misconception === undefined
            ? ''
            : (locale.value === 'en'
                  ? misconception.title.en || misconception.title.bn
                  : misconception.title.bn || misconception.title.en
              ).trim();

    return (
        title ||
        misconception?.key.trim() ||
        t('curriculum.misconceptions.number', { number: formatInteger(index + 1) })
    );
}

/** How many rows name the same concept; more than six are refused by the API. */
function perConcept(misconception: DraftMisconception): number {
    return props.draft.misconceptions.filter((entry) => entry.concept === misconception.concept).length;
}

function counter(value: string, max: number): string {
    return t('curriculum.misconceptions.counter', {
        count: formatInteger(value.trim().length),
        max: formatInteger(max),
    });
}

function hintFor(field: MisconceptionText, value: string): string {
    const count = counter(value, MISCONCEPTION_TEXTS[field]);

    return field === 'learner_title' ? `${t('curriculum.misconceptions.learnerHint')} ${count}` : count;
}

function announce(message: string): void {
    announcement.value = '';
    void nextTick(() => {
        announcement.value = message;
    });
}

function add(): void {
    // A catalogue of one concept tags new rows with it; otherwise the author chooses.
    const concept = props.draft.concepts.length === 1 ? props.draft.concepts[0]!.uid : '';
    const misconception = emptyMisconception(concept);
    props.draft.misconceptions.push(misconception);
    announce(t('curriculum.misconceptions.added', { position: formatInteger(props.draft.misconceptions.length) }));
    void nextTick(() => document.querySelector<HTMLElement>(`[data-row="${misconception.uid}"] input`)?.focus());
}

function shift(index: number, delta: -1 | 1): void {
    const misconception = props.draft.misconceptions[index];
    const target = move(props.draft.misconceptions, index, delta);

    if (misconception !== undefined && target !== null) {
        void nextTick(() => {
            const row = root.value?.querySelector<HTMLElement>(`[data-row="${misconception.uid}"]`);
            const own = row?.querySelector<HTMLButtonElement>(`[data-move="${delta}"]`);
            const other = row?.querySelector<HTMLButtonElement>(`[data-move="${-delta}"]`);
            (own && !own.disabled ? own : other)?.focus();
        });
        announce(
            t('curriculum.outline.moved', {
                name: label(target),
                position: formatInteger(target + 1),
                total: formatInteger(props.draft.misconceptions.length),
            }),
        );
    }
}

function remove(index: number): void {
    const misconception = props.draft.misconceptions[index];

    if (misconception !== undefined) {
        const name = label(index);
        props.draft.misconceptions.splice(index, 1);
        announce(t('curriculum.misconceptions.removed', { name }));
        void nextTick(() => root.value?.querySelector<HTMLElement>('[data-action="add-misconception"]')?.focus());
    }
}

const path = (n: number, rest: string) => `misconceptions.${n}${rest}`;
</script>

<template>
    <section
        ref="root"
        class="panel-card studio-editor-section"
        aria-labelledby="misconceptions-title"
        data-testid="misconception-editor"
    >
        <h2 id="misconceptions-title" class="panel-card__title">{{ t('curriculum.misconceptions.title') }}</h2>
        <p class="panel-card__lede">{{ t('curriculum.misconceptions.lede') }}</p>
        <p class="p-note">
            {{
                t('curriculum.misconceptions.limits', {
                    perConcept: formatInteger(MISCONCEPTION_LIMITS.perConcept),
                    perVersion: formatInteger(MISCONCEPTION_LIMITS.perVersion),
                })
            }}
        </p>
        <p class="sr-only" aria-live="polite" data-testid="misconception-announcement">{{ announcement }}</p>
        <p v-if="errors.misconceptions" class="p-field__error">{{ errors.misconceptions }}</p>

        <p v-if="draft.misconceptions.length === 0" class="p-empty">{{ t('curriculum.misconceptions.empty') }}</p>

        <fieldset
            v-for="(misconception, n) in draft.misconceptions"
            :key="misconception.uid"
            class="studio-row studio-misconception"
            :data-row="misconception.uid"
            data-testid="misconception-row"
        >
            <legend class="studio-row__legend">
                {{
                    t('curriculum.misconceptions.legend', {
                        name: label(n),
                        position: formatInteger(n + 1),
                        total: formatInteger(draft.misconceptions.length),
                    })
                }}
            </legend>
            <div class="studio-grid">
                <DraftInput
                    v-model="misconception.key"
                    :label="t('curriculum.misconceptions.key')"
                    :hint="t('curriculum.misconceptions.keyHint')"
                    name="misconception_key"
                    :maxlength="64"
                    :error="errors[path(n, '.key')]"
                />
                <div class="p-field" :class="{ 'is-invalid': errors[path(n, '.concept')] }">
                    <label class="p-field__label" :for="`${misconception.uid}-concept`">{{
                        t('curriculum.misconceptions.concept')
                    }}</label>
                    <select
                        :id="`${misconception.uid}-concept`"
                        v-model="misconception.concept"
                        class="p-field__control"
                        name="misconception_concept"
                        data-testid="misconception-concept"
                        :aria-describedby="`${misconception.uid}-concept-hint ${misconception.uid}-concept-error`"
                        :aria-invalid="errors[path(n, '.concept')] ? 'true' : undefined"
                    >
                        <option value="">{{ t('curriculum.misconceptions.chooseConcept') }}</option>
                        <option v-for="concept in draft.concepts" :key="concept.uid" :value="concept.uid">
                            {{ conceptName(concept, locale) || t('curriculum.misconceptions.unnamedConcept') }}
                        </option>
                    </select>
                    <span :id="`${misconception.uid}-concept-hint`" class="p-field__hint">{{
                        misconception.concept !== '' && perConcept(misconception) > MISCONCEPTION_LIMITS.perConcept
                            ? t('curriculum.misconceptions.tooManyForConcept', {
                                  max: formatInteger(MISCONCEPTION_LIMITS.perConcept),
                              })
                            : t('curriculum.misconceptions.conceptHint')
                    }}</span>
                    <span :id="`${misconception.uid}-concept-error`" class="p-field__error">{{
                        errors[path(n, '.concept')]
                    }}</span>
                </div>
            </div>
            <div v-for="field in TEXTS" :key="field" class="studio-grid" :data-field="field">
                <DraftInput
                    v-model="misconception[field].bn"
                    :label="t(`curriculum.misconceptions.fields.${field}`, { language: t('lessons.languages.bn') })"
                    :hint="hintFor(field, misconception[field].bn)"
                    :name="`misconception_${field}_bn`"
                    lang="bn"
                    :optional="field === 'teacher_tip'"
                    :multiline="field === 'teacher_tip' || field === 'guardian_tip'"
                    :maxlength="MISCONCEPTION_TEXTS[field]"
                    :error="errors[path(n, `.${field}.bn`)]"
                />
                <DraftInput
                    v-model="misconception[field].en"
                    :label="t(`curriculum.misconceptions.fields.${field}`, { language: t('lessons.languages.en') })"
                    :hint="hintFor(field, misconception[field].en)"
                    :name="`misconception_${field}_en`"
                    lang="en"
                    optional
                    :multiline="field === 'teacher_tip' || field === 'guardian_tip'"
                    :maxlength="MISCONCEPTION_TEXTS[field]"
                    :error="errors[path(n, `.${field}.en`)]"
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
                    :disabled="n === draft.misconceptions.length - 1"
                    data-move="1"
                    :aria-label="t('curriculum.outline.moveDownNamed', { name: label(n) })"
                    @click="shift(n, 1)"
                >
                    {{ t('curriculum.outline.moveDown') }}
                </button>
                <button
                    type="button"
                    class="btn btn--ghost btn--sm"
                    data-action="remove-misconception"
                    :aria-label="t('curriculum.outline.removeNamed', { name: label(n) })"
                    @click="remove(n)"
                >
                    {{ t('curriculum.outline.remove') }}
                </button>
            </div>
        </fieldset>

        <div class="p-actions">
            <button
                type="button"
                class="btn btn--ghost btn--sm"
                data-action="add-misconception"
                :disabled="full || draft.concepts.length === 0"
                @click="add"
            >
                {{ t('curriculum.misconceptions.add') }}
            </button>
        </div>
        <p v-if="draft.concepts.length === 0" class="p-note">{{ t('curriculum.misconceptions.addConceptsFirst') }}</p>
    </section>
</template>
