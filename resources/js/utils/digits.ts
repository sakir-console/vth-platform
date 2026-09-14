/**
 * Bengali ↔ Latin digit conversion.
 *
 * Bengali digits are what a Bangla keyboard produces, so numeric input is
 * normalised to Latin digits before validation, and displayed in Bengali
 * digits when the interface language is Bangla.
 */
const BENGALI_DIGITS = ['০', '১', '২', '৩', '৪', '৫', '৬', '৭', '৮', '৯'] as const;

export function toBengaliDigits(value: string | number): string {
    return String(value).replace(/[0-9]/g, (digit) => BENGALI_DIGITS[Number(digit)] ?? digit);
}

export function toLatinDigits(value: string): string {
    return value.replace(/[০-৯]/g, (digit) => String(BENGALI_DIGITS.indexOf(digit as (typeof BENGALI_DIGITS)[number])));
}

/** Keep only digits, accepting both Bengali and Latin input. */
export function digitsOnly(value: string): string {
    return toLatinDigits(value).replace(/\D/g, '');
}
