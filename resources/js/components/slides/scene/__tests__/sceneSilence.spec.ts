import { flushPromises, type VueWrapper } from '@vue/test-utils';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

import { mountWithApp } from '@/test-utils/mount';

import SceneSlide from '../SceneSlide.vue';
import { robotScene, sceneSlide } from './sceneFixtures';

/*
 * O-16 / D-190: nothing about playback is sent to the server. A scene is data that the browser follows; the only
 * requests it ever causes are the browser's own loading of the pictures that the page shows (<img>), never a
 * request made by script. This spec watches every way a script could send something, plays a whole game with every
 * control, and checks that the DOM it draws is inert (no link, form, frame, script or media element).
 */

let sent: string[];

function watchNetwork(): void {
    sent = [];
    vi.stubGlobal(
        'fetch',
        vi.fn(() => {
            sent.push('fetch');

            return Promise.reject(new Error('no network in this test'));
        }),
    );
    vi.spyOn(XMLHttpRequest.prototype, 'send').mockImplementation(() => {
        sent.push('xhr');
    });
    Object.defineProperty(navigator, 'sendBeacon', {
        configurable: true,
        value: vi.fn(() => {
            sent.push('beacon');

            return true;
        }),
    });
    vi.stubGlobal(
        'WebSocket',
        class {
            constructor() {
                sent.push('websocket');
            }
        },
    );
    vi.stubGlobal(
        'EventSource',
        class {
            constructor() {
                sent.push('eventsource');
            }
        },
    );
}

function setVisibility(state: 'visible' | 'hidden'): void {
    Object.defineProperty(document, 'visibilityState', { configurable: true, get: () => state });
    document.dispatchEvent(new Event('visibilitychange'));
}

const spot = (wrapper: VueWrapper, name: string) => wrapper.get(`button[aria-label="${name}"]`);

async function tap(wrapper: VueWrapper, name: string): Promise<void> {
    await spot(wrapper, name).trigger('click');
    await flushPromises();
}

describe('SceneSlide sends nothing about playback', () => {
    beforeEach(() => {
        vi.useFakeTimers({ toFake: ['setTimeout', 'clearTimeout', 'Date'] });
        watchNetwork();
    });

    afterEach(() => {
        vi.useRealTimers();
        vi.unstubAllGlobals();
        vi.restoreAllMocks();
        Reflect.deleteProperty(navigator, 'sendBeacon');
        Reflect.deleteProperty(document, 'visibilityState');
        document.body.innerHTML = '';
    });

    it('control: the watch does see a request that a script makes', async () => {
        await fetch('/api/v1/anything').catch(() => undefined);
        navigator.sendBeacon('/api/v1/anything');
        const request = new XMLHttpRequest();
        request.open('POST', '/api/v1/anything');
        request.send();
        new WebSocket('wss://example.test');

        expect(sent).toEqual(['fetch', 'beacon', 'xhr', 'websocket']);
    });

    it('plays a whole game with every control and makes no request of its own', async () => {
        const wrapper = mountWithApp(SceneSlide, {
            locale: 'en',
            props: { slide: sceneSlide(robotScene()), canContinue: true },
            attachTo: document.body,
        }).wrapper;

        // Start, Start, a wrong answer that comes and goes, the right answer, Next, Back, Next ...
        await tap(wrapper, 'Start');
        await tap(wrapper, 'Start');
        await tap(wrapper, '৭৬৮');
        await vi.advanceTimersByTimeAsync(1500);
        await tap(wrapper, '৮৭৮');
        await vi.advanceTimersByTimeAsync(1500);
        await tap(wrapper, '৭৭৮');
        await tap(wrapper, 'Next');
        await tap(wrapper, 'Back');
        // ... Continue, with its question, and a "no" ...
        await wrapper.get('[data-testid="slide-continue"]').trigger('click');
        await wrapper.get('[data-testid="scene-leave-no"]').trigger('click');
        await tap(wrapper, 'Next');

        // ... the toolbar, a hidden page, a page that asks it to stop, and finally the way out.
        await wrapper.get('[data-testid="scene-animations-toggle"]').trigger('click');
        await wrapper.get('[data-testid="scene-animations-toggle"]').trigger('click');
        await wrapper.get('[data-testid="scene-fullscreen"]').trigger('click');
        await flushPromises();
        await wrapper.get('[data-testid="scene-fullscreen"]').trigger('click');
        await flushPromises();
        setVisibility('hidden');
        await vi.advanceTimersByTimeAsync(5000);
        setVisibility('visible');
        await wrapper.setProps({ pauseSignal: 1 });
        await tap(wrapper, 'Finish');

        expect(wrapper.emitted('continue')).toHaveLength(1);
        expect(sent).toEqual([]);
        expect(fetch).not.toHaveBeenCalled();
        expect(navigator.sendBeacon).not.toHaveBeenCalled();
    });

    it('draws nothing that could reach out: pictures, buttons and text only', async () => {
        const wrapper = mountWithApp(SceneSlide, {
            locale: 'en',
            props: { slide: sceneSlide(robotScene()) },
            attachTo: document.body,
        }).wrapper;

        // The title slide, the story slide, then the question slide (which has no Start button).
        for (let step = 0; step < 3; step++) {
            expect(
                wrapper.findAll('a, form, iframe, script, link, object, embed, video, audio, canvas, input, [onclick]'),
            ).toHaveLength(0);
            expect(wrapper.html()).not.toMatch(/\son[a-z]+=|href=|javascript:/i);

            if (step < 2) {
                await tap(wrapper, 'Start');
            }
        }

        // Every <img> is a plain picture of the delivered media map (the browser loads those, as for any page).
        wrapper.findAll('img').forEach((image) => {
            expect(image.attributes('src')).toMatch(/^\/api\/v1\/media\/[a-z0-9]+\/file$/);
            expect(image.attributes('srcset')).toBeUndefined();
        });
        expect(sent).toEqual([]);
    });
});
