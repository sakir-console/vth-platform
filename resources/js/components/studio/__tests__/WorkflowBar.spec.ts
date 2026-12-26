import { flushPromises, type VueWrapper } from '@vue/test-utils';
import { describe, expect, it, vi } from 'vitest';

import { ApiError } from '@/api/errors';
import WorkflowBar from '@/components/studio/WorkflowBar.vue';
import { mountWithApp } from '@/test-utils/mount';

type Props = InstanceType<typeof WorkflowBar>['$props'];

function mountBar(props: Partial<Props> = {}) {
    const run = vi.fn().mockResolvedValue(undefined);
    const { wrapper } = mountWithApp(WorkflowBar, {
        locale: 'en',
        attachTo: document.body,
        props: {
            actions: { save: true, submit: true, request_changes: false, publish: false, discard: true },
            status: 'draft',
            isOwn: true,
            run,
            ...props,
        } as Props,
    });

    return { wrapper, run: (props.run as ReturnType<typeof vi.fn> | undefined) ?? run };
}

function actions(wrapper: VueWrapper): string[] {
    return wrapper.findAll('[data-action]').map((button) => button.text());
}

async function click(wrapper: VueWrapper, label: string): Promise<void> {
    await wrapper
        .findAll('button')
        .find((button) => button.text() === label)!
        .trigger('click');
}

