<script setup lang="ts">
/**
 * Shows a server-generated temporary password once. The value is held only
 * by the parent page until this dialog closes: it is never put in the URL,
 * browser storage or application state. Closing requires confirming that the
 * password was handed over; focus stays inside the dialog while it is open.
 */
import { computed, ref, toRef, useId, watch } from 'vue';
import { useI18n } from 'vue-i18n';

import type { TemporaryCredentials } from '@/api/instructors';
import { useDateFormat } from '@/composables/useDateFormat';
import { useFocusTrap } from '@/composables/useFocusTrap';

import PanelAlert from './PanelAlert.vue';

const props = defineProps<{ credentials: TemporaryCredentials | null; name: string }>();
const emit = defineEmits<{ close: [] }>();

const { t } = useI18n();
const { formatDateTime } = useDateFormat();

const dialog = ref<HTMLElement | null>(null);
const open = computed(() => props.credentials !== null);
const acknowledged = ref(false);
const copied = ref<'idle' | 'copied' | 'failed'>('idle');
const titleId = useId();
const textId = useId();

useFocusTrap(dialog, toRef(open));

watch(open, (isOpen) => {
    if (isOpen) {
        acknowledged.value = false;
        copied.value = 'idle';
    }
});

const copyStatus = computed(() =>
    copied.value === 'copied'
        ? t('instructors.credentials.copied')
        : copied.value === 'failed'
          ? t('instructors.credentials.copyFailed')
          : '',
);

async function copy(): Promise<void> {
    try {
        await navigator.clipboard.writeText(props.credentials?.temporary_password ?? '');
        copied.value = 'copied';
    } catch {
        copied.value = 'failed';
    }
}

function close(): void {
    if (acknowledged.value) {
        emit('close');
    }
}

function onKeydown(event: KeyboardEvent): void {
    if (event.key === 'Escape') {
        close();
    }
}
</script>

<template>
    <div v-if="credentials" class="p-dialog-backdrop" @keydown="onKeydown">
        <div
            ref="dialog"
            class="p-dialog"
            role="dialog"
            aria-modal="true"
            :aria-labelledby="titleId"
            :aria-describedby="textId"
            data-testid="temporary-password-dialog"
        >
            <h2 :id="titleId" class="p-dialog__title">{{ t('instructors.credentials.title') }}</h2>
            <p :id="textId">{{ t('instructors.credentials.text', { name }) }}</p>

            <dl class="p-facts p-secret">
                <div>
                    <dt>{{ t('instructors.credentials.passwordLabel') }}</dt>
                    <dd>
                        <code class="p-secret__value" dir="ltr" translate="no">{{
                            credentials.temporary_password
                        }}</code>
                    </dd>
                </div>
                <div>
                    <dt>{{ t('instructors.credentials.expiresLabel') }}</dt>
                    <dd>{{ formatDateTime(credentials.expires_at) }}</dd>
                </div>
            </dl>

            <PanelAlert tone="warning" :message="t('instructors.credentials.handover')" />

            <div class="p-actions">
                <button type="button" class="btn btn--ghost btn--sm" @click="copy">
                    {{ t('instructors.credentials.copy') }}
                </button>
                <span class="p-note" role="status">{{ copyStatus }}</span>
            </div>

            <label class="p-check">
                <input v-model="acknowledged" type="checkbox" name="credentials_recorded" />
                <span>{{ t('instructors.credentials.acknowledge') }}</span>
            </label>

            <div class="p-actions">
                <button type="button" class="btn btn--brand" :disabled="!acknowledged" @click="close">
                    {{ t('instructors.credentials.done') }}
                </button>
            </div>
        </div>
    </div>
</template>
