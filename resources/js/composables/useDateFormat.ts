import { useI18n } from 'vue-i18n';

import { DEFAULT_LOCALE, isSupportedLocale, LOCALE_TAGS } from '@/i18n';

/**
 * Dates from the API are ISO 8601 in UTC; they are shown in Bangladesh time
 * with Bengali digits in Bangla. File sizes use the same number locale and a
 * unit worded in the interface language ("৮ কিলোবাইট", "8 KB").
 * Bangla times use the 24-hour clock: the bn locale data has no Bangla
 * day-period words, so a 12-hour Bangla time would end in an English "PM".
 */
export function useDateFormat() {
    const { locale, t } = useI18n();

    const current = () => (isSupportedLocale(locale.value) ? locale.value : DEFAULT_LOCALE);
    const tag = () => LOCALE_TAGS[current()].intl;

    function formatDateTime(value: string | null | undefined): string {
        if (!value) {
            return '';
        }

        return new Intl.DateTimeFormat(tag(), {
            dateStyle: 'medium',
            timeStyle: 'short',
            timeZone: 'Asia/Dhaka',
            ...(current() === 'bn' ? { hourCycle: 'h23' as const } : {}),
        }).format(new Date(value));
    }

    function formatDate(value: string | null | undefined): string {
        if (!value) {
            return '';
        }

        return new Intl.DateTimeFormat(tag(), { dateStyle: 'medium', timeZone: 'Asia/Dhaka' }).format(new Date(value));
    }

    function formatFileSize(bytes: number): string {
        const number = (value: number, digits: number) =>
            new Intl.NumberFormat(tag(), { maximumFractionDigits: digits }).format(value);

        if (bytes >= 1024 * 1024) {
            return t('fileSize.megabytes', { size: number(bytes / (1024 * 1024), 1) });
        }

        return t('fileSize.kilobytes', { size: number(Math.max(1, Math.round(bytes / 1024)), 0) });
    }

    return { formatDateTime, formatDate, formatFileSize };
}
