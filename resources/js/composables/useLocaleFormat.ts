import { computed } from 'vue';
import { useI18n } from 'vue-i18n';

import { type AppLocale, DEFAULT_LOCALE, isSupportedLocale, LOCALE_TAGS } from '@/i18n';
import { toBengaliDigits } from '@/utils/digits';

/**
 * Locale-aware numbers: Bengali digits and Bangladeshi grouping in Bangla
 * (৳১,১৮৮), Latin digits in English (৳1,188).
 */
export function useLocaleFormat() {
    const { locale } = useI18n();

    const current = computed<AppLocale>(() => (isSupportedLocale(locale.value) ? locale.value : DEFAULT_LOCALE));

    function formatNumber(value: number, options: Intl.NumberFormatOptions = {}): string {
        return new Intl.NumberFormat(LOCALE_TAGS[current.value].intl, options).format(value);
    }

    /** Zero-padded integer without grouping, e.g. question "০১" or a year. */
    function formatInteger(value: number, minimumIntegerDigits = 1): string {
        return formatNumber(value, { minimumIntegerDigits, useGrouping: false, maximumFractionDigits: 0 });
    }

    /** Localize the digits inside a preformatted string such as "19:45". */
    function formatDigits(value: string): string {
        return current.value === 'bn' ? toBengaliDigits(value) : value;
    }

    return { locale: current, formatNumber, formatInteger, formatDigits };
}
