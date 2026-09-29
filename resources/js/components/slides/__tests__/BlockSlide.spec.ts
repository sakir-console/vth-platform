import { describe, expect, it } from 'vitest';

import type { DeliveredSlide } from '@/api/library';
import BlockSlide from '@/components/slides/BlockSlide.vue';
import SlideDeckView from '@/components/slides/SlideDeckView.vue';
import { blocksDeck, everyBlock, fixtureId } from '@/test-utils/library';
import { mountWithApp } from '@/test-utils/mount';

type BlocksSlide = Extract<DeliveredSlide, { kind: 'blocks' }>;

describe('BlockSlide', () => {
    it('follows the generation rule of the fixtures: a heading starts a slide, three content blocks, one picture', () => {
        const deck = blocksDeck(everyBlock());

        expect(deck.source).toBe('blocks');
        expect(deck.slides.map((slide) => (slide as BlocksSlide).block_lineage_ids)).toEqual([
            [fixtureId('BG', 1), fixtureId('BG', 2), fixtureId('BG', 3), fixtureId('BG', 4)],
            [fixtureId('BG', 5)],
            [fixtureId('BG', 6), fixtureId('BG', 8)],
        ]);
        expect((deck.slides[2] as BlocksSlide).narration_lineage_id).toBe(fixtureId('BG', 7));
    });

    it('renders its blocks by lineage with the lesson block components, in slide order', () => {
        const blocks = everyBlock();
        const slide = blocksDeck(blocks).slides[0] as BlocksSlide;
        const wrapper = mountWithApp(BlockSlide, { props: { slide, blocks } }).wrapper;

        expect(wrapper.get('h3').text()).toBe('পরীক্ষামূলক গুণ');
        expect(wrapper.get('p.lesson-text strong').text()).toBe('বারবার যোগ');
        expect(wrapper.find('ol.lesson-steps').exists()).toBe(true);
        expect(wrapper.get('.lesson-example').text()).toContain('৩ × ২ = ?');
        expect(wrapper.find('figure').exists()).toBe(false);
    });

    it('never shows its narration block as an audio control', () => {
        const blocks = everyBlock();
        const slide = blocksDeck(blocks).slides[2] as BlocksSlide;
        const wrapper = mountWithApp(BlockSlide, { props: { slide, blocks } }).wrapper;

        expect(wrapper.findAll('figure img')).toHaveLength(1);
        expect(wrapper.find('[role="note"]').text()).toContain('মনে রাখার কৌশল');
        expect(wrapper.find('audio').exists()).toBe(false);
        expect(wrapper.text()).not.toContain('অডিওর লিখিত রূপ');
    });

    it('ignores a lineage that is not among the delivered blocks', () => {
        const blocks = everyBlock();
        const slide = { ...(blocksDeck(blocks).slides[1] as BlocksSlide) };
        slide.block_lineage_ids = [fixtureId('BG', 99), fixtureId('BG', 5)];
        const wrapper = mountWithApp(BlockSlide, { props: { slide, blocks } }).wrapper;

        expect(wrapper.findAll('figure')).toHaveLength(1);
    });

    it('lists a generated deck statically with each narration and its transcript', () => {
        const blocks = everyBlock();
        const wrapper = mountWithApp(SlideDeckView, {
            locale: 'en',
            props: { slides: blocksDeck(blocks).slides, blocks, lang: 'bn', source: 'blocks' },
        }).wrapper;

        expect(wrapper.get('.slide-deck__source').text()).toBe('Slides made from the lesson');
        expect(wrapper.findAll('.slide-deck__item')).toHaveLength(3);
        const narration = wrapper.findAll('.slide-deck__item')[2]!.get('.slide-deck__narration');
        expect(narration.get('audio').attributes('preload')).toBe('none');
        expect(narration.text()).toContain('অডিওর লিখিত রূপ');
    });
});
