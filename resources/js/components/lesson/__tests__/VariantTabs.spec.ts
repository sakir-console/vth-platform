import type { VueWrapper } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';
import { nextTick } from 'vue';

import LessonView from '@/components/lesson/LessonView.vue';
import { blocksVariant, makeDelivery } from '@/test-utils/library';
import { mountWithApp } from '@/test-utils/mount';

function threeVariants() {
    const delivery = makeDelivery();
    const [primary, drawing] = delivery.variants;

    return makeDelivery({
        variants: [primary!, drawing!, blocksVariant('small_steps', [primary!.blocks[2]!])],
    });
}

function selected(wrapper: VueWrapper): string {
    return wrapper.get('[role="tab"][aria-selected="true"]').text();
}

async function press(wrapper: VueWrapper, key: string): Promise<void> {
    await wrapper.get('[role="tab"][aria-selected="true"]').trigger('keydown', { key });
    await nextTick();
    await nextTick();
}

describe('VariantTabs', () => {
    it('follows the ARIA tabs pattern with one tab stop', () => {
        const { wrapper } = mountWithApp(LessonView, {
            locale: 'en',
            props: { delivery: threeVariants() },
            attachTo: document.body,
        });
        const tabs = wrapper.findAll('[role="tab"]');

        expect(wrapper.get('[role="tablist"]').attributes('aria-label')).toBe('Ways of explaining');
        expect(tabs.map((tab) => tab.attributes('tabindex'))).toEqual(['0', '-1', '-1']);

        for (const tab of tabs) {
            const panel = document.getElementById(tab.attributes('aria-controls')!);
            expect(panel?.getAttribute('role')).toBe('tabpanel');
            expect(panel?.getAttribute('aria-labelledby')).toBe(tab.attributes('id'));
        }

        const visible = wrapper
            .findAll('[role="tabpanel"]')
            .filter((panel) => panel.attributes('hidden') === undefined);
        expect(visible).toHaveLength(1);
        wrapper.unmount();
    });

    it('moves with the arrow keys, wraps around, and jumps with Home and End', async () => {
        const { wrapper } = mountWithApp(LessonView, {
            locale: 'en',
            props: { delivery: threeVariants() },
            attachTo: document.body,
        });

        await press(wrapper, 'ArrowRight');
        expect(selected(wrapper)).toBe('With drawings');
        expect(document.activeElement?.textContent?.trim()).toBe('With drawings');
        expect(wrapper.get('[role="tab"][aria-selected="true"]').attributes('tabindex')).toBe('0');
        const drawingPanel = document.getElementById(
            wrapper.get('[role="tab"][aria-selected="true"]').attributes('aria-controls')!,
        );
        expect(drawingPanel?.hasAttribute('hidden')).toBe(false);
        expect(drawingPanel?.querySelector('img')?.getAttribute('alt')).toBe('আঁকা ছবি');

        await press(wrapper, 'End');
        expect(selected(wrapper)).toBe('In small steps');

        await press(wrapper, 'ArrowRight');
        expect(selected(wrapper)).toBe('Main explanation');

        await press(wrapper, 'ArrowLeft');
        expect(selected(wrapper)).toBe('In small steps');

        await press(wrapper, 'Home');
        expect(selected(wrapper)).toBe('Main explanation');
        expect(document.activeElement?.textContent?.trim()).toBe('Main explanation');

        await press(wrapper, 'Tab');
        expect(selected(wrapper)).toBe('Main explanation');
        wrapper.unmount();
    });

    it('selects a tab on click', async () => {
        const { wrapper } = mountWithApp(LessonView, {
            locale: 'en',
            props: { delivery: threeVariants() },
            attachTo: document.body,
        });

        await wrapper.findAll('[role="tab"]')[2]!.trigger('click');

        expect(selected(wrapper)).toBe('In small steps');
        wrapper.unmount();
    });
});
