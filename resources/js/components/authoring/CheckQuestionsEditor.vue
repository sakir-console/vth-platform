<script setup lang="ts">
/**
 * The check questions of a lesson (D-150, D-152, D-191): up to eight, each
 * one of five small games: tap the right answer, a number, match the pairs,
 * put in order and fill in the blank. Every question has its concept, its
 * prompt and explanation in Bangla (and English once added), and what its
 * type needs: 2–4 options or tiles with exactly one correct and a reason for
 * every wrong one, a number answer, 3–4 pairs or 3–5 items, and a hint for
 * number, match and order questions. Reasons and hints explain the mistake
 * without giving the answer, because the child may meet the question again.
 * A saved question keeps its type. Questions are added, moved and removed
 * with buttons, and every change is announced. Phase 5: each question's
 * wrong answers may name the misconception they come from
 * (`MisconceptionLinksEditor`), and a question set holds up to twenty.
 */
import { computed, nextTick, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';

import type { AvailableMisconception, CheckQuestionType } from '@/api/content';
import type { Locale } from '@/api/contentTypes';
import ConfirmDialog from '@/components/panel/ConfirmDialog.vue';
import FormField from '@/components/panel/FormField.vue';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

import CheckItemsEditor from './CheckItemsEditor.vue';
import {
    blankSentence,
    CHECK_TYPES,
    type CheckDraft,
    type DraftCheckOption,
    emptyCheck,
    emptyOption,
    fillEntries,
    MAX_CHECKS,
    move,
    OPTION_LIMITS,
    usesHint,
    usesItems,
    usesOptions,
} from './draft';
import TextField from './fields/TextField.vue';
import MisconceptionLinksEditor from './MisconceptionLinksEditor.vue';

export interface ConceptChoice {
    id: string;
    label: string;
}

/** Paths of errors that belong to a question as a whole rather than to one field. */
const QUESTION_LEVEL = ['', '.id', '.type', '.translations', '.translations.bn', '.translations.en'];
const OPTION_LEVEL = ['', '.id', '.is_correct', '.translations', '.translations.bn', '.translations.en'];

const props = withDefaults(
    defineProps<{
        questions: CheckDraft[];
        concepts?: ConceptChoice[];
        errors?: Record<string, string>;
        /** The misconceptions wrong answers may name (the version's `available_misconceptions`). */
        misconceptions?: AvailableMisconception[];
        /** How many questions the content may hold: eight, or twenty in a question set. */
        max?: number;
    }>(),
    { concepts: () => [], errors: () => ({}), misconceptions: () => [], max: MAX_CHECKS },
);

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();
const addId = useId();
const idPrefix = useId();
const announcement = ref('');
const removing = ref<number | null>(null);

const pathOf = (index: number) => `check_questions.${index}`;
const typeName = (type: CheckQuestionType) => t(`authoring.checks.types.${type}`);
const languagesOf = (question: CheckDraft): Locale[] => (question.en === null ? ['bn'] : ['bn', 'en']);
const conceptKnown = (id: string) => id === '' || props.concepts.some((concept) => concept.id === id);
const full = computed(() => props.questions.length >= props.max);

function announce(message: string): void {
    announcement.value = '';
    void nextTick(() => {
        announcement.value = message;
    });
}

function focusIn(path: string): void {
    void nextTick(() =>
        document
            .querySelector<HTMLElement>(`[data-path="${path}"]`)
            ?.querySelector<HTMLElement>('select:not([disabled]), input, textarea, button')
            ?.focus(),
    );
}

function add(): void {
    // A lesson with one concept tags every new question with it; with several, the author chooses.
    const concept = props.concepts.length === 1 ? props.concepts[0]!.id : '';
    props.questions.push(emptyCheck('choice', concept));
    announce(
        t('authoring.checks.added', {
            position: formatInteger(props.questions.length),
            total: formatInteger(props.questions.length),
        }),
    );
    focusIn(pathOf(props.questions.length - 1));
}

function changeType(question: CheckDraft, type: CheckQuestionType): void {
    if (question.id !== null) {
        return;
    }

    question.type = type;
    fillEntries(question);
}

function shift(index: number, delta: -1 | 1): void {
    const target = move(props.questions, index, delta);

    if (target === null) {
        return;
    }

    announce(
        t('authoring.checks.moved', {
            position: formatInteger(target + 1),
            total: formatInteger(props.questions.length),
        }),
    );
    void nextTick(() => {
        const row = document.querySelector<HTMLElement>(`[data-path="${pathOf(target)}"]`);
        const own = row?.querySelector<HTMLButtonElement>(`[data-check-move="${delta}"]`);
        const other = row?.querySelector<HTMLButtonElement>(`[data-check-move="${-delta}"]`);
        (own && !own.disabled ? own : other)?.focus();
    });
}

function confirmRemove(): void {
    const index = removing.value;

    if (index === null) {
        return;
    }

    props.questions.splice(index, 1);
    removing.value = null;
    announce(t('authoring.checks.removed', { position: formatInteger(index + 1) }));
    void nextTick(() => document.getElementById(addId)?.focus());
}

function toggleEnglish(question: CheckDraft, index: number): void {
    question.en = question.en === null ? { prompt: '', explanation: '', hint: '' } : null;
    announce(
        t(question.en === null ? 'authoring.checks.englishRemoved' : 'authoring.checks.englishAdded', {
            position: formatInteger(index + 1),
        }),
    );

    if (question.en !== null) {
        focusIn(`${pathOf(index)}.translations.en`);
    }
}

function setCorrect(question: CheckDraft, chosen: DraftCheckOption): void {
    question.options.forEach((option) => {
        option.is_correct = option === chosen;
    });
    // The correct answer never names a misconception.
    chosen.misconception = '';
}

function addOption(question: CheckDraft, index: number): void {
    question.options.push(emptyOption());
    const position = question.options.length;
    announce(t('authoring.checks.options.added', { position: formatInteger(position) }));
    focusIn(`${pathOf(index)}.options.${position - 1}`);
}

function removeOption(question: CheckDraft, index: number, optionIndex: number): void {
    question.options.splice(optionIndex, 1);
    announce(t('authoring.checks.options.removed', { position: formatInteger(optionIndex + 1) }));
    void nextTick(() =>
        document
            .querySelector<HTMLElement>(`[data-path="${pathOf(index)}.options"] [data-action="add-option"]`)
            ?.focus(),
    );
}

function collect(prefix: string, suffixes: string[]): string[] {
    return suffixes
        .map((suffix) => props.errors[`${prefix}${suffix}`])
        .filter((message): message is string => typeof message === 'string' && message !== '');
}
</script>

<template>
    <div class="authoring-checks" data-testid="check-questions-editor" data-path="check_questions">
        <p class="sr-only" aria-live="polite" data-testid="check-announcement">{{ announcement }}</p>
        <p class="panel-card__lede">{{ t('authoring.checks.lede') }}</p>
        <p class="p-note">{{ t('authoring.checks.feedbackRule') }}</p>
        <p v-if="errors.check_questions" class="p-field__error">{{ errors.check_questions }}</p>
        <p v-if="questions.length === 0" class="p-empty">{{ t('authoring.checks.empty') }}</p>

        <fieldset
            v-for="(question, index) in questions"
            :key="question.uid"
            class="authoring-block authoring-check"
            :class="{ 'is-invalid': collect(pathOf(index), QUESTION_LEVEL).length > 0 }"
            data-testid="check-question-row"
            :data-position="index + 1"
            :data-type="question.type"
            :data-path="pathOf(index)"
        >
            <legend class="authoring-block__legend">
                {{
                    t('authoring.checks.legend', {
                        position: formatInteger(index + 1),
                        total: formatInteger(questions.length),
                        type: typeName(question.type),
                    })
                }}
            </legend>

            <ul v-if="collect(pathOf(index), QUESTION_LEVEL).length" class="authoring-block__errors">
                <li v-for="(message, n) in collect(pathOf(index), QUESTION_LEVEL)" :key="n" class="p-field__error">
                    {{ message }}
                </li>
            </ul>

            <div class="authoring-grid">
                <FormField
                    v-slot="{ id, describedBy, invalid }"
                    :label="t('authoring.checks.type')"
                    :hint="
                        question.id !== null
                            ? t('authoring.checks.typeLocked')
                            : t(`authoring.checks.typeHelp.${question.type}`)
                    "
                    :error="errors[`${pathOf(index)}.type`] ?? ''"
                >
                    <select
                        :id="id"
                        class="p-field__control"
                        :value="question.type"
                        :disabled="question.id !== null"
                        :name="`${pathOf(index)}.type`"
                        :data-path="`${pathOf(index)}.type`"
                        data-testid="check-type-select"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid ? 'true' : undefined"
                        @change="changeType(question, ($event.target as HTMLSelectElement).value as CheckQuestionType)"
                    >
                        <option v-for="type in CHECK_TYPES" :key="type" :value="type">{{ typeName(type) }}</option>
                    </select>
                </FormField>
                <FormField
                    v-slot="{ id, describedBy, invalid }"
                    :label="t('authoring.checks.concept')"
                    :hint="t('authoring.checks.conceptHint')"
                    :error="errors[`${pathOf(index)}.learning_concept_id`] ?? ''"
                >
                    <select
                        :id="id"
                        v-model="question.learning_concept_id"
                        class="p-field__control"
                        :name="`${pathOf(index)}.learning_concept_id`"
                        :data-path="`${pathOf(index)}.learning_concept_id`"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid ? 'true' : undefined"
                    >
                        <option value="">{{ t('authoring.checks.chooseConcept') }}</option>
                        <option v-for="concept in concepts" :key="concept.id" :value="concept.id">
                            {{ concept.label }}
                        </option>
                        <option
                            v-if="!conceptKnown(question.learning_concept_id)"
                            :value="question.learning_concept_id"
                        >
                            {{ t('authoring.checks.conceptGone') }}
                        </option>
                    </select>
                </FormField>
                <FormField
                    v-if="question.type === 'number'"
                    v-slot="{ id, describedBy, invalid }"
                    :label="t('authoring.checks.numberAnswer')"
                    :hint="t('authoring.checks.numberAnswerHint')"
                    :error="errors[`${pathOf(index)}.number_answer`] ?? ''"
                >
                    <input
                        :id="id"
                        v-model="question.number_answer"
                        class="p-field__control"
                        :name="`${pathOf(index)}.number_answer`"
                        :data-path="`${pathOf(index)}.number_answer`"
                        maxlength="7"
                        autocomplete="off"
                        :aria-describedby="describedBy"
                        :aria-invalid="invalid ? 'true' : undefined"
                    />
                </FormField>
            </div>

            <div class="authoring-check__langs">
                <fieldset
                    v-for="lang in languagesOf(question)"
                    :key="lang"
                    class="authoring-lang"
                    :data-path="`${pathOf(index)}.translations.${lang}`"
                >
                    <legend class="authoring-lang__legend">{{ t(`authoring.blocks.languages.${lang}`) }}</legend>
                    <TextField
                        v-model="question[lang]!.prompt"
                        :label="t('authoring.checks.prompt')"
                        :hint="question.type === 'blank' ? t('authoring.checks.blankHint') : ''"
                        :path="`${pathOf(index)}.translations.${lang}.prompt`"
                        :errors="errors"
                        :lang="lang"
                        :maxlength="300"
                        multiline
                    />
                    <p v-if="question.type === 'blank'" class="authoring-check__preview" data-testid="blank-preview">
                        <span class="authoring-check__preview-label">{{ `${t('authoring.checks.childSees')} ` }}</span>
                        <span v-if="blankSentence(question[lang]!.prompt)" :lang="lang"
                            >{{ blankSentence(question[lang]!.prompt)!.before
                            }}<span class="authoring-check__gap">{{ t('authoring.checks.gap') }}</span
                            >{{ blankSentence(question[lang]!.prompt)!.after }}</span
                        >
                        <span v-else>{{ t('authoring.checks.noGap') }}</span>
                    </p>
                    <TextField
                        v-model="question[lang]!.explanation"
                        :label="t('authoring.checks.explanation')"
                        :hint="t('authoring.checks.explanationHint')"
                        :path="`${pathOf(index)}.translations.${lang}.explanation`"
                        :errors="errors"
                        :lang="lang"
                        :maxlength="500"
                        multiline
                    />
                    <TextField
                        v-if="usesHint(question.type)"
                        v-model="question[lang]!.hint"
                        :label="t('authoring.checks.hint')"
                        :hint="t('authoring.checks.hintHint')"
                        :path="`${pathOf(index)}.translations.${lang}.hint`"
                        :errors="errors"
                        :lang="lang"
                        :maxlength="200"
                        multiline
                    />
                </fieldset>
            </div>

            <fieldset
                v-if="usesOptions(question.type)"
                class="authoring-check__entries"
                :data-path="`${pathOf(index)}.options`"
            >
                <legend class="authoring-check__entries-legend">
                    {{
                        question.type === 'blank'
                            ? t('authoring.checks.options.tilesTitle')
                            : t('authoring.checks.options.title')
                    }}
                </legend>
                <p class="p-field__hint">
                    {{
                        t('authoring.checks.options.hint', {
                            min: formatInteger(OPTION_LIMITS.min),
                            max: formatInteger(OPTION_LIMITS.max),
                        })
                    }}
                </p>
                <p v-if="errors[`${pathOf(index)}.options`]" class="p-field__error">
                    {{ errors[`${pathOf(index)}.options`] }}
                </p>
                <div
                    v-for="(option, optionIndex) in question.options"
                    :key="option.uid"
                    class="authoring-check__entry"
                    :class="{
                        'is-invalid': collect(`${pathOf(index)}.options.${optionIndex}`, OPTION_LEVEL).length > 0,
                        'is-correct': option.is_correct,
                    }"
                    data-testid="check-option-row"
                    :data-position="optionIndex + 1"
                    :data-path="`${pathOf(index)}.options.${optionIndex}`"
                >
                    <p class="authoring-check__entry-title">
                        {{
                            t(
                                question.type === 'blank'
                                    ? 'authoring.checks.options.tile'
                                    : 'authoring.checks.options.option',
                                {
                                    position: formatInteger(optionIndex + 1),
                                },
                            )
                        }}
                    </p>
                    <label class="p-check authoring-check__correct">
                        <input
                            type="radio"
                            :name="`${idPrefix}-correct-${question.uid}`"
                            :checked="option.is_correct"
                            :data-path="`${pathOf(index)}.options.${optionIndex}.is_correct`"
                            data-testid="check-correct-radio"
                            @change="setCorrect(question, option)"
                        />
                        <span>{{ t('authoring.checks.options.correct') }}</span>
                    </label>
                    <ul
                        v-if="collect(`${pathOf(index)}.options.${optionIndex}`, OPTION_LEVEL).length"
                        class="authoring-block__errors"
                    >
                        <li
                            v-for="(message, n) in collect(`${pathOf(index)}.options.${optionIndex}`, OPTION_LEVEL)"
                            :key="n"
                            class="p-field__error"
                        >
                            {{ message }}
                        </li>
                    </ul>
                    <div class="authoring-check__langs">
                        <fieldset
                            v-for="lang in languagesOf(question)"
                            :key="lang"
                            class="authoring-lang"
                            :data-path="`${pathOf(index)}.options.${optionIndex}.translations.${lang}`"
                        >
                            <legend class="authoring-lang__legend">
                                {{ t(`authoring.blocks.languages.${lang}`) }}
                            </legend>
                            <TextField
                                v-model="option[lang].text"
                                :label="
                                    question.type === 'blank'
                                        ? t('authoring.checks.options.tileText')
                                        : t('authoring.checks.options.text')
                                "
                                :path="`${pathOf(index)}.options.${optionIndex}.translations.${lang}.text`"
                                :errors="errors"
                                :lang="lang"
                                :maxlength="150"
                            />
                            <TextField
                                v-model="option[lang].feedback"
                                :label="t('authoring.checks.options.feedback')"
                                :hint="
                                    option.is_correct
                                        ? t('authoring.checks.options.feedbackCorrectHint')
                                        : t('authoring.checks.options.feedbackHint')
                                "
                                :path="`${pathOf(index)}.options.${optionIndex}.translations.${lang}.feedback`"
                                :errors="errors"
                                :lang="lang"
                                :maxlength="200"
                                :optional="option.is_correct"
                                multiline
                            />
                        </fieldset>
                    </div>
                    <div v-if="question.options.length > OPTION_LIMITS.min" class="p-actions">
                        <button
                            type="button"
                            class="btn btn--ghost btn--sm"
                            :aria-label="
                                t('authoring.checks.options.removeNamed', { position: formatInteger(optionIndex + 1) })
                            "
                            @click="removeOption(question, index, optionIndex)"
                        >
                            {{ t('authoring.checks.options.remove') }}
                        </button>
                    </div>
                </div>
                <button
                    type="button"
                    class="btn btn--ghost btn--sm"
                    :disabled="question.options.length >= OPTION_LIMITS.max"
                    data-action="add-option"
                    @click="addOption(question, index)"
                >
                    {{
                        question.type === 'blank'
                            ? t('authoring.checks.options.addTile')
                            : t('authoring.checks.options.add')
                    }}
                </button>
            </fieldset>

            <MisconceptionLinksEditor
                :question="question"
                :path="pathOf(index)"
                :misconceptions="misconceptions"
                :errors="errors"
            />

            <CheckItemsEditor
                v-if="usesItems(question.type)"
                :question="question"
                :path="pathOf(index)"
                :errors="errors"
            />

            <div class="p-actions authoring-block__actions">
                <button
                    type="button"
                    class="btn btn--ghost btn--sm"
                    :aria-expanded="question.en !== null ? 'true' : 'false'"
                    data-action="toggle-english"
                    @click="toggleEnglish(question, index)"
                >
                    {{ question.en === null ? t('authoring.blocks.addEnglish') : t('authoring.blocks.removeEnglish') }}
                </button>
                <button
                    type="button"
                    class="btn btn--ghost btn--sm"
                    :disabled="index === 0"
                    data-check-move="-1"
                    :aria-label="t('authoring.checks.moveUpNamed', { position: formatInteger(index + 1) })"
                    @click="shift(index, -1)"
                >
                    {{ t('authoring.blocks.moveUp') }}
                </button>
                <button
                    type="button"
                    class="btn btn--ghost btn--sm"
                    :disabled="index === questions.length - 1"
                    data-check-move="1"
                    :aria-label="t('authoring.checks.moveDownNamed', { position: formatInteger(index + 1) })"
                    @click="shift(index, 1)"
                >
                    {{ t('authoring.blocks.moveDown') }}
                </button>
                <button
                    type="button"
                    class="btn btn--ghost btn--sm"
                    data-action="remove-check"
                    :aria-label="t('authoring.checks.removeNamed', { position: formatInteger(index + 1) })"
                    @click="removing = index"
                >
                    {{ t('authoring.checks.remove') }}
                </button>
            </div>
        </fieldset>

        <div class="authoring-add">
            <button
                :id="addId"
                type="button"
                class="btn btn--ghost btn--sm"
                :disabled="full"
                data-testid="add-check-question"
                @click="add"
            >
                {{ t('authoring.checks.add') }}
            </button>
            <p v-if="full" class="p-note">{{ t('authoring.checks.limit', { count: formatInteger(max) }) }}</p>
        </div>

        <ConfirmDialog
            :open="removing !== null"
            :title="t('authoring.checks.removeTitle')"
            :text="removing !== null ? t('authoring.checks.removeText', { position: formatInteger(removing + 1) }) : ''"
            :confirm-label="t('authoring.checks.remove')"
            danger
            @close="removing = null"
            @confirm="confirmRemove"
        />
    </div>
</template>
