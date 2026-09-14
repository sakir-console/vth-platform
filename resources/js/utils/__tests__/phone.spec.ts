import { describe, expect, it } from 'vitest';

import { digitsOnly, toBengaliDigits, toLatinDigits } from '../digits';
import { normaliseBdMobile, validateBdMobile } from '../phone';

describe('digits', () => {
    it('converts between Latin and Bengali digits', () => {
        expect(toBengaliDigits('0123456789')).toBe('০১২৩৪৫৬৭৮৯');
        expect(toBengaliDigits(2026)).toBe('২০২৬');
        expect(toLatinDigits('০১২৩৪৫৬৭৮৯')).toBe('0123456789');
    });

    it('keeps only digits, from either script', () => {
        expect(digitsOnly('+৮৮০ ১৭-12 ab')).toBe('8801712');
    });
});

describe('Bangladeshi mobile numbers', () => {
    it.each([
        ['1712345678', '1712345678'],
        ['01712345678', '1712345678'],
        ['+8801712345678', '1712345678'],
        ['8801712345678', '1712345678'],
        ['০১৭১২৩৪৫৬৭৮', '1712345678'],
        ['+৮৮০ ১৭১২-৩৪৫৬৭৮', '1712345678'],
        ['17 1234 5678', '1712345678'],
    ])('normalises %s', (input, expected) => {
        expect(normaliseBdMobile(input)).toBe(expected);
    });

    it.each([
        ['', 'required'],
        ['171234567', 'tooShort'],
        ['17123456789', 'tooLong'],
        ['2712345678', 'prefix'],
        ['1712345678', null],
    ])('validates %s as %s', (national, expected) => {
        expect(validateBdMobile(national)).toBe(expected);
    });
});
