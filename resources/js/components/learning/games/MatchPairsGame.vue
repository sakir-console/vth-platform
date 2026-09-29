<script setup lang="ts">
/**
 * "Match the pairs" (§10.5): one native radio group per left item, whose
 * options are the right texts. Choosing in one group never changes another,
 * so arrowing through a group has no effect elsewhere (2.1.1, 3.2.2). A right
 * text chosen in two groups is pointed out politely beside both; the answer
 * is complete only when every left item has a right text and none is used
 * twice. No dragging.
 */
import '@css/panel/learning.css';

import { computed, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';

import type { CheckQuestionView } from '@/api/learning';

const props = defineProps<{ question: CheckQuestionView; modelValue: (number | null)[]; disabled?: boolean }>();
const emit = defineEmits<{ 'update:modelValue': [value: (number | null)[]] }>();

const { t } = useI18n();
const baseId = useId();
const announcement = ref('');

const left = computed(() => props.question.pairs?.left ?? []);
const right = computed(() => props.question.pairs?.right ?? []);

function chosen(index: number): number | null {
    return props.modelValue[index] ?? null;
}

/** Right keys chosen in more than one group. */
const duplicates = computed(() => {
    const seen = new Map<number, number>();

    for (const key of props.modelValue) {
        if (key !== null && key !== undefined) {
            seen.set(key, (seen.get(key) ?? 0) + 1);
        }
    }

    return new Set([...seen].filter(([, count]) => count > 1).map(([key]) => key));
});

function isDuplicate(index: number): boolean {
    const key = chosen(index);

    return key !== null && duplicates.value.has(key);
}

function choose(index: number, key: number): void {
    const next = left.value.map((_, position) => (position === index ? key : chosen(position)));
    const leftText = left.value[index]?.text ?? '';
    const rightText = right.value.find((item) => item.key === key)?.text ?? '';

    announcement.value = t('learning.games.matchDone', { left: leftText, right: rightText });
    emit('update:modelValue', next);
}
</script>

<template>
    <fieldset class="learn-game" data-testid="game-match">
        <legend class="learn-game__prompt" :lang="question.lang">{{ question.prompt }}</legend>
        <p class="learn-game__hint">{{ t('learning.games.match') }}</p>
        <div class="learn-match">
            <fieldset
                v-for="(item, index) in left"
                :key="item.key"
                class="learn-match__group"
                :data-left="item.key"
                :aria-describedby="isDuplicate(index) ? `${baseId}-dup-${index}` : undefined"
            >
                <legend class="learn-match__left">
                    <span :lang="question.lang">{{ item.text }}</span>
                    <span class="sr-only"> — {{ t('learning.games.matchChoose') }}</span>
                </legend>
                <div class="learn-tiles learn-tiles--compact">
                    <label v-for="option in right" :key="option.key" class="learn-tile">
                        <input
                            class="learn-tile__input"
                            type="radio"
                            :name="`${baseId}-${index}`"
                            :value="option.key"
                            :checked="chosen(index) === option.key"
                            :disabled="disabled"
                            @change="choose(index, option.key)"
                        />
                        <span class="learn-tile__text" :lang="question.lang">{{ option.text }}</span>
                    </label>
                </div>
                <p
                    v-if="isDuplicate(index)"
                    :id="`${baseId}-dup-${index}`"
                    class="learn-game__notice"
                    data-testid="match-duplicate"
                >
                    <svg class="learn-icon" viewBox="0 0 24 24" aria-hidden="true" focusable="false">
                        <circle cx="12" cy="12" r="9" fill="none" stroke="currentColor" stroke-width="2" />
                        <path d="M12 7.5v5.5M12 16.2v.3" stroke="currentColor" stroke-width="2.2" />
                    </svg>
                    {{ t('learning.games.matchDuplicate') }}
                </p>
            </fieldset>
        </div>
        <p class="sr-only" aria-live="polite">{{ announcement }}</p>
    </fieldset>
</template>
