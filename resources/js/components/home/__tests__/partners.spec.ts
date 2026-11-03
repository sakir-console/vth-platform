import { describe, expect, it } from 'vitest';

import HomePage from '@/pages/HomePage.vue';
import { mountWithApp } from '@/test-utils/mount';

import PartnersSection from '../PartnersSection.vue';

describe('PartnersSection (owner request 2026-10-27)', () => {
    it('credits the technical partner and the patron with the owner’s wording, in Bangla', () => {
        const { wrapper } = mountWithApp(PartnersSection);
        const items = wrapper.findAll('.partner');

        expect(items.map((item) => item.get('.partner__role').text())).toEqual([
            'কারিগরি সহায়তায়:',
            'পৃষ্ঠপোষকতায়:',
        ]);
        expect(items.map((item) => item.get('.partner__name').text())).toEqual([
            'ডিপার্টমেন্ট অফ ইনফরমেশন এণ্ড কমিউনিকেশন ইন্জিনিয়ারিং, ডিআইইউ',
            'Consumers Association of Bangladesh (CAB)',
        ]);
        expect(wrapper.findAll('ul > li')).toHaveLength(2);
    });

    it('has the same two credits in English', () => {
        const { wrapper } = mountWithApp(PartnersSection, { locale: 'en' });

        expect(wrapper.findAll('.partner__role').map((role) => role.text())).toEqual([
            'Technical support:',
            'Under the patronage of:',
        ]);
        expect(wrapper.findAll('.partner__name').map((name) => name.text())).toEqual([
            'Department of Information and Communication Engineering, DIU',
            'Consumers Association of Bangladesh (CAB)',
        ]);
    });

    it('shows each logo from three sizes, in the original proportions, with its own alt text', () => {
        const { wrapper } = mountWithApp(PartnersSection);
        const images = wrapper.findAll('.partner__logo img');

        expect(images).toHaveLength(2);
        expect(images.map((image) => [image.attributes('width'), image.attributes('height')])).toEqual([
            ['1080', '1080'],
            ['480', '489'],
        ]);

        for (const image of images) {
            expect(image.attributes('alt')).toMatch(/\S{3,}/);
            expect(image.attributes('srcset')?.split(',')).toHaveLength(3);
            expect(image.attributes('loading')).toBe('lazy');
            expect(image.element.closest('picture')?.querySelector('source')?.getAttribute('type')).toBe('image/webp');
        }

        expect(images[0]!.attributes('alt')).not.toBe(images[1]!.attributes('alt'));
    });

    it('is a plain credit: no links and nothing to press', () => {
        const { wrapper } = mountWithApp(PartnersSection);

        expect(wrapper.find('a').exists()).toBe(false);
        expect(wrapper.find('button').exists()).toBe(false);
    });

    it('sits on the homepage after the download section, before the footer', () => {
        const { wrapper } = mountWithApp(HomePage);
        const sections = wrapper.findAll('main > section');
        const download = sections.findIndex((section) => section.attributes('id') === 'download');
        const partners = sections.findIndex((section) => section.classes().includes('partners'));

        expect(download).toBeGreaterThan(-1);
        expect(partners).toBe(download + 1);
        expect(partners).toBe(sections.length - 1);
    });
});
