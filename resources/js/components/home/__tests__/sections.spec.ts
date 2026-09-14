import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { nextTick } from 'vue';

import { mountWithApp } from '@/test-utils/mount';

import DemoExamSection from '../DemoExamSection.vue';
import FAQSection from '../FAQSection.vue';
import HeroSection from '../HeroSection.vue';
import LessonTicker from '../LessonTicker.vue';
import SubjectGuidelinesSection from '../SubjectGuidelinesSection.vue';

afterEach(() => {
    vi.useRealTimers();
    document.body.innerHTML = '';
});

describe('FAQSection', () => {
    it('keeps exactly one answer open at a time and makes closed answers inert', async () => {
        const { wrapper } = mountWithApp(FAQSection);
        const buttons = () => wrapper.findAll('.acc__btn');
        const inners = () => wrapper.findAll('.acc__inner');

        expect(buttons()[0]?.attributes('aria-expanded')).toBe('true');
        expect(inners()[0]?.attributes('inert')).toBeUndefined();
        expect(inners()[1]?.attributes('inert')).toBeDefined();

        await buttons()[1]!.trigger('click');
        expect(buttons()[0]?.attributes('aria-expanded')).toBe('false');
        expect(buttons()[1]?.attributes('aria-expanded')).toBe('true');
        expect(wrapper.findAll('.acc__item.is-open')).toHaveLength(1);

        await buttons()[1]!.trigger('click');
        expect(wrapper.findAll('.acc__item.is-open')).toHaveLength(0);
    });
});

describe('SubjectGuidelinesSection', () => {
    it('follows the ARIA tabs pattern with arrow, Home and End keys', async () => {
        const { wrapper } = mountWithApp(SubjectGuidelinesSection, { attachTo: document.body });
        const tabs = () => wrapper.findAll('[role="tab"]');
        const tablist = wrapper.get('[role="tablist"]');

        expect(tabs()[0]?.attributes('aria-selected')).toBe('true');
        expect(tabs()[0]?.attributes('tabindex')).toBe('0');
        expect(tabs()[1]?.attributes('tabindex')).toBe('-1');

        await tablist.trigger('keydown', { key: 'ArrowRight' });
        await nextTick();
        expect(tabs()[1]?.attributes('aria-selected')).toBe('true');
        expect(document.activeElement).toBe(tabs()[1]?.element);
        const panel = wrapper.get(`#${tabs()[1]!.attributes('aria-controls')}`);
        expect(panel.classes()).toContain('is-active');
        expect(panel.attributes('aria-labelledby')).toBe(tabs()[1]?.attributes('id'));

        await tablist.trigger('keydown', { key: 'End' });
        await nextTick();
        expect(tabs().at(-1)?.attributes('aria-selected')).toBe('true');

        await tablist.trigger('keydown', { key: 'ArrowRight' });
        await nextTick();
        expect(tabs()[0]?.attributes('aria-selected')).toBe('true');

        await tablist.trigger('keydown', { key: 'ArrowLeft' });
        await nextTick();
        expect(tabs().at(-1)?.attributes('aria-selected')).toBe('true');

        await tablist.trigger('keydown', { key: 'Home' });
        await nextTick();
        expect(tabs()[0]?.attributes('aria-selected')).toBe('true');
    });

    it('keeps revealed panels visible after switching tabs', async () => {
        const { wrapper } = mountWithApp(SubjectGuidelinesSection);

        await wrapper.findAll('[role="tab"]')[2]!.trigger('click');

        expect(wrapper.findAll('.guide').every((panel) => panel.classes().includes('is-in'))).toBe(true);
    });
});

describe('LessonTicker', () => {
    it('duplicates the list for the loop but hides the copy from assistive technology', () => {
        const { wrapper } = mountWithApp(LessonTicker);
        const items = wrapper.findAll('.ticker__item');

        expect(items).toHaveLength(16);
        expect(items.slice(8).every((item) => item.attributes('aria-hidden') === 'true')).toBe(true);
        expect(items.slice(8).every((item) => item.attributes('tabindex') === '-1')).toBe(true);
        expect(items.slice(0, 8).every((item) => item.attributes('aria-hidden') === undefined)).toBe(true);
    });

    it('pauses with a consistent label and pressed state', async () => {
        const { wrapper } = mountWithApp(LessonTicker);
        const button = wrapper.get('.ticker__pause');
        const label = button.attributes('aria-label');

        await button.trigger('click');
        expect(wrapper.get('.ticker').classes()).toContain('is-paused');
        expect(button.attributes('aria-pressed')).toBe('true');
        expect(button.attributes('aria-label')).toBe(label);

        await button.trigger('click');
        expect(button.attributes('aria-pressed')).toBe('false');
    });
});

describe('HeroSection counters', () => {
    it('count up to deterministic final values and cancel on unmount', async () => {
        vi.useFakeTimers({ toFake: ['requestAnimationFrame', 'cancelAnimationFrame', 'performance', 'setTimeout'] });
        const { wrapper } = mountWithApp(HeroSection);

        expect(wrapper.findAll('.stat .sr-only').map((node) => node.text())).toEqual([
            '৬ বিষয়',
            '৪ ভাবে',
            '৫ মিনিট',
            '২০ মিনিট',
        ]);

        vi.advanceTimersByTime(1600);
        await nextTick();

        expect(wrapper.findAll('.stat__num').map((node) => node.text())).toEqual([
            '৬ বিষয়',
            '৪ ভাবে',
            '৫ মিনিট',
            '২০ মিনিট',
        ]);

        wrapper.unmount();
        expect(vi.getTimerCount()).toBe(0);
    });
});

describe('DemoExamSection', () => {
    beforeEach(() => {
        vi.useFakeTimers();
    });

    it('autoplays: reveals the answer and explanation, then advances', async () => {
        const { wrapper } = mountWithApp(DemoExamSection);

        expect(wrapper.get('.exam__q').text()).toBe('৭ × ৬ = কত?');
        expect(wrapper.get('.exam__count').text()).toBe('প্রশ্ন ০১ / ০৪');
        expect(wrapper.find('.exam__why').exists()).toBe(false);

        vi.advanceTimersByTime(2400);
        await nextTick();
        expect(wrapper.get('[data-option="b"]').classes()).toContain('is-correct');
        expect(wrapper.get('.exam__why').text()).toContain('কেন?');

        vi.advanceTimersByTime(3600);
        await nextTick();
        expect(wrapper.get('.exam__count').text()).toBe('প্রশ্ন ০২ / ০৪');
        expect(wrapper.find('.exam__why').exists()).toBe(false);
    });

    it('grades a clicked answer and shows the correct one', async () => {
        const { wrapper } = mountWithApp(DemoExamSection);

        await wrapper.get('[data-option="a"]').trigger('click');

        expect(wrapper.get('[data-option="a"]').classes()).toContain('is-wrong');
        expect(wrapper.get('[data-option="b"]').classes()).toContain('is-correct');
        expect(wrapper.find('.exam__why').exists()).toBe(true);
    });

    it('ticks the timer in Bengali digits and clears every timer on unmount', async () => {
        const { wrapper } = mountWithApp(DemoExamSection);

        expect(wrapper.get('[data-testid="exam-timer"]').text()).toBe('১৯:৪৫');
        vi.advanceTimersByTime(1000);
        await nextTick();
        expect(wrapper.get('[data-testid="exam-timer"]').text()).toBe('১৯:৪৪');

        wrapper.unmount();
        expect(vi.getTimerCount()).toBe(0);
    });
});