describe('WorkflowBar', () => {
    it('offers only the transitions the API allows, in a fixed order', () => {
        const author = mountBar();
        expect(actions(author.wrapper)).toEqual(['Submit for review', 'Discard']);
        expect(author.wrapper.text()).toContain('Draft');

        const reviewer = mountBar({
            status: 'in_review',
            isOwn: false,
            actions: { save: false, submit: false, request_changes: true, publish: true, discard: true },
        });
        expect(actions(reviewer.wrapper)).toEqual(['Request changes', 'Publish', 'Discard']);

        const none = mountBar({ status: 'published', isOwn: false, actions: {} });
        expect(actions(none.wrapper)).toEqual([]);
        expect(none.wrapper.text()).toContain('There is no action for you on this version right now.');
    });

    it('tells the author of a version in review that another reviewer must act', () => {
        const { wrapper } = mountBar({
            status: 'in_review',
            isOwn: true,
            actions: { save: false, submit: false, request_changes: false, publish: false, discard: true },
        });

        expect(wrapper.text()).toContain('You wrote this version, so another reviewer must review and publish it.');
        expect(actions(wrapper)).toEqual(['Discard']);

        const draft = mountBar();
        expect(draft.wrapper.text()).not.toContain('You wrote this version');
    });

    it('disables every transition except Discard while there are unsaved changes', async () => {
        const { wrapper, run } = mountBar({ dirty: true });
        const submit = wrapper.get('[data-action="submit"]');
        const discard = wrapper.get('[data-action="discard"]');

        expect(submit.attributes('disabled')).toBeDefined();
        expect(discard.attributes('disabled')).toBeUndefined();
        const note = wrapper.get(`#${submit.attributes('aria-describedby')}`);
        expect(note.text()).toBe('Save your changes before submitting.');

        await submit.trigger('click');
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
        expect(run).not.toHaveBeenCalled();
    });

    it('disables every transition except Discard for the reason the page gives, and says it instead of "save first"', async () => {
        const reason =
            'A PowerPoint file is still being prepared. Wait until it is ready, or stop it, before you continue.';
        const { wrapper, run } = mountBar({ dirty: true, blockedReason: reason });
        const submit = wrapper.get('[data-action="submit"]');

        expect(submit.attributes('disabled')).toBeDefined();
        expect(wrapper.get('[data-action="discard"]').attributes('disabled')).toBeUndefined();
        expect(wrapper.get(`#${submit.attributes('aria-describedby')}`).text()).toBe(reason);
        expect(wrapper.text()).not.toContain('Save your changes before submitting.');

        await submit.trigger('click');
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
        expect(run).not.toHaveBeenCalled();
    });

    it('offers every transition again once nothing is blocked and nothing is unsaved', () => {
        const { wrapper } = mountBar({ dirty: false, blockedReason: '' });

        expect(wrapper.get('[data-action="submit"]').attributes('disabled')).toBeUndefined();
        expect(wrapper.find('.studio-workflow__note').exists()).toBe(false);
    });

    it('confirms a transition in a dialog and closes it once the page has run it', async () => {
        const { wrapper, run } = mountBar();

        await click(wrapper, 'Submit for review');
        const dialog = wrapper.get('[role="dialog"]');
        expect(dialog.text()).toContain('Submit for review?');
        await dialog.get('form').trigger('submit');
        await flushPromises();

        expect(run).toHaveBeenCalledWith('submit', {});
        expect(wrapper.find('[role="dialog"]').exists()).toBe(false);
    });

    it('shows an unknown refusal in the dialog with the server wording', async () => {
        const run = vi
            .fn()
            .mockRejectedValue(new ApiError(409, 'curriculum_version.some_new_refusal', 'The server refused this.'));
        const { wrapper } = mountBar({ run });

        await click(wrapper, 'Submit for review');
        await wrapper.get('[role="dialog"] form').trigger('submit');
        await flushPromises();

        expect(wrapper.get('[role="dialog"]').text()).toContain('The server refused this.');
        expect(wrapper.get('[role="dialog"]').text()).not.toContain('studio.errors');
    });

    it('shows a known refusal in the studio wording', async () => {
        const run = vi.fn().mockRejectedValue(new ApiError(403, 'curriculum_version.self_review_forbidden', 'x'));
        const { wrapper } = mountBar({
            run,
            status: 'in_review',
            isOwn: false,
            actions: { publish: true },
        });

        await click(wrapper, 'Publish');
        await wrapper.get('[role="dialog"] form').trigger('submit');
        await flushPromises();

        expect(wrapper.get('[role="dialog"]').text()).toContain('You cannot review or publish a version you wrote.');
    });

    it('requires a request-changes message of at least 10 characters', async () => {
        const { wrapper, run } = mountBar({
            status: 'in_review',
            isOwn: false,
            actions: { request_changes: true, publish: true, discard: true },
        });

        await click(wrapper, 'Request changes');
        const dialog = wrapper.get('[role="dialog"]');
        await dialog.get('textarea').setValue('  ছোট  ');
        await dialog.get('form').trigger('submit');
        await flushPromises();

        expect(run).not.toHaveBeenCalled();
        expect(dialog.get('textarea').attributes('aria-invalid')).toBe('true');
        expect(dialog.text()).toContain('Describe what needs to change in 10 to 2000 characters.');

        await dialog.get('textarea').setValue('  পৃষ্ঠা সংখ্যা ১২০ করুন  ');
        await dialog.get('form').trigger('submit');
        await flushPromises();

        expect(run).toHaveBeenCalledWith('request_changes', { message: 'পৃষ্ঠা সংখ্যা ১২০ করুন' });
    });

    it('shows the placement impact in the publish dialog', async () => {
        const { wrapper, run } = mountBar({
            status: 'in_review',
            isOwn: false,
            actions: { request_changes: true, publish: true },
            placementImpact: { lessons_losing_placement: 3 },
        });

        await click(wrapper, 'Publish');

        expect(wrapper.get('[data-testid="placement-impact"]').text()).toBe(
            'Publishing this version removes 3 published lessons from their place in the curriculum.',
        );
        await wrapper.get('[role="dialog"] form').trigger('submit');
        await flushPromises();
        expect(run).toHaveBeenCalledWith('publish', {});
    });

    it('lets the owner discard a draft without a reason but asks a reviewer for one', async () => {
        const owner = mountBar();
        await click(owner.wrapper, 'Discard');
        await owner.wrapper.get('[role="dialog"] form').trigger('submit');
        await flushPromises();
        expect(owner.run).toHaveBeenCalledWith('discard', { reason: null });

        const reviewer = mountBar({
            status: 'in_review',
            isOwn: false,
            actions: { request_changes: true, publish: true, discard: true },
        });
        await click(reviewer.wrapper, 'Discard');
        await reviewer.wrapper.get('[role="dialog"] form').trigger('submit');
        await flushPromises();
        expect(reviewer.run).not.toHaveBeenCalled();
        expect(reviewer.wrapper.get('[role="dialog"]').text()).toContain('Give the reason in 10 to 2000 characters.');

        await reviewer.wrapper.get('[role="dialog"] textarea').setValue('একই পাঠ্যক্রম দুবার শুরু হয়েছে');
        await reviewer.wrapper.get('[role="dialog"] form').trigger('submit');
        await flushPromises();
        expect(reviewer.run).toHaveBeenCalledWith('discard', { reason: 'একই পাঠ্যক্রম দুবার শুরু হয়েছে' });
    });
});
