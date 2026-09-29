import { describe, expect, it } from 'vitest';
import { defineComponent, h, ref } from 'vue';

import type { CheckQuestionView } from '@/api/learning';
import CheckQuestion from '@/components/learning/CheckQuestion.vue';
import MatchPairsGame from '@/components/learning/games/MatchPairsGame.vue';
import { makeCheckQuestion } from '@/test-utils/learning';
import { mountWithApp } from '@/test-utils/mount';

/** The game with its model kept by a parent, as CheckQuestion keeps it. */
function mountGame(question: CheckQuestionView = makeCheckQuestion('match')) {
    const Host = defineComponent({
        setup() {
            const value = ref<(number | null)[]>([null, null, null]);

            return () =>
                h(MatchPairsGame, {
                    question,
                    modelValue: value.value,
                    'onUpdate:modelValue': (next: (number | null)[]) => {
                        value.value = next;
                    },
                });
        },
    });

    return mountWithApp(Host, { attachTo: document.body }).wrapper;
}

const groups = (wrapper: ReturnType<typeof mountGame>) => wrapper.findAll('.learn-match__group');
const checked = (wrapper: ReturnType<typeof mountGame>) =>
    groups(wrapper).map((group) => {
        const input = group.findAll('input').find((radio) => (radio.element as HTMLInputElement).checked);

        return input ? Number(input.attributes('value')) : null;
    });

describe('MatchPairsGame', () => {
    it('has one radio group per left item, whose legend is the left text', () => {
        const wrapper = mountGame();

        expect(wrapper.get('[data-testid="game-match"] > legend').text()).toBe('মিল করো');
        expect(groups(wrapper)).toHaveLength(3);
        expect(groups(wrapper).map((group) => group.get('legend span').text())).toEqual(['৩ × ২', '৩ × ৩', '৩ × ৪']);
        const names = groups(wrapper).map((group) => group.findAll('input').map((radio) => radio.attributes('name')));
        expect(names.every((list) => new Set(list).size === 1)).toBe(true);
        expect(new Set(names.map((list) => list[0])).size).toBe(3);
        expect(wrapper.find('[draggable="true"]').exists()).toBe(false);
        wrapper.unmount();
    });

    it('never changes another group when one group changes, and announces each pair', async () => {
        const wrapper = mountGame();

        await groups(wrapper)[0]!.findAll('input')[1]!.setValue(true);
        await groups(wrapper)[1]!.findAll('input')[2]!.setValue(true);
        // Arrowing through the first group moves its selection only.
        await groups(wrapper)[0]!.findAll('input')[0]!.setValue(true);
        await groups(wrapper)[0]!.findAll('input')[2]!.setValue(true);

        expect(checked(wrapper)).toEqual([3, 3, null]);
        expect(wrapper.get('[aria-live="polite"]').text()).toBe('৩ × ২ — ৯');
        wrapper.unmount();
    });

    it('points out a right text chosen in two groups beside both, politely', async () => {
        const wrapper = mountGame();

        await groups(wrapper)[0]!.findAll('input')[0]!.setValue(true);
        await groups(wrapper)[2]!.findAll('input')[0]!.setValue(true);

        const notices = wrapper.findAll('[data-testid="match-duplicate"]');
        expect(notices).toHaveLength(2);
        expect(notices.every((notice) => notice.text() === 'এটি অন্য জোড়াতেও বেছে নেওয়া আছে')).toBe(true);
        expect(groups(wrapper)[0]!.attributes('aria-describedby')).toBe(notices[0]!.attributes('id'));
        expect(groups(wrapper)[1]!.find('[data-testid="match-duplicate"]').exists()).toBe(false);
        wrapper.unmount();
    });

    it('enables the answer only for a permutation of the shown keys, sent as the arrangement', async () => {
        const question = makeCheckQuestion('match');
        const { wrapper } = mountWithApp(CheckQuestion, { props: { question }, attachTo: document.body });
        const submit = () => wrapper.get('[data-testid="check-submit"]');
        const choose = async (group: number, option: number) =>
            wrapper.findAll('.learn-match__group')[group]!.findAll('input')[option]!.setValue(true);

        expect(submit().attributes('disabled')).toBeDefined();
        await choose(0, 1);
        await choose(1, 1);
        await choose(2, 0);
        // A right text used twice: still not an answer.
        expect(submit().attributes('disabled')).toBeDefined();
        await choose(1, 2);
        expect(submit().attributes('disabled')).toBeUndefined();

        await submit().trigger('click');
        expect(wrapper.emitted('submit')).toEqual([[{ arrangement: [2, 3, 1] }]]);
        wrapper.unmount();
    });
});
