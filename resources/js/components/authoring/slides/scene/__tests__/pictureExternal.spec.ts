/**
 * A picture linked from the internet (`r:link` with an outside target, PowerPoint's "Link to File") is taken out of
 * the slide before it is drawn and never fetched (`openPptx`, `containFiles`). The converter then tells the author, per
 * slide, that it was left out (r3-rules-1): the old picture importer did, and "reported to the author and left out,
 * never guessed" is the rule of D-238.
 */
import { afterEach, describe, expect, it } from 'vitest';

import { convertPptxToScene } from '@/components/authoring/slides/scene/convert';

import { TEXTS } from './buildHarness';
import { deckOf, fakeSceneDeps, shapeOf, slideOf, type FakeOptions } from './fakeScene';

afterEach(() => {
    document.body.innerHTML = '';
});

/** A picture whose bytes are outside the file (`r:link`). */
const linked = (id: number, rId: string) =>
    `<p:pic><p:nvPicPr><p:cNvPr id="${id}" name="Web picture ${id}"/><p:cNvPicPr/><p:nvPr/></p:nvPicPr>` +
    `<p:blipFill><a:blip r:link="${rId}"/><a:stretch><a:fillRect/></a:stretch></p:blipFill>` +
    '<p:spPr><a:xfrm><a:off x="95250" y="95250"/><a:ext cx="1905000" cy="952500"/></a:xfrm></p:spPr></p:pic>';
/** A picture inside the file (`r:embed`). */
const embedded = (id: number, rId: string) => linked(id, rId).replace('r:link=', 'r:embed=');

const OUTSIDE = (rId: string, address: string): [string, string, string, boolean] => [rId, 'image', address, true];

async function convert(deck: ArrayBuffer, options: FakeOptions = { relationships: true }) {
    const fake = await fakeSceneDeps(deck, options);

    return convertPptxToScene(deck, { texts: TEXTS }, fake.deps);
}

const pictureNotes = (notes: { code: string }[]) => notes.filter((note) => note.code === 'picture_external');

describe('pictures linked from the internet are reported, once per slide, with how many (r3-rules-1)', () => {
    it('says so for each slide that lost one, counting its pictures, and for no other slide', async () => {
        const deck = await deckOf(
            [
                slideOf(shapeOf(2, [100, 40, 800, 80], 'প্রথম') + linked(3, 'rId7') + linked(4, 'rId8')),
                slideOf(shapeOf(2, [100, 40, 800, 80], 'দ্বিতীয়') + embedded(3, 'rId7')),
                slideOf(shapeOf(2, [100, 40, 800, 80], 'তৃতীয়') + linked(3, 'rId9') + embedded(4, 'rId7')),
            ],
            [],
            {
                1: [OUTSIDE('rId7', 'https://example.invalid/a.png'), OUTSIDE('rId8', 'http://example.invalid/b.png')],
                2: [['rId7', 'image', '../media/image1.png']],
                3: [OUTSIDE('rId9', 'https://example.invalid/c.png'), ['rId7', 'image', '../media/image1.png']],
            },
        );
        const { notes } = await convert(deck);

        expect(pictureNotes(notes)).toEqual([
            {
                slide: 1,
                level: 'warning',
                code: 'picture_external',
                detail: '2 pictures are linked from the internet instead of saved inside the file, so they are left out',
                subject: null,
            },
            {
                slide: 3,
                level: 'warning',
                code: 'picture_external',
                detail: '1 picture is linked from the internet instead of saved inside the file, so it is left out',
                subject: null,
            },
        ]);
    });

    it('makes no note for a deck whose pictures are all inside the file', async () => {
        const deck = await deckOf([slideOf(shapeOf(2, [100, 40, 800, 80], 'এক') + embedded(3, 'rId7'))], [], {
            1: [['rId7', 'image', '../media/image1.png']],
        });

        expect(pictureNotes((await convert(deck)).notes)).toEqual([]);
    });

    it('says nothing about a hidden slide that is not kept: the child never sees it', async () => {
        const deck = await deckOf(
            [
                slideOf(shapeOf(2, [100, 40, 800, 80], 'দৃশ্য')),
                slideOf(shapeOf(2, [100, 40, 800, 80], 'লুকানো') + linked(3, 'rId7'), { hidden: true }),
            ],
            [],
            { 2: [OUTSIDE('rId7', 'https://example.invalid/hidden.png')] },
        );
        const { draft, notes } = await convert(deck);

        expect(draft.slides.map((slide) => slide.key)).toEqual(['s1']);
        expect(pictureNotes(notes)).toEqual([]);
    });

    it('is the renderer’s package that knows: a fake that hands over no relationships reports nothing', async () => {
        const deck = await deckOf([slideOf(shapeOf(2, [100, 40, 800, 80], 'এক') + linked(3, 'rId7'))], [], {
            1: [OUTSIDE('rId7', 'https://example.invalid/a.png')],
        });

        expect(pictureNotes((await convert(deck, {})).notes)).toEqual([]);
    });
});
