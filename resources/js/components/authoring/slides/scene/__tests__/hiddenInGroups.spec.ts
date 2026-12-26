/**
 * A shape hidden in PowerPoint's Selection Pane inside a group (conv-9, second review of O-16). The renderer never
 * reads the `hidden` flag, so it would draw such a shape with its group and the hint, answer or banner the author hid
 * would reach the group's picture. The converter takes those shapes out of the slide before the renderer reads it
 * (`removeHiddenInGroups`, run by `containFiles` on every slide of the package).
 *
 * What is proved here is the part this file owns: which shapes leave the XML, which stay, and that opening a deck
 * does it. That the renderer then really draws no hidden child is looked at in the browser, not here.
 */
import { describe, expect, it, vi } from 'vitest';

import { containFiles, removeHiddenInGroups, type RendererFiles } from '@/components/authoring/slides/pptxDeck';
import { loadPptxDeck } from '@/components/authoring/slides/scene/deck';
import { parseShapes } from '@/components/authoring/slides/scene/slideXml';

import { deckOf, fakeSceneDeps, slideOf } from './fakeScene';

const sp = (id: number, text: string, hidden = false) =>
    `<p:sp><p:nvSpPr><p:cNvPr id="${id}" name="Shape ${id}"${hidden ? ' hidden="1"' : ''}/></p:nvSpPr><p:txBody><a:p><a:r><a:t>${text}</a:t></a:r></a:p></p:txBody></p:sp>`;
const group = (id: number, children: string, hidden = false) =>
    `<p:grpSp><p:nvGrpSpPr><p:cNvPr id="${id}" name="Group ${id}"${hidden ? ' hidden="1"' : ''}/></p:nvGrpSpPr>` +
    `<p:grpSpPr><a:xfrm><a:off x="100" y="100"/><a:ext cx="900" cy="500"/><a:chOff x="0" y="0"/><a:chExt cx="900" cy="500"/></a:xfrm></p:grpSpPr>${children}</p:grpSp>`;

/** The ids of the shapes left in a slide, in document order. */
const idsOf = (xml: string) => parseShapes(xml).map((shape) => shape.id);

describe('the shapes hidden inside a group leave the slide the renderer reads (conv-9)', () => {
    it('takes a hidden child out of a visible group and keeps its visible neighbours and the group itself', () => {
        const xml = slideOf(group(10, sp(11, 'প্রশ্ন') + sp(12, 'ইঙ্গিত', true) + sp(13, 'উত্তর')));
        const result = removeHiddenInGroups(xml);

        expect(idsOf(xml)).toEqual(['10', '11', '12', '13']);
        expect(idsOf(result)).toEqual(['10', '11', '13']);
        expect(result).not.toContain('ইঙ্গিত');
        expect(result).toContain('প্রশ্ন');
        // The group keeps its own box: the places of the shapes that stay do not depend on the ones that went.
        expect(result).toMatch(/<a:ext cx="900" cy="500"\/><a:chOff x="0" y="0"\/><a:chExt cx="900" cy="500"\/>/);
    });

    it('takes a hidden group out of a group with everything inside it, and a hidden child of a nested visible group', () => {
        const xml = slideOf(
            group(
                10,
                sp(11, 'এক') +
                    group(20, sp(21, 'গোপন এক') + sp(22, 'গোপন দুই'), true) +
                    group(30, sp(31, 'দুই') + sp(32, 'গোপন তিন', true)),
            ),
        );

        expect(idsOf(removeHiddenInGroups(xml))).toEqual(['10', '11', '30', '31']);
    });

    it('leaves a hidden shape or group of the slide itself to the converter (it is dropped from the pictures by its place)', () => {
        const xml = slideOf(
            sp(2, 'দৃশ্য') + sp(3, 'লুকানো', true) + group(4, sp(5, 'ভেতরে') + sp(6, 'ভেতরে লুকানো', true), true),
        );
        const result = removeHiddenInGroups(xml);

        // Nothing outside a group moves; the hidden group is still a node of the slide, with its children as they were
        // (a hidden child of an already hidden group is taken out too: it is in a group).
        expect(idsOf(result)).toEqual(['2', '3', '4', '5']);
        expect(parseShapes(result).find((shape) => shape.id === '3')).toMatchObject({ hidden: true });
        expect(parseShapes(result).find((shape) => shape.id === '4')).toMatchObject({ hidden: true });
    });

    it('returns the very same text when nothing is hidden in a group, or when the XML does not parse', () => {
        const plain = slideOf(group(10, sp(11, 'এক') + sp(12, 'দুই')));
        const off = slideOf(group(10, sp(11, 'এক')).replace('name="Group 10"', 'name="Group 10" hidden="0"'));
        const broken = '<p:sld><p:cSld hidden="1">';

        expect(removeHiddenInGroups(plain)).toBe(plain);
        expect(removeHiddenInGroups(off)).toBe(off);
        expect(removeHiddenInGroups(broken)).toBe(broken);
        expect(removeHiddenInGroups('')).toBe('');
    });

    it('takes hidden="true" too, as PowerPoint and other writers spell it', () => {
        const xml = slideOf(
            group(10, sp(11, 'এক') + sp(12, 'দুই').replace('name="Shape 12"', 'name="S" hidden="true"')),
        );

        expect(idsOf(removeHiddenInGroups(xml))).toEqual(['10', '11']);
    });

    it('is done to the slides of a package and to nothing else: a layout or a master is left as it is', () => {
        const xml = slideOf(group(10, sp(11, 'এক') + sp(12, 'গোপন', true)));
        const layout = `<p:sldLayout xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main" xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main"><p:cSld><p:spTree>${group(40, sp(41, 'এক') + sp(42, 'গোপন', true))}</p:spTree></p:cSld></p:sldLayout>`;
        const files = {
            presentationRels: '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships"/>',
            slideRels: new Map(),
            slideLayoutRels: new Map(),
            slideMasterRels: new Map(),
            slides: new Map([['ppt/slides/slide1.xml', xml]]),
            slideLayouts: new Map([['ppt/slideLayouts/slideLayout1.xml', layout]]),
        } as unknown as RendererFiles;

        containFiles(files);

        expect(idsOf((files.slides as Map<string, string>).get('ppt/slides/slide1.xml')!)).toEqual(['10', '11']);
        expect(idsOf((files.slideLayouts as Map<string, string>).get('ppt/slideLayouts/slideLayout1.xml')!)).toEqual([
            '40',
            '41',
            '42',
        ]);
    });

    it('happens when a deck is opened: the renderer is handed the slide without the hidden child', async () => {
        const bytes = await deckOf([slideOf(group(10, sp(11, 'দৃশ্য') + sp(12, 'গোপন ইঙ্গিত', true)))]);
        const fake = await fakeSceneDeps(bytes);
        const deck = await loadPptxDeck();
        const opened = await deck.openPptx(bytes, fake.deps);
        const [first] = vi.mocked(fake.renderer.parseZipLazyMedia).mock.results;
        const files = (await first!.value) as RendererFiles;

        opened.close();

        const handed = (files.slides as Map<string, string>).get('ppt/slides/slide1.xml')!;

        expect(handed).toContain('দৃশ্য');
        expect(handed).not.toContain('গোপন ইঙ্গিত');
    });
});
