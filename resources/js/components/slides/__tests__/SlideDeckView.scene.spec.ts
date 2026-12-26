import { flushPromises } from '@vue/test-utils';
import { describe, expect, it } from 'vitest';

import SlideDeckView from '@/components/slides/SlideDeckView.vue';
import { mountWithApp } from '@/test-utils/mount';

import { pictureUrl, sceneSlide } from '../scene/__tests__/sceneFixtures';

describe('SlideDeckView with an interactive scene (O-16)', () => {
    function mountDeck() {
        return mountWithApp(SlideDeckView, {
            locale: 'en',
            props: { slides: [sceneSlide()], lang: 'bn', source: 'slides' },
            attachTo: document.body,
        }).wrapper;
    }

    it('lists the scene as the same playable component the player uses', async () => {
        const wrapper = mountDeck();
        await flushPromises();

        const item = wrapper.get('li.slide-deck__item');
        expect(item.get('[data-testid="scene-base"]').attributes('src')).toBe(pictureUrl('bases1'));
        expect(
            item.findAll('[data-testid="scene-stage"] button').map((button) => button.attributes('aria-label')),
        ).toEqual(['Start']);
    });

    it('shows one slide counter, the scene’s own, and not the list’s count of rows as well', async () => {
        const wrapper = mountDeck();
        await flushPromises();

        expect(wrapper.find('.slide-deck__number').exists()).toBe(false);
        expect(wrapper.findAll('.slide-counter')).toHaveLength(1);
        expect(wrapper.get('[data-testid="scene-position"]').text()).toBe('Slide 1 of 5');
    });

    it('can be played from the list, and has no narration player', async () => {
        const wrapper = mountDeck();
        await flushPromises();

        await wrapper.get('button[aria-label="Start"]').trigger('click');
        await flushPromises();

        expect(wrapper.get('[data-testid="scene-slide"]').attributes('data-scene-slide')).toBe('s2');
        expect(wrapper.find('audio:not(.slide-lookahead)').exists()).toBe(false);
    });

    it('describes the scene once, under the slide it is on', async () => {
        const wrapper = mountDeck();
        await flushPromises();

        expect(wrapper.findAll('.slide-description')).toHaveLength(1);
        expect(wrapper.get('details.slide-description p').text()).toBe('Robot mission: the title slide');
        expect(wrapper.find('p.slide-description').exists()).toBe(false);
    });

    async function playToTheEnd(wrapper: ReturnType<typeof mountDeck>) {
        for (const name of ['Start', 'Start', '৭৭৮', 'Next']) {
            await wrapper.get(`button[aria-label="${name}"]`).trigger('click');
        }
        await flushPromises();
    }

    it('has no Continue button: the list has no next step to hand over to', async () => {
        const wrapper = mountDeck();
        await flushPromises();
        await playToTheEnd(wrapper);

        expect(wrapper.find('[data-testid="slide-continue"]').exists()).toBe(false);
    });

    it('starts again from the first slide, with a note, when a tap ends the scene', async () => {
        const wrapper = mountDeck();
        await flushPromises();
        await playToTheEnd(wrapper);
        expect(wrapper.get('[data-testid="scene-slide"]').attributes('data-scene-slide')).toBe('s5');
        expect(wrapper.find('[data-testid="scene-ended-here"]').exists()).toBe(false);

        await wrapper.get('button[aria-label="Finish"]').trigger('click');
        await flushPromises();

        expect(wrapper.get('[data-testid="scene-slide"]').attributes('data-scene-slide')).toBe('s1');
        const note = wrapper.get('[data-testid="scene-ended-here"]');
        expect(note.text()).toContain('lesson goes on to its next step');
        expect(note.attributes('role')).toBe('status');

        // the note goes away with the next tap
        await wrapper.get('button[aria-label="Start"]').trigger('click');
        await flushPromises();
        expect(wrapper.find('[data-testid="scene-ended-here"]').exists()).toBe(false);
    });
});
