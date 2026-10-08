import { describe, expect, it, vi } from 'vitest';

import type { HelpBlock as Block } from '@/help/types';
import { mountWithApp } from '@/test-utils/mount';

import HelpBlock from '../HelpBlock.vue';
import HelpRoleList from '../HelpRoleList.vue';
import HelpShot from '../HelpShot.vue';

vi.mock('@/help/shots.json', () => ({
    default: {
        bn: {
            'guardian-panel': { w: 1280, h: 760, phone: { w: 390, h: 844 } },
            'staff-login': { w: 1280, h: 700 },
        },
        en: {
            'staff-login': { w: 1280, h: 702 },
        },
    },
}));

function block(value: Block, lang: 'bn' | 'en' = 'bn', locale: 'bn' | 'en' = lang) {
    return mountWithApp(HelpBlock, { props: { block: value, lang, label: 'অধ্যায়' }, locale }).wrapper;
}

describe('HelpBlock', () => {
    it('renders a paragraph as text, never as markup', () => {
        const wrapper = block({ type: 'p', text: 'চাপুন <b>এখানে</b> & দেখুন' });

        expect(wrapper.get('p.help-p').text()).toBe('চাপুন <b>এখানে</b> & দেখুন');
        expect(wrapper.find('b').exists()).toBe(false);
    });

    it('renders steps as a numbered list and bullets as a list', () => {
        const steps = block({ type: 'steps', items: ['“লগইন” চাপুন।', 'পাসওয়ার্ড লিখুন।'] });
        const bullets = block({ type: 'bullets', items: ['এক', 'দুই', 'তিন'] });

        expect(steps.get('ol').attributes('role')).toBe('list');
        expect(steps.findAll('ol > li').map((item) => item.text())).toEqual(['“লগইন” চাপুন।', 'পাসওয়ার্ড লিখুন।']);
        expect(bullets.findAll('ul > li').map((item) => item.text())).toEqual(['এক', 'দুই', 'তিন']);
    });

    it('labels a note in the interface language', () => {
        const wrapper = block({ type: 'note', text: 'পাসওয়ার্ড কাউকে বলবেন না।' });

        expect(wrapper.get('.help-note').text()).toBe('মনে রাখার কথা: পাসওয়ার্ড কাউকে বলবেন না।');
        expect(wrapper.get('.help-note__label').attributes('lang')).toBeUndefined();
    });

    it('marks interface words with their own language when the guide fell back to Bangla', () => {
        const wrapper = block({ type: 'note', text: 'পাসওয়ার্ড কাউকে বলবেন না।' }, 'bn', 'en');

        expect(wrapper.get('.help-note__label').text()).toBe('Remember:');
        expect(wrapper.get('.help-note__label').attributes('lang')).toBe('en');
    });

    it('renders a table with column and row headers in a keyboard-scrollable region', () => {
        const wrapper = block({
            type: 'table',
            head: ['চিহ্ন', 'মানে'],
            rows: [
                ['“পড়েছে”', 'পাঠ শেষ করেছে।'],
                ['“চলছে”', 'পাঠ চলছে।'],
            ],
        });
        const region = wrapper.get('.help-table');

        expect(region.attributes()).toMatchObject({ role: 'region', 'aria-label': 'অধ্যায়', tabindex: '0' });
        expect(wrapper.findAll('thead th').map((cell) => [cell.text(), cell.attributes('scope')])).toEqual([
            ['চিহ্ন', 'col'],
            ['মানে', 'col'],
        ]);
        expect(wrapper.findAll('tbody th').map((cell) => [cell.text(), cell.attributes('scope')])).toEqual([
            ['“পড়েছে”', 'row'],
            ['“চলছে”', 'row'],
        ]);
        expect(wrapper.findAll('tbody td').map((cell) => cell.text())).toEqual(['পাঠ শেষ করেছে।', 'পাঠ চলছে।']);
    });

    it('renders nothing for a block type it does not know', () => {
        const wrapper = block({ type: 'video', src: 'x' } as unknown as Block);

        expect(wrapper.html()).not.toContain('video');
        expect(wrapper.text()).toBe('');
    });

    it('renders a screenshot block as a figure', () => {
        const wrapper = block({ type: 'shot', id: 'staff-login', alt: 'স্টাফ লগইন পাতা', caption: 'স্টাফ লগইন' });

        expect(wrapper.find('figure.help-shot').exists()).toBe(true);
    });
});

