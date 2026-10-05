<script setup lang="ts">
/**
 * One child's paper answer sheet, entered on a phone (T14/T15, §9.3): per
 * question a fieldset with a legend and a radio group of large A B C D
 * buttons plus "উত্তর নেই" (one answer per question, native arrow keys), or a
 * number field (Bengali or Latin digits) plus "উত্তর নেই"; an "অনুপস্থিত"
 * switch; and a sticky "সংরক্ষণ করে পরের জন" button. Unsaved marks live in
 * this component's memory only (§9.7): nothing is written to browser storage.
 */
import '@css/panel/assessments.css';

import { computed, nextTick, reactive, ref, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';

import type { PaperSheet, PaperSheetInput, PaperSheetItem } from '@/api/assessments';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { type MarkDraft, markInput, parseWholeNumber } from '@/utils/assessments';

const props = withDefaults(
    defineProps<{
        sheet: PaperSheet;
        readonly?: boolean;
        busy?: boolean;
        /** Announced politely after a save. */
        status?: string;
        error?: string;
    }>(),
    { readonly: false, busy: false, status: '', error: '' },
);

const emit = defineEmits<{ save: [input: PaperSheetInput, next: boolean]; dirty: [dirty: boolean] }>();

const { t } = useI18n();
const { formatDigits } = useLocaleFormat();
const formId = useId();

const absent = ref(false);
const drafts = reactive<Record<string, MarkDraft>>({});
const missing = ref<Set<string>>(new Set());
const localError = ref('');
const form = ref<HTMLFormElement | null>(null);
const snapshot = ref('');

const state = () => JSON.stringify({ absent: absent.value, drafts });

function load(sheet: PaperSheet): void {
    absent.value = sheet.status === 'absent';

    for (const key of Object.keys(drafts)) {
        delete drafts[key];
    }

    for (const item of sheet.items) {
        const mark = sheet.marks.find((entry) => entry.item_id === item.item_id);

        drafts[item.item_id] = {
            letter: mark?.option_letter ?? null,
            number: mark?.number === null || mark?.number === undefined ? '' : formatDigits(String(mark.number)),
            noAnswer: mark?.no_answer ?? false,
        };
    }

    missing.value = new Set();
    localError.value = '';
    snapshot.value = state();
    emit('dirty', false);
}

watch(() => props.sheet, load, { immediate: true });

const dirty = computed(() => state() !== snapshot.value);
watch(dirty, (value) => emit('dirty', value));

function draftOf(item: PaperSheetItem): MarkDraft {
    return drafts[item.item_id]!;
}

function touched(item: PaperSheetItem): void {
    if (missing.value.has(item.item_id)) {
        const next = new Set(missing.value);
        next.delete(item.item_id);
        missing.value = next;
    }
}

function pickLetter(item: PaperSheetItem, letter: string): void {
    const draft = draftOf(item);
    draft.letter = letter;
    draft.noAnswer = false;
    touched(item);
}

function pickNone(item: PaperSheetItem): void {
    const draft = draftOf(item);
    draft.letter = null;
    draft.number = '';
    draft.noAnswer = true;
    touched(item);
}

function typeNumber(item: PaperSheetItem, value: string): void {
    const draft = draftOf(item);
    draft.number = value;
    draft.noAnswer = false;
    touched(item);
}

function toggleNone(item: PaperSheetItem, checked: boolean): void {
    if (checked) {
        pickNone(item);
    } else {
        draftOf(item).noAnswer = false;
    }
}

function numberInvalid(item: PaperSheetItem): boolean {
    const draft = draftOf(item);

    return !draft.noAnswer && draft.number.trim() !== '' && parseWholeNumber(draft.number) === null;
}

/** A short form of the prompt for the legend. */
function shortPrompt(prompt: string): string {
    const text = prompt.replace(/\s+/g, ' ').trim();

    return text.length > 80 ? `${text.slice(0, 79)}…` : text;
}

async function submit(next: boolean): Promise<void> {
    if (props.readonly || props.busy) {
        return;
    }

    localError.value = '';

    if (absent.value) {
        emit('save', { version: props.sheet.version, absent: true }, next);

        return;
    }

    const marks = props.sheet.items.map((item) => ({ item, mark: markInput(item.item_id, item.type, draftOf(item)) }));
    const empty = marks.filter((entry) => entry.mark === null).map((entry) => entry.item.item_id);

    if (empty.length > 0) {
        missing.value = new Set(empty);
        localError.value = t('assessments.marks.incomplete');
        await nextTick();
        form.value?.querySelector<HTMLElement>(`[data-item="${empty[0]}"] input`)?.focus();

        return;
    }

    emit(
        'save',
        {
            version: props.sheet.version,
            absent: false,
            marks: marks.flatMap((entry) => (entry.mark === null ? [] : [entry.mark])),
        },
        next,
    );
}
</script>

<template>
    <form
        ref="form"
        class="sheet-form"
        novalidate
        :aria-describedby="`${formId}-status`"
        @submit.prevent="submit(true)"
    >
        <label class="sheet-switch">
            <input
                type="checkbox"
                role="switch"
                name="absent"
                :checked="absent"
                :disabled="readonly"
                data-testid="sheet-absent"
                @change="absent = ($event.target as HTMLInputElement).checked"
            />
            <span>{{ t('assessments.marks.absent') }}</span>
        </label>
        <p v-if="absent" class="p-note">{{ t('assessments.marks.absentHint') }}</p>

        <template v-else>
            <fieldset
                v-for="item in sheet.items"
                :key="item.item_id"
                class="sheet-item"
                :class="{ 'is-missing': missing.has(item.item_id) }"
                :data-item="item.item_id"
                :disabled="readonly"
                data-testid="sheet-item"
            >
                <legend>
                    <span class="sheet-item__number">{{
                        t('assessments.builder.itemPosition', { position: formatDigits(String(item.position)) })
                    }}</span>
                    <span :lang="item.lang">{{ shortPrompt(item.prompt) }}</span>
                </legend>

                <div v-if="item.type === 'number'" class="sheet-number">
                    <label class="sr-only" :for="`${formId}-${item.item_id}`">{{
                        t('assessments.marks.numberLabel')
                    }}</label>
                    <input
                        :id="`${formId}-${item.item_id}`"
                        class="p-field__control"
                        type="text"
                        inputmode="numeric"
                        autocomplete="off"
                        :name="`number-${item.item_id}`"
                        :value="draftOf(item).number"
                        :disabled="readonly || draftOf(item).noAnswer"
                        :aria-invalid="numberInvalid(item) ? 'true' : undefined"
                        :aria-describedby="numberInvalid(item) ? `${formId}-${item.item_id}-error` : undefined"
                        data-testid="sheet-number"
                        @input="typeNumber(item, ($event.target as HTMLInputElement).value)"
                    />
                    <label class="sheet-number__none">
                        <input
                            type="checkbox"
                            :name="`none-${item.item_id}`"
                            :checked="draftOf(item).noAnswer"
                            :disabled="readonly"
                            data-testid="sheet-no-answer"
                            @change="toggleNone(item, ($event.target as HTMLInputElement).checked)"
                        />
                        <span>{{ t('assessments.marks.noAnswer') }}</span>
                    </label>
                    <p v-if="numberInvalid(item)" :id="`${formId}-${item.item_id}-error`" class="sheet-field-error">
                        {{ t('assessments.marks.numberInvalid') }}
                    </p>
                </div>

                <div v-else class="sheet-choices">
                    <label v-for="option in item.options" :key="option.letter" class="sheet-choice">
                        <input
                            type="radio"
                            :name="`mark-${item.item_id}`"
                            :value="option.letter"
                            :checked="!draftOf(item).noAnswer && draftOf(item).letter === option.letter"
                            :disabled="readonly"
                            :aria-label="
                                t('assessments.marks.optionLabel', { letter: option.letter, text: option.text })
                            "
                            data-testid="sheet-letter"
                            @change="pickLetter(item, option.letter)"
                        />
                        <span class="sheet-choice__face" dir="ltr" aria-hidden="true">{{ option.letter }}</span>
                    </label>
                    <label class="sheet-choice sheet-choice--none">
                        <input
                            type="radio"
                            :name="`mark-${item.item_id}`"
                            value="none"
                            :checked="draftOf(item).noAnswer"
                            :disabled="readonly"
                            data-testid="sheet-letter-none"
                            @change="pickNone(item)"
                        />
                        <span class="sheet-choice__face">{{ t('assessments.marks.noAnswer') }}</span>
                    </label>
                </div>
            </fieldset>
        </template>

        <PanelAlert v-if="error" :message="error" />
        <p :id="`${formId}-status`" class="sheet-status" role="status" aria-live="polite" data-testid="sheet-status">
            {{ localError || status }}
        </p>

        <div v-if="!readonly" class="sheet-actions">
            <button
                type="submit"
                class="btn btn--brand"
                :disabled="busy"
                :aria-busy="busy ? 'true' : undefined"
                data-testid="sheet-save-next"
            >
                {{ busy ? t('assessments.marks.saving') : t('assessments.marks.saveNext') }}
            </button>
            <button
                type="button"
                class="btn btn--ghost"
                :disabled="busy"
                data-testid="sheet-save"
                @click="submit(false)"
            >
                {{ t('assessments.marks.save') }}
            </button>
        </div>
    </form>
</template>
