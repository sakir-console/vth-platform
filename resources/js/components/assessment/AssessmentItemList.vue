<script setup lang="ts">
/**
 * The ordered questions of a draft check (§9.3): move up and move down
 * buttons (never drag only), remove, and "নতুন সংস্করণ নিন" on an item whose
 * question has a newer placed version. Focus follows the moved question and
 * the new position is announced. Read-only once the check is published.
 */
import '@css/panel/assessments.css';

import { nextTick, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';

import { useLocaleFormat } from '@/composables/useLocaleFormat';
import type { DraftItem } from '@/utils/assessments';

import BankQuestionCard from './BankQuestionCard.vue';

withDefaults(defineProps<{ editable?: boolean }>(), { editable: true });

const items = defineModel<DraftItem[]>('items', { required: true });
const emit = defineEmits<{ replace: [index: number] }>();

const { t } = useI18n();
const { formatInteger } = useLocaleFormat();
const listId = useId();
const announcement = ref('');
const list = ref<HTMLElement | null>(null);

async function move(index: number, step: -1 | 1): Promise<void> {
    const target = index + step;

    if (target < 0 || target >= items.value.length) {
        return;
    }

    const next = [...items.value];
    const [moved] = next.splice(index, 1);
    next.splice(target, 0, moved!);
    items.value = next;
    announcement.value = t('assessments.builder.moved', { position: formatInteger(target + 1) });

    await nextTick();
    // Keep focus on the same control of the moved question; at an edge, on the one still usable.
    const entry = list.value?.querySelectorAll<HTMLElement>('[data-item-entry]')[target];
    const wanted = entry?.querySelector<HTMLButtonElement>(`[data-move="${step}"]:not(:disabled)`);
    (wanted ?? entry?.querySelector<HTMLButtonElement>('[data-move]:not(:disabled)'))?.focus();
}

function remove(index: number): void {
    items.value = items.value.filter((_, position) => position !== index);
    announcement.value = '';
}
</script>

<template>
    <div class="check-section" data-testid="assessment-items">
        <p v-if="items.length === 0" class="p-empty">{{ t('assessments.builder.itemsEmpty') }}</p>
        <ol v-else :id="listId" ref="list" class="item-list">
            <li
                v-for="(item, index) in items"
                :key="item.question.question_id"
                class="item-list__entry"
                data-item-entry
                data-testid="assessment-item"
            >
                <BankQuestionCard :question="item.question" heading-level="h4">
                    <template #head>
                        <span class="item-list__position">{{
                            t('assessments.builder.itemPosition', { position: formatInteger(index + 1) })
                        }}</span>
                    </template>
                    <p v-if="item.voided" class="bank-card__note" role="note">{{ t('assessments.builder.voided') }}</p>
                    <p v-else-if="item.outdated" class="bank-card__note" role="note">
                        {{ t('assessments.builder.outdated') }}
                    </p>
                    <div v-if="editable" class="item-list__controls">
                        <button
                            type="button"
                            class="btn btn--ghost btn--sm"
                            data-move="-1"
                            :disabled="index === 0"
                            :aria-label="t('assessments.builder.moveUpLabel', { position: formatInteger(index + 1) })"
                            @click="move(index, -1)"
                        >
                            <span aria-hidden="true">↑</span> {{ t('assessments.builder.moveUp') }}
                        </button>
                        <button
                            type="button"
                            class="btn btn--ghost btn--sm"
                            data-move="1"
                            :disabled="index === items.length - 1"
                            :aria-label="t('assessments.builder.moveDownLabel', { position: formatInteger(index + 1) })"
                            @click="move(index, 1)"
                        >
                            <span aria-hidden="true">↓</span> {{ t('assessments.builder.moveDown') }}
                        </button>
                        <button
                            type="button"
                            class="btn btn--ghost btn--sm"
                            :aria-label="t('assessments.builder.removeLabel', { position: formatInteger(index + 1) })"
                            data-testid="item-remove"
                            @click="remove(index)"
                        >
                            {{ t('assessments.builder.remove') }}
                        </button>
                        <button
                            v-if="item.outdated && item.current_question_id"
                            type="button"
                            class="btn btn--brand btn--sm"
                            data-testid="item-replace"
                            @click="emit('replace', index)"
                        >
                            {{ t('assessments.builder.useNewVersion') }}
                        </button>
                    </div>
                </BankQuestionCard>
            </li>
        </ol>
        <p class="sr-only" role="status" aria-live="polite">{{ announcement }}</p>
    </div>
</template>
