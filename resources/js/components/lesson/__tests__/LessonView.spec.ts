import { describe, expect, it, vi } from 'vitest';

import type { DeliveredBlock } from '@/api/library';
import LessonView from '@/components/lesson/LessonView.vue';
import {
    blocksVariant,
    fixtureId,
    makeDelivery,
    makeImageSlide,
    makeMedia,
    makeNarrationMedia,
    slidesVariant,
} from '@/test-utils/library';
import { mountWithApp } from '@/test-utils/mount';

vi.mock('@/components/slides/lottie', () => ({ loadLottie: vi.fn(() => new Promise(() => undefined)) }));

function mountLesson(delivery = makeDelivery(), locale: 'bn' | 'en' = 'en') {
    return mountWithApp(LessonView, { locale, props: { delivery }, attachTo: document.body }).wrapper;
}

describe('LessonView', () => {
    it('renders every block type of the main explanation as structured text', () => {
        const wrapper = mountLesson();
        const panel = wrapper.get('[role="tabpanel"]:not([hidden])');

        expect(panel.get('h3').text()).toBe('পরীক্ষামূলক গুণ');
        expect(panel.get('p.lesson-text strong').text()).toBe('বারবার যোগ');
        expect(
            panel
                .findAll('ol.lesson-steps')
                .at(0)!
                .findAll('li')
                .map((item) => item.text()),
        ).toEqual(['প্রথম ধাপ', 'দ্বিতীয় ধাপ']);
        expect(panel.get('.lesson-example').text()).toContain('৩ × ২ = ?');
        expect(panel.get('.lesson-example').text()).toContain('Answer: ৬');

        const images = panel.findAll('figure img');
        expect(images).toHaveLength(2);
        expect(images[0]!.attributes()).toMatchObject({
            alt: 'তিনটি আপেলের দুটি সারি',
            width: '64',
            height: '48',
            loading: 'lazy',
        });
        expect(panel.get('figcaption').text()).toBe('ছবির ক্যাপশন');

        const audio = panel.get('audio');
        expect(audio.attributes('controls')).toBeDefined();
        expect(audio.attributes('preload')).toBe('none');
        expect(audio.attributes('src')).toBe('/api/v1/admin/media/audio/file');
        const transcript = panel.get('details');
        expect(transcript.get('summary').text()).toBe('Show the audio transcript');
        expect(transcript.text()).toContain('অডিওর লিখিত রূপ');

        const callout = panel.get('[role="note"]');
        expect(callout.text()).toContain('Tip');
        expect(callout.text()).toContain('মনে রাখার কৌশল');
    });

    it('gives a decorative image an empty alt text', () => {
        const images = mountLesson().findAll('[role="tabpanel"]:not([hidden]) figure img');

        expect(images[1]!.attributes('alt')).toBe('');
        expect(images[1]!.element.getAttribute('alt')).toBe('');
    });

    it('shows author text containing markup as text, never as HTML', () => {
        const hostile: DeliveredBlock[] = [
            {
                id: fixtureId('BK', 30),
                lineage_id: fixtureId('BG', 30),
                type: 'paragraph',
                spans: [{ text: '<script>window.hacked = true</script><b>bold</b>', strong: false }],
            },
            {
                id: fixtureId('BK', 31),
                lineage_id: fixtureId('BG', 31),
                type: 'image',
                decorative: false,
                alt: '"><img src=x onerror=alert(1)>',
                caption: null,
                media: makeMedia(),
            },
        ];
        const wrapper = mountLesson(makeDelivery({ variants: [blocksVariant('primary', hostile)] }));

        expect(wrapper.find('script').exists()).toBe(false);
        expect(wrapper.find('b').exists()).toBe(false);
        expect(wrapper.text()).toContain('<script>window.hacked = true</script><b>bold</b>');
        expect(wrapper.findAll('img')).toHaveLength(1);
        expect(wrapper.get('img').attributes('alt')).toBe('"><img src=x onerror=alert(1)>');
        expect((window as { hacked?: boolean }).hacked).toBeUndefined();
    });

    it('shows the textbook place and the concepts of the lesson', () => {
        const wrapper = mountLesson();

        expect(wrapper.get('.lesson-context').text()).toContain('পরীক্ষামূলক গণিত');
        expect(wrapper.get('.lesson-context').text()).toContain('Chapter 4: পরীক্ষামূলক অধ্যায় ৪');
        expect(wrapper.get('.lesson-context').text()).toContain('Pages 27–28');
        expect(wrapper.get('.lesson-context').text()).toContain('Page 28 · Problem 3');
        expect(wrapper.findAll('.lesson-chip').map((chip) => chip.text())).toEqual(['গুণ']);
        expect(wrapper.text()).toContain('About 10 minutes');
    });

    it('uses Bengali digits for textbook numbers in Bangla', () => {
        const wrapper = mountLesson(makeDelivery(), 'bn');

        expect(wrapper.get('.lesson-context').text()).toContain('পৃষ্ঠা ২৮ · প্রশ্ন ৩');
        expect(wrapper.get('.lesson-context').text()).toContain('অধ্যায় ৪');
    });

    it('marks the lesson language and explains when it differs from the interface', () => {
        const english = mountLesson(makeDelivery(), 'en');

        expect(english.get('article').attributes('lang')).toBe('bn');
        expect(english.get('.lesson-notice').text()).toBe(
            'This lesson is shown in Bangla because it is not yet complete in your chosen language.',
        );
        expect(english.get('.lesson-notice').element.closest('article')).toBeNull();

        const bangla = mountLesson(makeDelivery(), 'bn');
        expect(bangla.get('article').attributes('lang')).toBe('bn');
        expect(bangla.find('.lesson-notice').exists()).toBe(false);

        const inEnglish = mountLesson(makeDelivery({ locale: 'en', available_locales: ['bn', 'en'] }), 'en');
        expect(inEnglish.get('article').attributes('lang')).toBe('en');
        expect(inEnglish.find('.lesson-notice').exists()).toBe(false);
    });

    it('orders the variants in the fixed explain-it-again order and omits empty ones', () => {
        const delivery = makeDelivery();
        const primary = delivery.variants[0]!;
        const drawing = delivery.variants[1]!;
        const wrapper = mountLesson(
            makeDelivery({
                variants: [
                    blocksVariant('small_steps', [primary.blocks[2]!]),
                    drawing,
                    blocksVariant('real_life', []),
                    primary,
                ],
            }),
        );

        expect(wrapper.findAll('[role="tab"]').map((tab) => tab.text())).toEqual([
            'Main explanation',
            'With drawings',
            'In small steps',
        ]);
        expect(wrapper.get('[role="tab"][aria-selected="true"]').text()).toBe('Main explanation');
    });

    it('shows a single variant without tabs', () => {
        const delivery = makeDelivery();
        const wrapper = mountLesson(makeDelivery({ variants: [delivery.variants[0]!] }));

        expect(wrapper.find('[role="tablist"]').exists()).toBe(false);
        const panel = wrapper.get('.lesson-panel');
        const name = wrapper.get(`#${panel.attributes('aria-labelledby')}`);
        expect(name.text()).toBe('Main explanation');
        expect(name.attributes('lang')).toBe('en');
    });

    it('gives interface labels inside a lesson in another language the interface language', () => {
        const wrapper = mountLesson(makeDelivery(), 'en');
        const lang = (selector: string) => wrapper.get(selector).element.closest('[lang]')?.getAttribute('lang');

        // Author text is in the lesson's language.
        expect(wrapper.get('article').attributes('lang')).toBe('bn');
        expect(lang('.lesson-title')).toBe('bn');
        expect(lang('.lesson-chip')).toBe('bn');
        expect(lang('[role="tabpanel"]:not([hidden]) h3')).toBe('bn');
        expect(lang('[role="tabpanel"]:not([hidden]) figcaption')).toBe('bn');
        expect(lang('[role="tabpanel"]:not([hidden]) details p')).toBe('bn');

        // Interface labels are in the interface language.
        expect(lang('.lesson-kind')).toBe('en');
        expect(lang('.lesson-context .sr-only')).toBe('en');
        expect(lang('.lesson-meta')).toBe('en');
        expect(lang('.lesson-concepts__label')).toBe('en');
        expect(lang('[role="tablist"]')).toBe('en');
        expect(lang('.lesson-example__label')).toBe('en');
        expect(lang('.lesson-example__answer strong')).toBe('en');
        expect(lang('.lesson-callout__tone')).toBe('en');
        expect(lang('[role="tabpanel"]:not([hidden]) summary')).toBe('en');
        expect(wrapper.get('[role="tabpanel"]:not([hidden]) audio').attributes('lang')).toBe('en');

        // "Chapter 4" is an interface label; the chapter title is author text.
        const chapter = wrapper.findAll('.lesson-context [lang="en"]').find((part) => part.text() === 'Chapter 4');
        expect(chapter).toBeDefined();
        expect(chapter!.element.parentElement?.textContent).toBe('Chapter 4: পরীক্ষামূলক অধ্যায় ৪');
        expect(chapter!.element.parentElement?.closest('[lang]')?.getAttribute('lang')).toBe('bn');
    });

    it('shows a variant of pre-made slides as a static deck and block variants as before', () => {
        const delivery = makeDelivery();
        const slides = slidesVariant('drawing', [
            makeImageSlide(1, { narration: makeNarrationMedia(1), transcript: 'ছবির কথা' }),
            makeImageSlide(2, { caption: null }),
        ]);
        const wrapper = mountLesson(makeDelivery({ variants: [delivery.variants[0]!, slides] }));

        expect(wrapper.findAll('[role="tab"]').map((tab) => tab.text())).toEqual(['Main explanation', 'With drawings']);

        const [primary, drawing] = wrapper.findAll('[role="tabpanel"]');
        expect(primary!.find('[data-testid="slide-deck-view"]').exists()).toBe(false);
        expect(primary!.get('h3').text()).toBe('পরীক্ষামূলক গুণ');

        const deck = drawing!.get('[data-testid="slide-deck-view"]');
        expect(deck.findAll('li')).toHaveLength(2);
        expect(deck.findAll('img').map((image) => image.attributes('alt'))).toEqual([
            'তিনটি সারিতে চারটি করে আম 1',
            'তিনটি সারিতে চারটি করে আম 2',
        ]);
        expect(deck.get('audio').attributes('preload')).toBe('none');
        expect(deck.text()).toContain('ছবির কথা');
        expect(deck.find('[data-testid="slide-player"]').exists()).toBe(false);
    });

    it('omits a slide variant without slides', () => {
        const delivery = makeDelivery();
        const wrapper = mountLesson(makeDelivery({ variants: [delivery.variants[0]!, slidesVariant('drawing', [])] }));

        expect(wrapper.find('[role="tablist"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="slide-deck-view"]').exists()).toBe(false);
    });
});
