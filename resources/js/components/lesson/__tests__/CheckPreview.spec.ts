import { describe, expect, it } from 'vitest';

import CheckQuestionsView from '@/components/authoring/CheckQuestionsView.vue';
import CheckPreview from '@/components/lesson/CheckPreview.vue';
import { makeCheckQuestion, makePreviewQuestion } from '@/test-utils/content';
import { mountWithApp } from '@/test-utils/mount';

describe('CheckPreview', () => {
    it('shows a pair’s review note on its own labelled line, never run into the pair', () => {
        const { wrapper } = mountWithApp(CheckPreview, {
            locale: 'bn',
            props: { questions: [makePreviewQuestion('match', 3)], lang: 'bn' },
        });

        const pairs = wrapper.findAll('[data-testid="check-preview-pair"]');
        expect(pairs.length).toBeGreaterThan(1);
        const first = pairs[0]!;
        const line = first.get('.check-preview__pair-line');
        const note = first.get('[data-testid="check-preview-pair-note"]');

        // The note is a sibling of the pair line, not part of it.
        expect(line.text()).not.toContain('দুই সারি তিনটি করে');
        expect(line.text()).toContain('↔');
        expect(line.element.contains(note.element)).toBe(false);
        expect(note.get('.check-preview__label').text()).toBe('পর্যালোচনার টীকা:');
        expect(note.text()).toContain('দুই সারি তিনটি করে');
        // A pair without a note has only its line.
        expect(pairs[1]!.find('[data-testid="check-preview-pair-note"]').exists()).toBe(false);
        wrapper.unmount();
    });

    it('shows the correct order as numbered cards, in the interface digits', () => {
        const { wrapper } = mountWithApp(CheckPreview, {
            locale: 'bn',
            props: { questions: [makePreviewQuestion('order', 4)], lang: 'bn' },
        });

        const steps = wrapper.findAll('[data-testid="check-preview-step"]');
        expect(steps.length).toBeGreaterThan(1);
        expect(steps.map((step) => step.get('.check-preview__step-no').text())).toEqual(
            steps.map((_, index) => '১২৩৪৫৬৭৮'[index]),
        );
        expect(steps[0]!.get('.check-preview__step-no').attributes('aria-hidden')).toBe('true');
        expect(steps[0]!.get('.check-preview__step-text').attributes('lang')).toBe('bn');
        wrapper.unmount();
    });
});

describe('CheckQuestionsView', () => {
    it('keeps a pair’s review note apart from the pair in the read-only Studio view too', () => {
        const { wrapper } = mountWithApp(CheckQuestionsView, {
            locale: 'bn',
            props: { questions: [makeCheckQuestion('match', 3)] },
        });

        const first = wrapper.findAll('[data-testid="check-preview-pair"]')[0]!;
        const line = first.get('.check-preview__pair-line');
        const note = first.get('[data-testid="check-preview-pair-note"]');
        expect(line.text()).not.toContain('দুই সারি তিনটি করে');
        expect(line.element.contains(note.element)).toBe(false);
        expect(note.text()).toMatch(/^পর্যালোচনার টীকা:\s*দুই সারি তিনটি করে$/);
        wrapper.unmount();
    });
});
