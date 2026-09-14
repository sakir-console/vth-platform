import { afterEach, describe, expect, it } from 'vitest';
import { nextTick } from 'vue';

import ComingSoonLink from '@/components/ui/ComingSoonLink.vue';
import { lockScroll } from '@/composables/useScrollLock';
import { mountWithApp } from '@/test-utils/mount';

import MobileDrawer from '../MobileDrawer.vue';
import SiteFooter from '../SiteFooter.vue';

afterEach(() => {
    document.body.className = '';
    document.body.innerHTML = '';
});

describe('ComingSoonLink', () => {
    it('never navigates and announces itself as unavailable', async () => {
        const { wrapper } = mountWithApp(ComingSoonLink, { slots: { default: 'শর্তাবলি' } });
        const link = wrapper.get('a');

        expect(link.attributes('href')).toBeUndefined();
        expect(link.attributes('role')).toBe('link');
        expect(link.attributes('aria-disabled')).toBe('true');
        expect(link.attributes('tabindex')).toBe('0');
        expect(link.text()).toContain('শীঘ্রই আসছে');

        const click = new MouseEvent('click', { bubbles: true, cancelable: true });
        link.element.dispatchEvent(click);
        expect(click.defaultPrevented).toBe(true);
    });

    it('uses a single accessible name for icon-only links', () => {
        const { wrapper } = mountWithApp(ComingSoonLink, { props: { label: 'Facebook' } });

        expect(wrapper.get('a').attributes('aria-label')).toBe('Facebook (শীঘ্রই আসছে)');
        expect(wrapper.find('.sr-only').exists()).toBe(false);
    });
});

describe('SiteFooter newsletter', () => {
    it('stays visible but disabled, with the approved "coming soon" wording and no fake success', async () => {
        const { wrapper } = mountWithApp(SiteFooter);
        const form = wrapper.get('.news-form');
        const button = form.get('button');

        expect(form.get('input').attributes('disabled')).toBeDefined();
        expect(button.attributes('disabled')).toBeDefined();
        expect(button.text()).toBe('শীঘ্রই চালু হচ্ছে');

        await form.trigger('submit');
        await nextTick();

        expect(button.text()).toBe('শীঘ্রই চালু হচ্ছে');
        expect(wrapper.text()).not.toContain('ধন্যবাদ');
    });

    it('marks unavailable destinations as coming soon', () => {
        const { wrapper } = mountWithApp(SiteFooter);

        expect(wrapper.findAll('[data-coming-soon]').length).toBeGreaterThanOrEqual(9);
        expect(wrapper.findAll('a[href="#"]')).toHaveLength(0);
    });

    it('shows the year in Bengali digits', () => {
        const { wrapper } = mountWithApp(SiteFooter);

        expect(wrapper.get('.footer__bottom p').text()).toMatch(/^© [০-৯]{4} /);
    });
});

describe('MobileDrawer', () => {
    it('is inert while closed and locks scrolling while open', async () => {
        const { wrapper } = mountWithApp(MobileDrawer, {
            attachTo: document.body,
            props: { open: false, 'onUpdate:open': (open: boolean) => wrapper.setProps({ open }) },
        });

        expect(wrapper.get('.drawer').attributes('inert')).toBeDefined();

        await wrapper.setProps({ open: true });
        await nextTick();
        expect(wrapper.get('.drawer').attributes('inert')).toBeUndefined();
        expect(document.body.classList.contains('drawer-open')).toBe(true);
        expect(document.body.classList.contains('no-scroll')).toBe(true);

        document.dispatchEvent(new KeyboardEvent('keydown', { key: 'Escape' }));
        await nextTick();
        await nextTick();
        expect(wrapper.props('open')).toBe(false);
        expect(document.body.classList.contains('drawer-open')).toBe(false);
        expect(document.body.classList.contains('no-scroll')).toBe(false);
    });

    it('opens accordion groups one at a time and keeps collapsed links out of reach', async () => {
        const { wrapper } = mountWithApp(MobileDrawer, { props: { open: true } });
        const groups = () => wrapper.findAll('.acc-nav__btn[aria-expanded]');

        await groups()[0]!.trigger('click');
        expect(groups()[0]?.attributes('aria-expanded')).toBe('true');
        await groups()[1]!.trigger('click');
        expect(groups()[0]?.attributes('aria-expanded')).toBe('false');
        expect(wrapper.findAll('.acc-nav__inner[inert]')).toHaveLength(2);
    });

    it('removes its body classes when unmounted', async () => {
        const { wrapper } = mountWithApp(MobileDrawer, { props: { open: true } });

        await nextTick();
        wrapper.unmount();

        expect(document.body.classList.contains('drawer-open')).toBe(false);
        expect(document.body.classList.contains('no-scroll')).toBe(false);
    });
});

describe('scroll lock', () => {
    it('only unlocks when every overlay has released it', () => {
        const releaseSearch = lockScroll();
        const releaseDrawer = lockScroll();

        releaseSearch();
        expect(document.body.classList.contains('no-scroll')).toBe(true);

        releaseSearch();
        releaseDrawer();
        expect(document.body.classList.contains('no-scroll')).toBe(false);
    });
});
