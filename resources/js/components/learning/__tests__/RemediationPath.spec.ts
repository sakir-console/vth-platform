import { describe, expect, it } from 'vitest';

import RemediationPath from '@/components/learning/RemediationPath.vue';
import { makeConceptRef, makeFoundationConcept } from '@/test-utils/learning';
import { mountWithApp } from '@/test-utils/mount';

describe('RemediationPath', () => {
    it('reads the path from the earliest step to the idea it helps with, as text with an icon', () => {
        const root = makeConceptRef({ name: 'গুণ' });
        const middle = makeFoundationConcept({ learning_concept_id: '01JKCNCPT00000000000000009', name: 'যোগ' });
        const earliest = makeFoundationConcept({ name: 'নামতা' });
        const { wrapper } = mountWithApp(RemediationPath, {
            props: { path: [root, middle, earliest], current: earliest.learning_concept_id },
        });

        const steps = wrapper.findAll('[data-testid="remediation-path"] li');
        expect(steps.map((step) => step.text().replace(/\s+/g, ' '))).toEqual(['আগে নামতা', 'তারপর যোগ', 'তারপর গুণ']);
        expect(steps[0]!.attributes('aria-current')).toBe('step');
        expect(steps[0]!.get('.remediation-path__concept').attributes('lang')).toBe('bn');
        expect(steps.every((step) => step.get('.remediation-path__marker').attributes('aria-hidden') === 'true')).toBe(
            true,
        );
        expect(wrapper.get('ol').attributes('aria-label')).toBe('যে পথে যাব');
    });

    it('uses interface words in English and keeps the concept language', () => {
        const { wrapper } = mountWithApp(RemediationPath, {
            locale: 'en',
            props: { path: [makeConceptRef(), makeFoundationConcept()], current: null },
        });

        const steps = wrapper.findAll('li');
        expect(steps.map((step) => step.text().replace(/\s+/g, ' '))).toEqual(['First নামতা', 'Then গুণ']);
        expect(steps[1]!.get('.remediation-path__concept').attributes('lang')).toBe('bn');
    });
});
