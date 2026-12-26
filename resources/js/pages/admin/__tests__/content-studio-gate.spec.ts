import { flushPromises } from '@vue/test-utils';
import { afterEach, beforeAll, beforeEach, describe, expect, it, vi } from 'vitest';
import { defineComponent, h } from 'vue';
import { RouterView } from 'vue-router';

import { baseOf, makeConversion, makeSceneRow } from '@/components/authoring/__tests__/sceneFixtures';
import { convertPptxToScene } from '@/components/authoring/slides/scene/convert';
import { SceneConvertError } from '@/components/authoring/slides/scene/errors';
import { setContentApi } from '@/composables/useContentApi';
import { setCurriculumApi } from '@/composables/useCurriculumApi';
import { useAuthStore } from '@/stores/auth';
import { makeMe } from '@/test-utils/auth';
import {
    CONTENT_VERSION_ID,
    fakeContentApi,
    makeContentVersion,
    makeMediaAsset,
    NEXT_VERSION_ID,
} from '@/test-utils/content';
import { AUTHOR_KEYS, CURRENT_VERSION_ID, fakeCurriculumApi, makeVersionDetail } from '@/test-utils/curriculum';
import { fixtureId } from '@/test-utils/library';
import { mountWithApp } from '@/test-utils/mount';

vi.mock('@/components/authoring/slides/scene/convert', () => ({ convertPptxToScene: vi.fn() }));

/**
 * A PowerPoint file takes a minute to convert, and a save or a workflow action replaces the whole draft with the
 * server's answer. While a file is being prepared the page therefore keeps Save, the workflow actions and leaving
 * the page waiting for it, says why, and reports an import that still had to stop: it is never dropped without a
 * word (the import gate).
 */
const Root = defineComponent({ render: () => h(RouterView) });
const WAIT = { timeout: 5000 };
const PPTX = 'application/vnd.openxmlformats-officedocument.presentationml.presentation';
const versionPath = `/admin/content-versions/${CONTENT_VERSION_ID}`;
const outline = () => makeVersionDetail({ id: CURRENT_VERSION_ID, status: 'published' });
const WAITING = 'A PowerPoint file is still being prepared. Wait until it is ready, or stop it, before you continue.';

async function settle(): Promise<void> {
    for (let round = 0; round < 5; round++) {
        await flushPromises();
    }
}

function deferred<T>() {
    let resolve!: (value: T) => void;
    let reject!: (reason: unknown) => void;
    const promise = new Promise<T>((done, fail) => {
        resolve = done;
        reject = fail;
    });

    return { promise, resolve, reject };
}

async function open(path: string) {
    const mounted = mountWithApp(Root, { locale: 'en', attachTo: document.body });
    useAuthStore(mounted.pinia).user = makeMe({
        contexts: [{ type: 'platform', key: 'platform' }],
        permissions: [{ scope: 'platform', keys: AUTHOR_KEYS }],
    });
    await mounted.router.push(path);
    await settle();

    return mounted;
}

/** A saved lesson with one PowerPoint deck in its “real-life” way of explaining. */
function savedDeck() {
    const noSlides = { primary: [], simpler_words: [], drawing: [], real_life: [], small_steps: [] };

    return makeContentVersion({
        slides: { ...noSlides, real_life: [makeSceneRow(1)] },
        media: [makeMediaAsset({ id: baseOf(1) })],
    });
}

async function chooseReplacement(wrapper: ReturnType<typeof mountWithApp>['wrapper']): Promise<void> {
    const input = wrapper.get(
        '[data-testid="slide-deck-editor"][data-variant="real_life"] [data-testid="scene-importer"] [data-testid="scene-file"]',
    );
    Object.defineProperty(input.element, 'files', {
        value: [new File(['PK'], 'robot.pptx', { type: PPTX })],
        configurable: true,
    });
    await input.trigger('change');
    await settle();
}

