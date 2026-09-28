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

    it('keeps the input and its buttons on one row, with the hint and error below it', async () => {
        const wrapper = mountSearch(28);
        const row = wrapper.get('[data-testid="page-search-row"]');
        const input = wrapper.get('input');

        // The label names the input; the buttons sit next to the input, not next to the hint.
        expect(wrapper.get('label').attributes('for')).toBe(input.attributes('id'));
        expect(wrapper.get('label').text()).toBe('Textbook page');
        expect(row.findAll('input, button').map((element) => element.element.tagName)).toEqual([
            'INPUT',
            'BUTTON',
            'BUTTON',
        ]);
        expect(row.find('.p-field__hint').exists()).toBe(false);
        const [hintId, errorId] = input.attributes('aria-describedby')!.split(' ');
        expect(wrapper.get(`#${hintId}`).classes()).toContain('p-field__hint');
        expect(wrapper.get(`#${errorId}`).classes()).toContain('p-field__error');

        // Without a searched page the layout is the same, only the clear button is absent.
        expect(mountSearch().get('[data-testid="page-search-row"]').findAll('button')).toHaveLength(1);
    });

    it('treats an empty search as showing every page', async () => {
        const wrapper = mountSearch();

        await wrapper.get('form').trigger('submit');

        expect(wrapper.emitted('search')).toEqual([[null]]);
    });
});
