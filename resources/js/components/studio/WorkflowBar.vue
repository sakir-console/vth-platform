<script setup lang="ts">
/**
 * The review workflow of a curriculum or lesson version. Only the actions the
 * API lists in `allowed_actions` are offered, each confirmed in a dialog.
 * Transitions act on the saved document: while the editor has unsaved
 * changes, everything except Discard is disabled and the page says why
 * (Submit never saves implicitly). The same holds while the editor is busy with
 * something that a transition would throw away (a PowerPoint file being
 * converted): `blockedReason` says why, in words. The page's `run` performs
 * the request; a failure it rethrows is shown in the dialog.
 */
import '@css/panel/studio.css';

import { computed, ref, useId } from 'vue';
import { useI18n } from 'vue-i18n';

import ConfirmDialog from '@/components/panel/ConfirmDialog.vue';
import FormField from '@/components/panel/FormField.vue';
import PanelAlert from '@/components/panel/PanelAlert.vue';
import { useLocaleFormat } from '@/composables/useLocaleFormat';
import { MESSAGE_MAX, messageLengthValid, studioErrorMessage } from '@/utils/studio';

import StudioStatusBadge from './StudioStatusBadge.vue';

export type StudioTransition = 'submit' | 'request_changes' | 'publish' | 'withdraw' | 'discard' | 'new_version';
export interface TransitionInput {
    message?: string;
    reason?: string | null;
}

const ORDER: readonly StudioTransition[] = [
    'submit',
    'request_changes',
    'publish',
    'withdraw',
    'new_version',
    'discard',
];
const LABELS: Record<StudioTransition, string> = {
    submit: 'studio.actions.submit',
    request_changes: 'studio.actions.requestChanges',
    publish: 'studio.actions.publish',
    withdraw: 'studio.actions.withdraw',
    discard: 'studio.actions.discard',
    new_version: 'studio.actions.newVersion',
};
const DIALOGS: Record<StudioTransition, string> = {
    submit: 'submit',
    request_changes: 'requestChanges',
    publish: 'publish',
    withdraw: 'withdraw',
    discard: 'discard',
    new_version: 'newVersion',
};

const props = withDefaults(
    defineProps<{
        actions: Partial<Record<StudioTransition | 'save', boolean>>;
        status: string;
        isOwn: boolean;
        dirty?: boolean;
        /** Why every action except Discard waits for the editor (empty when nothing does). */
        blockedReason?: string;
        placementImpact?: { lessons_losing_placement: number } | null;
        run: (action: StudioTransition, input: TransitionInput) => Promise<void>;
    }>(),
    { dirty: false, blockedReason: '', placementImpact: null },
);

const { t } = useI18n();
const { formatNumber } = useLocaleFormat();
const saveFirstId = useId();

const open = ref<StudioTransition | null>(null);
const busy = ref(false);
const dialogError = ref('');
const text = ref('');
const fieldError = ref('');

const available = computed(() => ORDER.filter((action) => props.actions[action] === true));

/** The owner may discard a draft without a reason; a reviewer always gives one (§5.1 Discard). */
const reasonRequired = computed(() => !(props.isOwn && props.status === 'draft'));

const needsText = computed(
    () =>
        open.value === 'request_changes' ||
        open.value === 'withdraw' ||
        (open.value === 'discard' && reasonRequired.value),
);
const allowsText = computed(() => needsText.value || open.value === 'discard');

/** What the actions wait for, in words: the editor's work under way, else unsaved changes. */
const waitNote = computed(() =>
    props.blockedReason !== '' ? props.blockedReason : props.dirty ? t('studio.saveFirst') : '',
);

function disabled(action: StudioTransition): boolean {
    return waitNote.value !== '' && action !== 'discard';
}

function start(action: StudioTransition): void {
    open.value = action;
    text.value = '';
    fieldError.value = '';
    dialogError.value = '';
}

