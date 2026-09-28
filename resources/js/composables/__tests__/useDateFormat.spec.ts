import { describe, expect, it } from 'vitest';
import { defineComponent, h } from 'vue';

import type { AppLocale } from '@/i18n';
import { mountWithApp } from '@/test-utils/mount';

import { useDateFormat } from '../useDateFormat';

function format(locale: AppLocale, value: string): { dateTime: string; date: string } {
    let result = { dateTime: '', date: '' };
    const Probe = defineComponent({
        setup() {
            const { formatDateTime, formatDate } = useDateFormat();
            result = { dateTime: formatDateTime(value), date: formatDate(value) };

            return () => h('div');
        },
    });

    mountWithApp(Probe, { locale });

    return result;
}

describe('useDateFormat', () => {
    // 09:05 UTC is 15:05 in Dhaka.
    const afternoon = '2026-09-27T09:05:00Z';

    it('shows Bangla times on the 24-hour clock with no English day period', () => {
        const { dateTime } = format('bn', afternoon);

        expect(dateTime).toContain('১৫:০৫');
        expect(dateTime).not.toMatch(/[A-Za-z]/);
    });

    it('keeps the English 12-hour time', () => {
        expect(format('en', afternoon).dateTime).toMatch(/3:05\s?PM$/);
    });

    it('formats dates in Bangladesh time', () => {
        expect(format('bn', '2026-09-27T20:00:00Z').date).toContain('২৮');
        expect(format('en', '2026-09-27T20:00:00Z').date).toContain('28');
    });

    it('words file sizes in the interface language: a Bangla unit with Bengali digits, KB and MB in English', () => {
        const sizes = (locale: AppLocale) => {
            let result: string[] = [];
            const Probe = defineComponent({
                setup() {
                    const { formatFileSize } = useDateFormat();
                    result = [formatFileSize(8 * 1024), formatFileSize(100), formatFileSize(2.5 * 1024 * 1024)];

                    return () => h('div');
                },
            });

            mountWithApp(Probe, { locale });

            return result;
        };

        expect(sizes('bn')).toEqual(['৮ কিলোবাইট', '১ কিলোবাইট', '২.৫ মেগাবাইট']);
        expect(sizes('en')).toEqual(['8 KB', '1 KB', '2.5 MB']);
    });
});
