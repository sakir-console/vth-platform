import type { Me } from '@/api/auth';
import type { GuardianAccountInput, GuardianRelationship } from '@/api/guardians';

type Translate = (key: string, values?: Record<string, unknown>) => string;

export interface GuardianAccountDraft {
    display_name: string;
    phone: string;
    email: string;
    relationship: GuardianRelationship | '';
}

export function emptyGuardianDraft(): GuardianAccountDraft {
    return { display_name: '', phone: '', email: '', relationship: '' };
}

/** Checks the browser can make before calling the API, keyed like the server's guardian.* errors. */
export function guardianDraftErrors(draft: GuardianAccountDraft, t: Translate): Record<string, string> {
    const errors: Record<string, string> = {};

    if (draft.display_name.trim() === '') {
        errors['guardian.display_name'] = t('guardians.accounts.required');
    }

    if (draft.phone.trim() === '' && draft.email.trim() === '') {
        errors['guardian.phone'] = t('guardians.accounts.identifierRequired');
    }

    if (draft.relationship === '') {
        errors['guardian.relationship'] = t('guardians.enrol.relationshipRequired');
    }

    return errors;
}

export function guardianPayload(draft: GuardianAccountDraft): GuardianAccountInput {
    return {
        display_name: draft.display_name.trim(),
        phone: draft.phone.trim() || null,
        email: draft.email.trim() || null,
        relationship: draft.relationship as GuardianRelationship,
    };
}

/**
 * A random version 4 UUID for idempotent submissions. crypto.randomUUID is
 * limited to secure contexts, so getRandomValues is the fallback.
 */
export function newSubmissionKey(): string {
    if (typeof crypto.randomUUID === 'function') {
        return crypto.randomUUID();
    }

    const bytes = crypto.getRandomValues(new Uint8Array(16));
    bytes[6] = (bytes[6]! & 0x0f) | 0x40;
    bytes[8] = (bytes[8]! & 0x3f) | 0x80;
    const hex = Array.from(bytes, (byte) => byte.toString(16).padStart(2, '0')).join('');

    return `${hex.slice(0, 8)}-${hex.slice(8, 12)}-${hex.slice(12, 16)}-${hex.slice(16, 20)}-${hex.slice(20)}`;
}

/**
 * Whether to offer the guardian panel: the Guardian role, or anything waiting
 * there (an invitation or an application). Navigation only; the API authorises.
 */
export function offersGuardianPanel(user: Me | null): boolean {
    if (user === null) {
        return false;
    }

    const guardian = user.guardian;

    return (
        user.contexts.some((context) => context.type === 'guardian') ||
        (guardian?.pending_invitations ?? 0) > 0 ||
        (guardian?.student_applications ?? 0) > 0 ||
        (guardian?.open_link_requests ?? 0) > 0
    );
}
