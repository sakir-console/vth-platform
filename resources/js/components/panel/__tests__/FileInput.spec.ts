import { describe, expect, it, vi } from 'vitest';
import { defineComponent, h, ref } from 'vue';

import FileInput from '@/components/panel/FileInput.vue';
import FormField from '@/components/panel/FormField.vue';
import type { AppLocale } from '@/i18n';
import { mountWithApp } from '@/test-utils/mount';

function mountField(locale: AppLocale = 'bn') {
    const chosen = ref<File | null>(null);
    const control = ref<InstanceType<typeof FileInput> | null>(null);
    const Field = defineComponent({
        setup() {
            return () =>
                h(
                    FormField,
                    { label: 'ফাইল', hint: 'PNG বা MP3' },
                    {
                        default: (slot: { id: string; describedBy: string; invalid: boolean }) =>
                            h(FileInput, {
                                ref: control,
                                id: slot.id,
                                name: 'file',
                                accept: '.png',
                                describedBy: slot.describedBy,
                                invalid: slot.invalid,
                                onChange: (file: File | null) => (chosen.value = file),
                            }),
                    },
                );
        },
    });

    const { wrapper } = mountWithApp(Field, { locale, attachTo: document.body });

    return { wrapper, chosen, control };
}

describe('FileInput', () => {
    it('shows a localized button and empty state instead of the browser control text', () => {
        const { wrapper } = mountField('bn');

        expect(wrapper.get('.p-file__button').text()).toBe('ফাইল বেছে নিন');
        expect(wrapper.get('[data-testid="file-name"]').text()).toBe('কোনো ফাইল বেছে নেওয়া হয়নি');
        wrapper.unmount();
    });

    it('keeps the native input as the focusable, labelled control and hides the visual button', () => {
        const { wrapper } = mountField('en');
        const input = wrapper.get('input[type="file"]');
        const button = wrapper.get('.p-file__button');

        expect(wrapper.get('label').attributes('for')).toBe(input.attributes('id'));
        expect(input.attributes('tabindex')).toBeUndefined();
        expect(button.attributes('aria-hidden')).toBe('true');
        expect(button.attributes('tabindex')).toBe('-1');

        const described = input.attributes('aria-describedby')?.split(' ') ?? [];
        const texts = described.map((id) => document.getElementById(id)?.textContent ?? '');
        expect(texts).toContain('No file chosen');
        expect(texts).toContain('PNG বা MP3');
        wrapper.unmount();
    });

    it('opens the picker from the button, shows the chosen file name and clears it', async () => {
        const { wrapper, chosen, control } = mountField('en');
        const input = wrapper.get('input[type="file"]');
        const click = vi.spyOn(input.element as HTMLInputElement, 'click').mockImplementation(() => undefined);

        await wrapper.get('.p-file__button').trigger('click');
        expect(click).toHaveBeenCalledOnce();

        const file = new File([new Uint8Array(1)], 'apples.png');
        Object.defineProperty(input.element, 'files', { value: [file], configurable: true });
        await input.trigger('change');

        expect(chosen.value).toBe(file);
        expect(wrapper.get('[data-testid="file-name"]').text()).toBe('apples.png');

        control.value?.clear();
        await wrapper.vm.$nextTick();
        expect(wrapper.get('[data-testid="file-name"]').text()).toBe('No file chosen');
        wrapper.unmount();
    });
});
