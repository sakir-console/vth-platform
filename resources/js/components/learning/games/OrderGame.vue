<script setup lang="ts">
/**
 * "Put them in order" (§10.5): an ordered list of cards, each with "earlier"
 * and "later" buttons and an announcement after each move. A button that
 * cannot act is `aria-disabled` (never `disabled`), so it keeps focus and
 * does nothing; after a move, focus stays on the same button of the moved
 * card, or moves to its other button when the pressed one is now at an edge
 * (2.4.3). No dragging.
 */
import '@css/panel/learning.css';

import { computed, nextTick, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';

import type { CheckQuestionView } from '@/api/learning';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

const props = defineProps<{ question: CheckQuestionView; modelValue: number[]; disabled?: boolean }>();
const emit = defineEmits<{ 'update:modelValue': [value: number[]] }>();

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();
const baseId = useId();
const announcement = ref('');
const list = ref<HTMLElement | null>(null);

const cards = computed(() =>
    props.modelValue
        .map((key) => props.question.items.find((item) => item.key === key))
        .filter((item): item is NonNullable<typeof item> => item !== undefined),
);

type Direction = 'earlier' | 'later';

function move(index: number, direction: Direction): void {
    const target = direction === 'earlier' ? index - 1 : index + 1;

    if (props.disabled || target < 0 || target >= props.modelValue.length) {
        return;
    }

    const next = [...props.modelValue];
    const [key] = next.splice(index, 1);
    next.splice(target, 0, key!);
    emit('update:modelValue', next);

    const text = cards.value[index]?.text ?? '';
    announcement.value = t('learning.games.orderMoved', { item: text, position: formatInteger(target + 1) });

    // The pressed button keeps focus unless it is now at an edge, where the card's other button takes it.
    const atEdge = direction === 'earlier' ? target === 0 : target === next.length - 1;
    const focusDirection: Direction = atEdge ? (direction === 'earlier' ? 'later' : 'earlier') : direction;

    void nextTick(() => {
        list.value?.querySelector<HTMLElement>(`[data-key="${key}"] [data-move="${focusDirection}"]`)?.focus();
    });
}
</script>

<template>
    <fieldset class="learn-game" data-testid="game-order">
        <legend class="learn-game__prompt" :lang="question.lang">{{ question.prompt }}</legend>
        <p class="learn-game__hint">{{ t('learning.games.order') }}</p>
        <ol ref="list" class="learn-order">
            <li
                v-for="(card, index) in cards"
                :key="card.key"
                class="learn-order__card"
                :data-key="card.key"
                data-testid="order-card"
            >
                <span class="learn-order__position" aria-hidden="true">{{ formatInteger(index + 1) }}</span>
                <span :id="`${baseId}-${card.key}`" class="learn-order__text" :lang="question.lang">{{
                    card.text
                }}</span>
                <span class="learn-order__moves">
                    <button
                        type="button"
                        class="btn btn--ghost learn-move"
                        data-move="earlier"
                        :aria-disabled="index === 0 || disabled ? 'true' : undefined"
                        :aria-describedby="`${baseId}-${card.key}`"
                        @click="move(index, 'earlier')"
                    >
                        {{ t('learning.games.moveEarlier') }}
                    </button>
                    <button
                        type="button"
                        class="btn btn--ghost learn-move"
                        data-move="later"
                        :aria-disabled="index === cards.length - 1 || disabled ? 'true' : undefined"
                        :aria-describedby="`${baseId}-${card.key}`"
                        @click="move(index, 'later')"
                    >
                        {{ t('learning.games.moveLater') }}
                    </button>
                </span>
            </li>
        </ol>
        <p class="sr-only" aria-live="polite">{{ announcement }}</p>
    </fieldset>
</template>
