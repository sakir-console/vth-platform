<script setup lang="ts">
/**
 * "I didn't understand" (L7) and "Got it? Then show me" (L8), or "I've read
 * it" for a lesson without questions (§10.5). While a write is pending every
 * button is disabled. "I've read it" stays `aria-disabled` (focusable,
 * described by the reading hint) until the minimum reading time has passed;
 * a press before then does nothing.
 */
import '@css/panel/learning.css';

import { useId } from 'vue';
import { useI18n } from 'vue-i18n';

const props = withDefaults(
    defineProps<{
        hasQuestions: boolean;
        pending?: boolean;
        readReady?: boolean;
        /** The end card's copy carries no test ids, so each pinned id stays unique on the page. */
        copy?: boolean;
    }>(),
    { pending: false, readReady: true, copy: false },
);
const emit = defineEmits<{ explainAgain: []; showMe: []; finishReading: [] }>();

const { t } = useI18n();
const readHintId = useId();

function finish(): void {
    if (props.readReady && !props.pending) {
        emit('finishReading');
    }
}
</script>

<template>
    <div class="learn-explain-bar">
        <button
            type="button"
            class="btn btn--ghost learn-action"
            :data-testid="copy ? undefined : 'explain-again'"
            :disabled="pending"
            :aria-disabled="pending ? 'true' : undefined"
            @click="emit('explainAgain')"
        >
            {{ t('learning.player.explainAgain') }}
        </button>
        <button
            v-if="hasQuestions"
            type="button"
            class="btn btn--brand learn-action"
            :data-testid="copy ? undefined : 'show-me'"
            :disabled="pending"
            :aria-disabled="pending ? 'true' : undefined"
            @click="emit('showMe')"
        >
            {{ t('learning.player.showMe') }}
        </button>
        <template v-else>
            <button
                type="button"
                class="btn btn--brand learn-action"
                :data-testid="copy ? undefined : 'finish-reading'"
                :disabled="pending"
                :aria-disabled="pending || !readReady ? 'true' : undefined"
                :aria-describedby="readReady ? undefined : readHintId"
                @click="finish"
            >
                {{ t('learning.player.finishReading') }}
            </button>
            <span v-if="!readReady" :id="readHintId" class="learn-explain-bar__hint">{{
                t('learning.player.readWait')
            }}</span>
        </template>
    </div>
</template>
