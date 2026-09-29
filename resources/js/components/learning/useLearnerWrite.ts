import { ref } from 'vue';
import { useI18n } from 'vue-i18n';

import { newSubmissionKey } from '@/utils/guardians';
import { isStaleLearnerWrite, learningErrorMessage } from '@/utils/learning';

export type WriteOutcome<T> = { ok: true; value: T } | { ok: false; error: unknown; stale: boolean };

/**
 * One pending flag for a learner's writes (§10.5 "Pending writes"): while a
 * request is in flight every write control is disabled and a second
 * activation sends nothing. Each user action has one `request_key`, reused
 * when the same action is retried after a failure and dropped once it
 * succeeds. A refusal that only an out-of-date screen can meet is reported
 * as `stale`, with its gentle note in `note` (shown in `role="status"`);
 * any other failure fills `error` (shown in `role="alert"`).
 */
export function useLearnerWrite() {
    const { t } = useI18n();
    const pending = ref(false);
    const error = ref('');
    const note = ref('');
    const keys = new Map<string, string>();

    function keyFor(action: string): string {
        let key = keys.get(action);

        if (key === undefined) {
            key = newSubmissionKey();
            keys.set(action, key);
        }

        return key;
    }

    async function write<T>(action: string, send: (requestKey: string) => Promise<T>): Promise<WriteOutcome<T> | null> {
        if (pending.value) {
            return null;
        }

        pending.value = true;
        error.value = '';
        note.value = '';

        try {
            const value = await send(keyFor(action));
            keys.delete(action);

            return { ok: true, value };
        } catch (failure) {
            const stale = isStaleLearnerWrite(failure);

            if (stale) {
                // The screen is reloaded; its next actions are new ones.
                keys.clear();
                note.value = learningErrorMessage(failure, t);
            } else {
                error.value = learningErrorMessage(failure, t);
            }

            return { ok: false, error: failure, stale };
        } finally {
            pending.value = false;
        }
    }

    function clearMessages(): void {
        error.value = '';
        note.value = '';
    }

    return { pending, error, note, write, clearMessages };
}