describe('HelpShot', () => {
    function shot(id: string, lang: 'bn' | 'en' = 'bn', locale: 'bn' | 'en' = lang) {
        return mountWithApp(HelpShot, {
            props: { block: { type: 'shot', id, alt: 'অভিভাবক প্যানেলের ছবি', caption: 'অভিভাবক প্যানেল' }, lang },
            locale,
        }).wrapper;
    }

    it('shows the phone capture at narrow widths and the desktop capture otherwise, sized and lazy', () => {
        const wrapper = shot('guardian-panel');
        const source = wrapper.get('figure > picture > source');

        expect(wrapper.get('figure').classes()).toContain('help-shot--phone');
        const image = wrapper.get('picture > img');

        expect(source.attributes()).toMatchObject({
            media: '(max-width: 600px)',
            srcset: '/help-shots/bn/guardian-panel.phone.webp',
            width: '390',
            height: '844',
        });
        expect(image.attributes()).toMatchObject({
            src: '/help-shots/bn/guardian-panel.webp',
            width: '1280',
            height: '760',
            alt: 'অভিভাবক প্যানেলের ছবি',
            loading: 'lazy',
            decoding: 'async',
        });
    });

    it('has a caption and a link to the full-size picture that says it opens a new tab', () => {
        const wrapper = shot('guardian-panel');
        const link = wrapper.get('figcaption a');

        expect(wrapper.get('figcaption').text()).toContain('ছবি: অভিভাবক প্যানেল');
        expect(link.attributes()).toMatchObject({
            href: '/help-shots/bn/guardian-panel.webp',
            target: '_blank',
            rel: 'noopener',
        });
        expect(link.text()).toBe('পুরো ছবি (নতুন ট্যাবে খুলবে)');
    });

    it('has no phone source when there is no phone capture', () => {
        const wrapper = shot('staff-login', 'en');

        expect(wrapper.find('source').exists()).toBe(false);
        expect(wrapper.get('figure').classes()).not.toContain('help-shot--phone');
        expect(wrapper.get('img').attributes('src')).toBe('/help-shots/en/staff-login.webp');
        expect(wrapper.get('figcaption').text()).toContain('Picture:');
    });

    it('renders nothing for a screenshot missing from the manifest of that language', () => {
        expect(shot('guardian-panel', 'en').find('figure').exists()).toBe(false);
        expect(shot('no-such-shot').html()).not.toContain('<img');
    });
});

describe('HelpRoleList', () => {
    it('links every role to its guide, with its name and one line, under the given heading level', () => {
        const { wrapper } = mountWithApp(HelpRoleList, {
            props: { roles: ['start', 'guardian', 'institute-admin', 'global-admin'], heading: 'h2' },
        });
        const items = wrapper.findAll('li.help-role');

        expect(items.map((item) => item.get('h2 a').attributes('href'))).toEqual([
            '/help/start',
            '/help/guardian',
            '/help/institute-admin',
            '/help/global-admin',
        ]);
        expect(items.map((item) => item.get('h2').text())).toEqual([
            'শুরু করুন',
            'অভিভাবক',
            'প্রতিষ্ঠানের অ্যাডমিন',
            'গ্লোবাল অ্যাডমিন',
        ]);
        expect(items[1]!.get('.help-role__text').text()).toBe(
            'সন্তানের ভর্তির আবেদন, প্রথম পাসওয়ার্ড আর সন্তানের খোঁজখবর।',
        );
        expect(items[0]!.text()).toContain('নতুন? এখান থেকে শুরু করুন');
        expect(items[0]!.get('.help-role__icon').attributes('aria-hidden')).toBe('true');
    });

    it('is a compact list with smaller headings under a guide, in English too', () => {
        const { wrapper } = mountWithApp(HelpRoleList, {
            props: { roles: ['start', 'content'], heading: 'h3', variant: 'compact' },
            locale: 'en',
        });

        expect(wrapper.get('ul').classes()).toContain('help-roles--compact');
        expect(wrapper.findAll('h3').map((heading) => heading.text())).toEqual([
            'Start here',
            'Content author and reviewer',
        ]);
        expect(wrapper.find('.help-role__badge').exists()).toBe(false);
    });
});