const submit = (wrapper: ReturnType<typeof mountWithApp>['wrapper']) => wrapper.get('[data-action="submit"]');
const saveButton = (wrapper: ReturnType<typeof mountWithApp>['wrapper']) =>
    wrapper.get('[data-testid="save-document"]');

describe('a PowerPoint file being prepared on the lesson page (the import gate)', () => {
    let uploads: number;

    beforeAll(async () => {
        await import('@/pages/admin/AdminContentVersionPage.vue');
    });

    beforeEach(() => {
        vi.stubGlobal('scrollTo', vi.fn());
        document.body.innerHTML = '';
        uploads = 0;
        setCurriculumApi(fakeCurriculumApi({ version: vi.fn().mockResolvedValue(outline()) }));
    });

    afterEach(() => {
        setContentApi(null);
        setCurriculumApi(null);
        vi.mocked(convertPptxToScene).mockReset();
        vi.restoreAllMocks();
        vi.unstubAllGlobals();
    });

    function api(extra: Parameters<typeof fakeContentApi>[0] = {}) {
        const version = savedDeck();
        const made = fakeContentApi({
            version: vi.fn().mockResolvedValue(version),
            saveDocument: vi.fn().mockResolvedValue(version),
            uploadMedia: vi.fn(async (_file: File, label: string) => {
                uploads += 1;

                return makeMediaAsset({ id: fixtureId('SCV', uploads), label });
            }),
            ...extra,
        });
        setContentApi(made);

        return made;
    }

    it('keeps Save and the workflow actions waiting, says why, and leaves Discard alone', async () => {
        const converting = deferred<ReturnType<typeof makeConversion>>();
        vi.mocked(convertPptxToScene).mockImplementation(() => converting.promise);
        const content = api();
        const { wrapper } = await open(versionPath);
        expect(saveButton(wrapper).attributes('disabled')).toBeUndefined();
        expect(submit(wrapper).attributes('disabled')).toBeUndefined();

        await chooseReplacement(wrapper);

        expect(saveButton(wrapper).attributes('disabled')).toBeDefined();
        expect(wrapper.get('[data-testid="save-waits"]').text()).toBe(
            'A PowerPoint file is still being prepared. You can save when it is ready.',
        );
        expect(submit(wrapper).attributes('disabled')).toBeDefined();
        const note = wrapper.get(`#${submit(wrapper).attributes('aria-describedby')}`);
        expect(note.text()).toBe(WAITING);
        // The note is about the file, not about unsaved changes: nothing was changed yet.
        expect(wrapper.get('[data-testid="workflow-bar"]').text()).not.toContain(
            'Save your changes before submitting.',
        );
        expect(wrapper.get('[data-action="discard"]').attributes('disabled')).toBeUndefined();

        // Neither the button, nor Enter in a field, nor a straight call saves while the file is being prepared.
        await wrapper.get('[data-testid="lesson-editor"]').trigger('submit');
        await settle();
        expect(content.saveDocument).not.toHaveBeenCalled();

        converting.resolve(makeConversion({ slides: 2 }));
        // The pictures are stored one by one, with the real uploader.
        await vi.waitFor(() => expect(saveButton(wrapper).attributes('disabled')).toBeUndefined(), WAIT);
        await settle();

        expect(saveButton(wrapper).attributes('disabled')).toBeUndefined();
        expect(wrapper.find('[data-testid="save-waits"]').exists()).toBe(false);
        // The finished file is an unsaved change now: the workflow asks for a save, as for any change.
        expect(wrapper.get('[data-testid="workflow-bar"]').text()).toContain('Save your changes before submitting.');
        expect(wrapper.find('[data-testid="import-dropped"]').exists()).toBe(false);

        await wrapper.get('[data-testid="lesson-editor"]').trigger('submit');
        await settle();
        expect(content.saveDocument).toHaveBeenCalledTimes(1);
        const [, input] = content.saveDocument.mock.calls[0]!;
        expect(input.slides.real_life[0].translations.bn.scene.slides).toHaveLength(2);
        wrapper.unmount();
    });

    it('lets everything go again when the author stops the file', async () => {
        vi.mocked(convertPptxToScene).mockImplementation(
            (_data, options) =>
                new Promise((_resolve, reject) => {
                    options?.signal?.addEventListener('abort', () => reject(new SceneConvertError('SceneCancelled')));
                }),
        );
        api();
        const { wrapper } = await open(versionPath);

        await chooseReplacement(wrapper);
        expect(submit(wrapper).attributes('disabled')).toBeDefined();

        await wrapper.get('[data-testid="scene-cancel"]').trigger('click');
        await settle();

        expect(saveButton(wrapper).attributes('disabled')).toBeUndefined();
        expect(submit(wrapper).attributes('disabled')).toBeUndefined();
        expect(wrapper.get('[data-testid="scene-status"]').text()).toBe('Stopped. Nothing was added to the lesson.');
        expect(wrapper.find('[data-testid="import-dropped"]').exists()).toBe(false);
        wrapper.unmount();
    });

    it('does not send a workflow action that is called while a file is being prepared, except Discard', async () => {
        vi.mocked(convertPptxToScene).mockReturnValue(new Promise(() => undefined));
        const content = api({ discard: vi.fn().mockResolvedValue(makeContentVersion({ status: 'discarded' })) });
        const { wrapper } = await open(versionPath);
        await chooseReplacement(wrapper);

        await wrapper.get('[data-action="discard"]').trigger('click');
        await settle();
        await wrapper.get('[role="dialog"] form').trigger('submit');
        await settle();

        expect(content.discard).toHaveBeenCalledTimes(1);
        expect(content.submit).not.toHaveBeenCalled();
        wrapper.unmount();
    });

    it('asks before the page is left while a file is being prepared, and again for unsaved changes', async () => {
        vi.mocked(convertPptxToScene).mockReturnValue(new Promise(() => undefined));
        api();
        const confirm = vi.fn().mockReturnValueOnce(false).mockReturnValueOnce(true);
        vi.stubGlobal('confirm', confirm);
        const { wrapper, router } = await open(versionPath);
        await chooseReplacement(wrapper);

        await router.push({ name: 'admin-content-version', params: { contentVersionId: NEXT_VERSION_ID } });
        await settle();

        expect(confirm).toHaveBeenLastCalledWith(
            'A PowerPoint file is still being prepared. If you leave this page, it is stopped and nothing is added. Leave anyway?',
        );
        expect(router.currentRoute.value.params.contentVersionId).toBe(CONTENT_VERSION_ID);
        expect(wrapper.get('[data-testid="scene-importer"]').attributes('data-state')).toBe('reading');

        await router.push({ name: 'admin-content-version', params: { contentVersionId: NEXT_VERSION_ID } });
        await settle();
        expect(confirm).toHaveBeenCalledTimes(2);
        expect(router.currentRoute.value.params.contentVersionId).toBe(NEXT_VERSION_ID);
        wrapper.unmount();
    });

    it('asks the browser before the tab is closed while a file is being prepared, not otherwise', async () => {
        vi.mocked(convertPptxToScene).mockReturnValue(new Promise(() => undefined));
        api();
        const { wrapper } = await open(versionPath);
        const close = () => {
            const event = new Event('beforeunload', { cancelable: true });
            window.dispatchEvent(event);

            return event.defaultPrevented;
        };

        expect(close()).toBe(false);
        await chooseReplacement(wrapper);
        expect(close()).toBe(true);
        wrapper.unmount();
    });

    it('says an import was stopped when its deck is removed under it, and is quiet otherwise', async () => {
        vi.mocked(convertPptxToScene).mockReturnValue(new Promise(() => undefined));
        api();
        const { wrapper } = await open(versionPath);
        expect(wrapper.find('[data-testid="import-dropped"]').exists()).toBe(false);
        await chooseReplacement(wrapper);
        expect(saveButton(wrapper).attributes('disabled')).toBeDefined();

        await wrapper.get('[data-action="remove-slide"]').trigger('click');
        await settle();
        await wrapper.get('[role="dialog"] form').trigger('submit');
        await settle();

        const dropped = wrapper.get('[data-testid="import-dropped"]');
        expect(dropped.text()).toBe(
            'A PowerPoint file was still being prepared when its place on this page changed, so it was stopped and nothing was added. Choose the file again.',
        );
        expect(dropped.attributes('role')).toBe('status');
        // Nothing is left working: Save is back, and the count did not leak.
        expect(saveButton(wrapper).attributes('disabled')).toBeUndefined();
        expect(wrapper.find('[data-testid="save-waits"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="scene-start"]').exists()).toBe(true);
        wrapper.unmount();
    });

    it('says it in Bangla, with the same reasons', async () => {
        vi.mocked(convertPptxToScene).mockReturnValue(new Promise(() => undefined));
        api();
        const mounted = mountWithApp(Root, { locale: 'bn', attachTo: document.body });
        useAuthStore(mounted.pinia).user = makeMe({
            contexts: [{ type: 'platform', key: 'platform' }],
            permissions: [{ scope: 'platform', keys: AUTHOR_KEYS }],
        });
        await mounted.router.push(versionPath);
        await settle();
        await chooseReplacement(mounted.wrapper);

        expect(mounted.wrapper.get('[data-testid="save-waits"]').text()).toBe(
            'একটি PowerPoint ফাইল এখনো তৈরি হচ্ছে। তৈরি হয়ে গেলে সংরক্ষণ করতে পারবেন।',
        );
        expect(mounted.wrapper.get('[data-action="submit"]').attributes('aria-describedby')).toBeTruthy();
        expect(mounted.wrapper.get('[data-testid="workflow-bar"]').text()).toContain(
            'একটি PowerPoint ফাইল এখনো তৈরি হচ্ছে। এগোনোর আগে সেটি তৈরি হওয়া পর্যন্ত অপেক্ষা করুন, অথবা থামিয়ে দিন।',
        );
        mounted.wrapper.unmount();
    });

    it('chooses no file while the page saves, and again once the save is done', async () => {
        const saving = deferred<ReturnType<typeof savedDeck>>();
        api({ saveDocument: vi.fn(() => saving.promise) });
        const { wrapper } = await open(versionPath);
        const pick = () => wrapper.get('[data-testid="scene-pick"]');

        await wrapper.get('[data-testid="lesson-editor"]').trigger('submit');
        await settle();
        expect(saveButton(wrapper).attributes('aria-busy')).toBe('true');
        expect(pick().attributes('disabled')).toBeDefined();
        expect(wrapper.get('[data-testid="scene-file"]').attributes('disabled')).toBeDefined();

        saving.resolve(savedDeck());
        await settle();

        expect(pick().attributes('disabled')).toBeUndefined();
    });

    it('chooses no file while a workflow action runs, and again once it is done', async () => {
        const running = deferred<ReturnType<typeof savedDeck>>();
        api({ submit: vi.fn(() => running.promise) });
        const { wrapper } = await open(versionPath);
        const pick = () => wrapper.get('[data-testid="scene-pick"]');

        await submit(wrapper).trigger('click');
        await settle();
        await wrapper.get('[role="dialog"] form').trigger('submit');
        await settle();
        expect(pick().attributes('disabled')).toBeDefined();

        running.resolve(makeContentVersion({ status: 'in_review', allowed_actions: { discard: true } as never }));
        await settle();

        // The answer is a version the author can no longer edit: the editor is gone, with nothing under way.
        expect(wrapper.find('[data-testid="save-waits"]').exists()).toBe(false);
        expect(wrapper.find('[data-testid="import-dropped"]').exists()).toBe(false);
        wrapper.unmount();
    });
});