function close(): void {
    if (!busy.value) {
        open.value = null;
    }
}

async function confirm(): Promise<void> {
    const action = open.value;

    if (action === null) {
        return;
    }

    const value = text.value.trim();
    fieldError.value = '';

    if (allowsText.value && (needsText.value || value !== '') && !messageLengthValid(value)) {
        fieldError.value = t(
            action === 'request_changes' ? 'studio.dialogs.messageLength' : 'studio.dialogs.reasonLength',
        );

        return;
    }

    const input: TransitionInput =
        action === 'request_changes'
            ? { message: value }
            : action === 'withdraw' || action === 'discard'
              ? { reason: value === '' ? null : value }
              : {};

    busy.value = true;
    dialogError.value = '';

    try {
        await props.run(action, input);
        open.value = null;
    } catch (failure) {
        dialogError.value = studioErrorMessage(failure, t);
    } finally {
        busy.value = false;
    }
}

const dialogTitle = computed(() => (open.value ? t(`studio.dialogs.${DIALOGS[open.value]}.title`) : ''));
const dialogText = computed(() => (open.value ? t(`studio.dialogs.${DIALOGS[open.value]}.text`) : ''));
const fieldLabel = computed(() =>
    open.value === 'request_changes' ? t('studio.dialogs.message') : t('studio.dialogs.reason'),
);
</script>

<template>
    <section class="panel-card studio-workflow" aria-labelledby="studio-workflow-title" data-testid="workflow-bar">
        <div class="studio-workflow__head">
            <h2 id="studio-workflow-title" class="panel-card__title">{{ t('studio.workflow.title') }}</h2>
            <StudioStatusBadge :status="status" />
        </div>

        <PanelAlert v-if="isOwn && status === 'in_review'" tone="info" :message="t('studio.ownVersion')" />

        <template v-if="available.length">
            <p v-if="waitNote" :id="saveFirstId" class="studio-workflow__note" role="status">
                {{ waitNote }}
            </p>
            <div class="p-actions">
                <button
                    v-for="action in available"
                    :key="action"
                    type="button"
                    class="btn btn--sm"
                    :class="action === 'discard' || action === 'withdraw' ? 'btn--ghost' : 'btn--brand'"
                    :disabled="disabled(action)"
                    :aria-describedby="disabled(action) ? saveFirstId : undefined"
                    :data-action="action"
                    @click="start(action)"
                >
                    {{ t(LABELS[action]) }}
                </button>
            </div>
        </template>
        <p v-else class="p-note">{{ t('studio.workflow.noActions') }}</p>

        <ConfirmDialog
            :open="open !== null"
            :title="dialogTitle"
            :text="dialogText"
            :confirm-label="open ? t(LABELS[open]) : ''"
            :busy="busy"
            :danger="open === 'discard' || open === 'withdraw'"
            :error="dialogError"
            @close="close"
            @confirm="confirm"
        >
            <p v-if="open === 'publish' && placementImpact" class="studio-impact" data-testid="placement-impact">
                {{
                    placementImpact.lessons_losing_placement === 0
                        ? t('studio.dialogs.publish.noImpact')
                        : t('studio.dialogs.publish.impact', {
                              count: formatNumber(placementImpact.lessons_losing_placement),
                          })
                }}
            </p>
            <FormField
                v-if="allowsText"
                v-slot="{ id, describedBy, invalid }"
                :label="fieldLabel"
                :hint="t('studio.dialogs.lengthHint')"
                :optional="!needsText"
                :error="fieldError"
            >
                <textarea
                    :id="id"
                    v-model="text"
                    class="p-field__control"
                    name="message"
                    :maxlength="MESSAGE_MAX"
                    :required="needsText"
                    :aria-describedby="describedBy"
                    :aria-invalid="invalid ? 'true' : undefined"
                ></textarea>
            </FormField>
        </ConfirmDialog>
    </section>
</template>
