import { digitsOnly } from './digits';

/**
 * Bangladeshi mobile number handling, mirroring the approved login design.
 * The server re-validates every number (Phase 1C); this is for immediate
 * feedback only.
 */
export const BD_NATIONAL_LENGTH = 10;

export type BdMobileError = 'required' | 'tooShort' | 'tooLong' | 'prefix';

/** Strip a pasted country code (880) or a local leading 0. */
export function normaliseBdMobile(raw: string): string {
    let digits = digitsOnly(raw);

    if (digits.startsWith('880')) {
        digits = digits.slice(3);
    }

    if (digits.startsWith('0')) {
        digits = digits.slice(1);
    }

    return digits;
}

export function validateBdMobile(national: string): BdMobileError | null {
    if (national === '') {
        return 'required';
    }

    if (national.length < BD_NATIONAL_LENGTH) {
        return 'tooShort';
    }

    if (national.length > BD_NATIONAL_LENGTH) {
        return 'tooLong';
    }

    if (!national.startsWith('1')) {
        return 'prefix';
    }

    return null;
}
