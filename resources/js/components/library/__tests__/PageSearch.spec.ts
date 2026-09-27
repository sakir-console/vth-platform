import { describe, expect, it } from 'vitest';

import PageSearch from '@/components/library/PageSearch.vue';
import { mountWithApp } from '@/test-utils/mount';

function mountSearch(modelValue: number | null = null, locale: 'bn' | 'en' = 'en') {
    return mountWithApp(PageSearch, { locale, props: { modelValue } }).wrapper;
}

describe('PageSearch', () => {
    it('accepts Bengali digits and searches with the Latin page number', async () => {
        const wrapper = mountSearch();

        await wrapper.get('input[name="textbook_page"]').setValue('২৮');
        await wrapper.get('form').trigger('submit');

        expect(wrapper.emitted('search')).toEqual([[28]]);
    });

    it('accepts mixed digits and surrounding spaces', async () => {
        const wrapper = mountSearch();

        await wrapper.get('input').setValue(' 1০৫ ');
        await wrapper.get('form').trigger('submit');

        expect(wrapper.emitted('search')).toEqual([[105]]);
    });

    it('refuses anything that is not a page from 1 to 999, with the error linked to the field', async () => {
        const wrapper = mountSearch();

        for (const value of ['০', 'abc', '২৮ক', '1000']) {
            await wrapper.get('input').setValue(value);
            await wrapper.get('form').trigger('submit');
        }

        expect(wrapper.emitted('search')).toBeUndefined();
        const input = wrapper.get('input');
        expect(input.attributes('aria-invalid')).toBe('true');
        const errorId = input.attributes('aria-describedby')!.split(' ').at(-1)!;
        expect(wrapper.get(`#${errorId}`).text()).toBe('Enter a page number between 1 and 999.');
    });

    it('shows the searched page in the interface digits and clears the search', async () => {
        const wrapper = mountSearch(28, 'bn');

        expect((wrapper.get('input').element as HTMLInputElement).value).toBe('২৮');

        await wrapper
            .findAll('button')
            .find((button) => button.text() === 'সব পৃষ্ঠা দেখুন')!
            .trigger('click');

        expect(wrapper.emitted('search')).toEqual([[null]]);
    });

    it('treats an empty search as showing every page', async () => {
        const wrapper = mountSearch();

        await wrapper.get('form').trigger('submit');

        expect(wrapper.emitted('search')).toEqual([[null]]);
    });
});
