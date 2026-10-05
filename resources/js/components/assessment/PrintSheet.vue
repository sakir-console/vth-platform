<script setup lang="ts">
/**
 * One printable A4 sheet (§9.3): a question paper with blank name, roll and
 * date lines, numbered questions with lettered options and answer boxes, or
 * the answer key. The question copy never renders an answer, whatever the
 * items carry. No child data. Nothing prints by itself: print.css only styles
 * the browser's own print.
 */
import '@css/panel/print.css';

import { useI18n } from 'vue-i18n';

import type { PrintItem } from '@/api/assessments';
import { useLocaleFormat } from '@/composables/useLocaleFormat';

const props = withDefaults(
    defineProps<{
        items: PrintItem[];
        copy: 'questions' | 'key';
        title: string;
        lang?: string;
        classLine?: string;
        dateLine?: string;
        /** Blank "নাম" and "রোল" lines on the question copy. */
        rollLine?: boolean;
    }>(),
    { lang: undefined, classLine: '', dateLine: '', rollLine: true },
);

const { t } = useI18n();
const { formatInteger, formatNumber } = useLocaleFormat();

function answerOf(item: PrintItem): string {
    const answer = item.answer;

    if (props.copy !== 'key' || answer === null) {
        return '';
    }

    if (answer.letter !== null) {
        const option = item.options.find((entry) => entry.letter === answer.letter);

        return option ? `${answer.letter} — ${option.text}` : answer.letter;
    }

    if (answer.number !== null) {
        return formatNumber(answer.number, { useGrouping: false, maximumFractionDigits: 3 });
    }

    if (answer.order !== null) {
        return answer.order.join(' → ');
    }

    if (answer.pairs !== null) {
        return answer.pairs.map((pair) => `${pair.left} — ${pair.right}`).join('; ');
    }

    return '';
}
</script>

<template>
    <article class="print-sheet" :class="`print-sheet--${copy}`" :data-copy="copy" data-testid="print-sheet">
        <header class="print-sheet__head">
            <h2 class="print-sheet__title" :lang="lang">{{ title }}</h2>
            <p class="print-sheet__copy">
                {{ copy === 'key' ? t('assessments.print.key') : t('assessments.print.questions') }}
            </p>
            <p v-if="classLine">{{ classLine }}</p>
            <p v-if="dateLine">{{ dateLine }}</p>
            <div v-if="copy === 'questions'" class="print-sheet__lines">
                <span class="print-sheet__line"
                    >{{ t('assessments.print.nameLine') }}: <span class="print-sheet__blank" aria-hidden="true"
                /></span>
                <span v-if="rollLine" class="print-sheet__line"
                    >{{ t('assessments.print.rollLine') }}:
                    <span class="print-sheet__blank print-sheet__blank--short" aria-hidden="true"
                /></span>
                <span v-if="!dateLine" class="print-sheet__line"
                    >{{ t('assessments.print.dateLine') }}:
                    <span class="print-sheet__blank print-sheet__blank--short" aria-hidden="true"
                /></span>
            </div>
        </header>

        <p v-if="items.length === 0">{{ t('assessments.print.empty') }}</p>
        <ol v-else class="print-questions">
            <li v-for="item in items" :key="item.position" class="print-q" data-testid="print-question">
                <p class="print-q__prompt">
                    <span class="print-q__number">{{ formatInteger(item.position) }}.</span>
                    <span v-if="item.sentence" :lang="item.lang"
                        >{{ item.sentence.before }} ______ {{ item.sentence.after }}</span
                    >
                    <span v-else :lang="item.lang">{{ item.prompt }}</span>
                </p>

                <ol v-if="item.options.length > 0" class="print-q__options">
                    <li v-for="option in item.options" :key="option.letter" class="print-q__option">
                        <span class="print-q__letter" dir="ltr">{{ option.letter }}.</span>
                        <span :lang="item.lang">{{ option.text }}</span>
                    </li>
                </ol>

                <template v-if="item.type === 'order' && item.order_items.length > 0">
                    <p class="print-q__hint">{{ t('assessments.print.orderHint') }}</p>
                    <ol class="print-q__items">
                        <li v-for="(text, index) in item.order_items" :key="index">
                            <span class="print-q__square print-q__square--small" aria-hidden="true" />
                            <span :lang="item.lang">{{ text }}</span>
                        </li>
                    </ol>
                </template>

                <template v-if="item.type === 'match' && item.pairs">
                    <p class="print-q__hint">{{ t('assessments.print.matchHint') }}</p>
                    <div class="print-q__pairs">
                        <ol>
                            <li v-for="(text, index) in item.pairs.left" :key="`l${index}`">
                                <span class="print-q__square print-q__square--small" aria-hidden="true" />
                                <span :lang="item.lang">{{ text }}</span>
                            </li>
                        </ol>
                        <ol>
                            <li v-for="(text, index) in item.pairs.right" :key="`r${index}`">
                                <span>{{ formatInteger(index + 1) }}.</span>
                                <span :lang="item.lang">{{ text }}</span>
                            </li>
                        </ol>
                    </div>
                </template>

                <p
                    v-if="copy === 'questions' && (item.type === 'number' || item.options.length > 0)"
                    class="print-q__box"
                >
                    {{ t('assessments.print.answerBox') }}: <span class="print-q__square" aria-hidden="true" />
                </p>
                <p v-if="copy === 'key' && answerOf(item)" class="print-q__answer" data-testid="print-answer">
                    {{ t('assessments.print.answer', { answer: answerOf(item) }) }}
                </p>
            </li>
        </ol>
    </article>
</template>
