import { afterEach, describe, expect, it, vi } from 'vitest';

import { locateNodes, scaleMetrics } from '@/components/authoring/slides/scene/draw';
import { cleanText, withNumber } from '@/components/authoring/slides/scene/text';
import { SceneConvertError } from '@/components/authoring/slides/scene/errors';
import {
    clampToSlide,
    fitSceneSize,
    LAYER_PAD,
    layerBox,
    minLayerSide,
    readingOrder,
    tapArea,
    TAP_MIN_H,
    TAP_MIN_W,
} from '@/components/authoring/slides/scene/geometry';
import { bytesOfBlob, hashBlob, sha256, sha256Pure } from '@/components/authoring/slides/scene/hash';
import { hasFill, textRectOf } from '@/components/authoring/slides/scene/measure';
import { clip, deriveAlt, labelOf, oneLine } from '@/components/authoring/slides/scene/text';
import { loadPptxDeck } from '@/components/authoring/slides/scene/deck';
import { sceneInvariants } from './sceneInvariants';

import { makeValidScene } from './sceneSamples';

const SLIDE = { w: 1280, h: 720 };
const rect = (x: number, y: number, w: number, h: number) => ({ x, y, w, h });

afterEach(() => {
    document.body.innerHTML = '';
});

describe('tapArea (O-16)', () => {
    it('is the shape box when the shape paints something, clamped to the slide', () => {
        expect(
            tapArea({ rect: rect(508, 415, 211, 137), textRect: rect(560, 450, 100, 60), filled: true }, SLIDE),
        ).toEqual(rect(508, 415, 211, 137));
        expect(tapArea({ rect: rect(1200, 650, 200, 200), textRect: null, filled: true }, SLIDE)).toEqual(
            rect(1200, 650, 80, 70),
        );
    });

    it('is the visible text widened to at least 96 x 64 when the shape paints nothing', () => {
        const area = tapArea(
            { rect: rect(529, 320, 640, 55), textRect: rect(536, 324, 60, 36), filled: false },
            SLIDE,
        )!;

        expect(area.w).toBe(TAP_MIN_W);
        expect(area.h).toBe(TAP_MIN_H);
        // Centred on the text, so two wide empty text boxes never steal each other's taps.
        expect(area.x + area.w / 2).toBeCloseTo(566, 0);
        expect(area.y + area.h / 2).toBeCloseTo(342, 0);
    });

    it('adds a little air around a text larger than the minimum, and keeps the box inside the slide', () => {
        expect(tapArea({ rect: rect(0, 0, 900, 100), textRect: rect(10, 10, 300, 40), filled: false }, SLIDE)).toEqual(
            rect(2, 0, 316, 64),
        );
        expect(
            tapArea({ rect: rect(1250, 700, 30, 20), textRect: rect(1250, 700, 30, 20), filled: false }, SLIDE),
        ).toEqual(rect(1184, 656, 96, 64));
    });

    it('is null for a shape that lies outside the slide', () => {
        expect(tapArea({ rect: rect(2000, 10, 100, 100), textRect: null, filled: true }, SLIDE)).toBeNull();
    });
});

describe('boxes of a scene (O-16)', () => {
    it('clamps to whole pixels inside the slide, or says there is nothing left', () => {
        expect(clampToSlide(rect(-10.5, 5.2, 50.1, 20), SLIDE)).toEqual(rect(0, 5, 40, 21));
        expect(clampToSlide(rect(1278, 10, 100, 100), SLIDE)).toBeNull();
        expect(clampToSlide(rect(10, 10, 3, 50), SLIDE)).toBeNull();
    });

    it('covers the shape box plus 10 px on every side for a layer', () => {
        expect(LAYER_PAD).toBe(10);
        expect(layerBox(rect(100, 200, 50, 40), SLIDE)).toEqual(rect(90, 190, 70, 60));
        expect(layerBox(rect(2, 3, 50, 40), SLIDE)).toEqual(rect(0, 0, 62, 53));
    });

    it('reaches as far as the text sticks out of the shape, the same on both sides of an axis (conv-8)', () => {
        const shape = rect(500, 300, 100, 50);

        // Text 40 px past the right edge only: the picture grows on both sides of x, so it stays centred on the shape.
        expect(layerBox(shape, SLIDE, 0, rect(510, 305, 130, 30))).toEqual(rect(460, 290, 180, 70));
        // Text 25 px above and 12 px below: the larger of the two on both sides.
        expect(layerBox(shape, SLIDE, 0, rect(510, 275, 80, 87))).toEqual(rect(490, 275, 120, 100));
        // Text inside the shape, or no text: the plain 10 px.
        expect(layerBox(shape, SLIDE, 0, rect(505, 305, 90, 40))).toEqual(layerBox(shape, SLIDE));
        expect(layerBox(shape, SLIDE, 0, null)).toEqual(rect(490, 290, 120, 70));
        // The slide's edge still clamps it (text 140 px past the right edge asks for 140 px on both sides).
        expect(layerBox(rect(1200, 600, 70, 50), SLIDE, 0, rect(1210, 610, 200, 20))).toEqual(rect(1060, 590, 220, 70));
    });

    it('orders boxes row by row, left to right within a row of tops 24 px apart', () => {
        const boxes = [
            { id: 'c', ...rect(700, 330, 10, 10) },
            { id: 'a', ...rect(100, 100, 10, 10) },
            { id: 'b', ...rect(500, 118, 10, 10) },
            { id: 'd', ...rect(100, 330, 10, 10) },
        ];

        expect(readingOrder(boxes).map((box) => box.id)).toEqual(['a', 'b', 'd', 'c']);
        expect(boxes.map((box) => box.id)).toEqual(['c', 'a', 'b', 'd']);
    });

    it('keeps a 16:9 slide as it is and scales an enormous or tiny page into the 320…3840 x 180…2160 range', () => {
        expect(fitSceneSize(1280, 720)).toEqual({ w: 1280, h: 720, scale: 1 });
        const large = fitSceneSize(7680, 4320)!;
        expect([large.w, large.h]).toEqual([3840, 2160]);
        expect(large.scale).toBeCloseTo(0.5);
        const small = fitSceneSize(160, 90)!;
        expect([small.w, small.h]).toEqual([320, 180]);
        expect(small.scale).toBe(2);
        expect(fitSceneSize(0, 720)).toBeNull();
        expect(fitSceneSize(100_000, 100)).toBeNull();
    });
});

describe('text of a scene (O-16)', () => {
    it('counts characters, not code units, and cuts at a word with an ellipsis', () => {
        expect(oneLine('  ক\n\n  খ\t গ ')).toBe('ক খ গ');
        expect(clip('abc', 5)).toBe('abc');
        expect(clip('😀'.repeat(10), 4)).toBe('😀😀😀…');
        expect(clip('one two three four', 12)).toBe('one two…');
        expect([...labelOf('ক'.repeat(300))]).toHaveLength(200);
    });

    it('never leaves a word that ends in a colon right before the ellipsis: "Data:…" is an address to the server (conv-4)', () => {
        const run = 'x '.repeat(10);
        const gone = 'x x x x x x x x x x…';

        // The cut falls on the space after "Data:": the word goes with its colon.
        expect(clip(`${run}Data: 12345`, 28)).toBe(gone);

        // Every scheme word the server knows, in any case.
        for (const word of [
            'Tel:',
            'FILE:',
            'about:',
            'sms:',
            'blob:',
            'intent:',
            'callto:',
            'view-source:',
            'ms-excel:',
        ]) {
            expect(clip(`${run}${word} 12345`, 23 + word.length)).toBe(gone);
        }

        // Several in a row, and one with a joiner inside it (the server takes the joiners out before it looks).
        expect(clip(`${run}File: Data: 12345`, 34)).toBe(gone);
        expect(clip(`${run}Da‍ta: 12345`, 29)).toBe(gone);
        // A colon that does not end a scheme word, and a scheme word with nothing after it, stay as they are.
        expect(clip(`${run}Time: 12345`, 28)).toBe(`${run}Time:…`);
        expect(clip(`${run}Data and more`, 28)).toBe(`${run}Data…`);
    });

    it('cuts a Bangla text on a whole letter, never inside a conjunct, where the browser can tell', () => {
        // "ক্ষ" is three code points and, to a reader, one letter: a cut after two would show a lone "ক্".
        const text = 'ক্ষ'.repeat(30);
        const cut = clip(text, 10);
        const wholeLetters =
            [...new Intl.Segmenter(undefined, { granularity: 'grapheme' }).segment('ক্ষ')].length === 1;

        expect([...cut].length).toBeLessThanOrEqual(10);
        expect(cut.endsWith('…')).toBe(true);

        // Older browsers (and ICU) split the conjunct in two letters; then a cut may fall between them.
        if (wholeLetters) {
            expect(cut.slice(0, -1).replace(/ক্ষ/gu, '')).toBe('');
        }
    });

    it("derives the alt text from what the slide shows: descriptions and text in order, each once, else 'slide N'", () => {
        const fallback = 'স্লাইড 4';

        expect(
            deriveAlt({
                shapes: [
                    { descr: ' একটি রোবট ', text: '' },
                    { descr: 'একটি রোবট', text: 'শিরোনাম  লেখা' },
                    { descr: '', text: '' },
                ],
                fallback,
            }),
        ).toEqual({ alt: 'একটি রোবট শিরোনাম লেখা', altAuto: true, source: 'content', removedAddress: false });
        expect(deriveAlt({ shapes: [], fallback })).toEqual({
            alt: fallback,
            altAuto: true,
            source: 'number',
            removedAddress: false,
        });
        expect(deriveAlt({ shapes: [{ descr: '', text: '\u200b \u200d' }], fallback }).source).toBe('number');
    });

    it('never uses a legacy-font text (it would be read out as gibberish) and caps the alt at 600 characters', () => {
        expect(
            deriveAlt({ shapes: [{ descr: '', text: 'wvgvb' }], textUnreliable: true, fallback: 'স্লাইড 2' }).source,
        ).toBe('number');
        expect(
            deriveAlt({
                shapes: [{ descr: 'একটি ছবি', text: 'wvgvb' }],
                textUnreliable: true,
                fallback: 'স্লাইড 2',
            }).alt,
        ).toBe('একটি ছবি');
        expect(
            [...deriveAlt({ shapes: [{ descr: '', text: 'ক '.repeat(500) }], fallback: 'x' }).alt].length,
        ).toBeLessThanOrEqual(600);
    });

    it('fills in the number of a fallback text', () => {
        expect(withNumber('স্লাইড {n}', '৭')).toBe('স্লাইড ৭');
        expect(withNumber('Picture {n} of {n}', '2')).toBe('Picture 2 of 2');
    });
});

describe('cleanText: the plain words the server accepts (O-16)', () => {
    const clean = (text: string, max = 200) => cleanText(text, max);

    it('removes a web address up to the next space, whatever its scheme, and says so', () => {
        expect(clean('দেখো: https://nctb.gov.bd/book তারপর বলো')).toEqual({
            text: 'দেখো: তারপর বলো',
            removedAddress: true,
        });
        expect(clean('Get ftp://files.example.org/a.zip now').text).toBe('Get now');
        expect(clean('a x-custom+v2.1://host/path b').text).toBe('a b');
        expect(clean('visit www.example.org today').text).toBe('visit today');
        expect(clean('mail mailto:a@b.c please').text).toBe('mail please');
        expect(clean('javascript:alert(1)').text).toBe('');
        expect(clean('javascript: is a language').text).toBe('is a language');
        expect(clean('vbscript : x').text).toBe('x');
        expect(clean('see data:text/html;base64,AAAA here').text).toBe('see here');
        expect(clean('call tel:+8801 now').text).toBe('call now');
        expect(clean('file:C:/x and about:blank').text).toBe('and');
    });

    it('keeps what the server calls plain words: a colon after a word is not a scheme', () => {
        expect(clean('Data: 3, 5, 7')).toEqual({ text: 'Data: 3, 5, 7', removedAddress: false });
        expect(clean('Note: tel: later').text).toBe('Note: tel: later');
        expect(clean('সময়: ১০:৩০ এ').text).toBe('সময়: ১০:৩০ এ');
        expect(clean('see sub.www.x and awww.x').text).toBe('see sub. and awww.x');
    });

    it('finds an address hidden by invisible characters, and keeps the joiners elsewhere', () => {
        expect(clean('java\u200dscript:alert(1) x').text).toBe('x');
        expect(clean('ht\u200btps://x.y z').text).toBe('z');
        // The Bangla joiners stay in the words around an address: "র‍্যাব".
        expect(clean('র\u200d্যাব https://x.y').text).toBe('র\u200d্যাব');
    });

    it('writes the full-width brackets for < and >, so a maths slide keeps its meaning', () => {
        expect(clean('৩ < ৫ এবং ৯ > ৭').text).toBe('৩ \uff1c ৫ এবং ৯ \uff1e ৭');
        expect(clean('<b>bold</b> and <!-- x -->').text).not.toMatch(/[<>]/);
        expect(clean('<img src=x onerror=alert(1)>').text).not.toMatch(/[<>]/);
    });

    it('removes control, bidirectional and invisible characters and collapses white space', () => {
        expect(clean('a\u0000b\u0007c\u200Ed\u202Ee\u2066f\u061Cg').text).toBe('abcdefg');
        expect(clean(' ক\t\n  খ\u00a0গ' + String.fromCharCode(0x2028) + 'ঘ ').text).toBe('ক খ গ ঘ');
        expect(clean('x\ud800y').text).toBe('xy');
        expect(clean('a\u00adb\ufeffc\u2060d').text).toBe('abcd');
    });

    it('turns a text with no visible character into nothing', () => {
        expect(clean('').text).toBe('');
        expect(clean('   \n\t ').text).toBe('');
        expect(clean('\u200b\u200c\u200d\u2060\ufeff').text).toBe('');
        expect(clean('\u09cd\u09be').text).toBe('');
        expect(clean('\u3164\uffa0\u2800').text).toBe('');
        expect(clean('https://only.a.link/').text).toBe('');
    });

    it('cuts at the limit, counting characters, with an ellipsis, and the result is still plain', () => {
        const long = clean('শব্দ '.repeat(200), 200).text;

        expect([...long].length).toBeLessThanOrEqual(200);
        expect(long.endsWith('…')).toBe(true);
        expect([...clean('😀'.repeat(300), 200).text]).toHaveLength(200);
        expect(clean('x'.repeat(100_000), 600).text.length).toBeLessThanOrEqual(600);
    });

    it('keeps Bangla digits and letters, and is idempotent', () => {
        const samples = [
            '১২৩ + ৪৫৬ = ৫৭৯',
            'দেখো: https://x.y/z <b> ৩ < ৫',
            'java\u200dscript:x ok',
            'ক্ষ'.repeat(120),
            '\u202Eevil\u202C text',
            'a'.repeat(900),
            'ফাইল file:x data:y tel:1 ok',
            '😀 emoji 👨‍👩‍👧 family',
        ];

        expect(clean('১২৩ + ৪৫৬ = ৫৭৯').text).toBe('১২৩ + ৪৫৬ = ৫৭৯');

        for (const sample of samples) {
            const once = clean(sample, 200).text;

            expect(clean(once, 200).text).toBe(once);
        }
    });

    it("never leaves what the server's patterns refuse, in any mix of the pieces they are made of", () => {
        // A port of SceneValidator::MARKUP (look-behinds and all) as a cross-check of the converter's look-behind-free
        // patterns; the PHP validator itself is fed the committed parity files.
        const markup =
            /[<>]|[a-z][a-z0-9+.\-]*:\/\/|(?<![a-z0-9])www\.|(?<![a-z0-9+.\-])(?:javascript|vbscript|livescript|mailto)\s*:|(?<![a-z0-9+.\-])(?:data|tel|sms|blob|file|about|intent|callto|view-source|ms-[a-z0-9\-]+):\S/iu;
        const invisible = /[\p{Cf}\u115F\u1160\u3164\uFFA0]/gu;
        const pieces = [
            'http://',
            'https://x.y/',
            'ftp://',
            'www.',
            'WWW.x',
            'javascript:',
            'JaVaScRiPt :',
            'vbscript:',
            'mailto:',
            'data:',
            'tel:1',
            'file:',
            'about:',
            'ms-settings:',
            'view-source:',
            '<',
            '>',
            '</b>',
            '<!--',
            ':',
            '//',
            '/',
            '.',
            ' ',
            '  ',
            '\n',
            '\u00a0',
            '\u200d',
            '\u200b',
            '\u200e',
            '\u202e',
            'a',
            'x1',
            'ক',
            '৩',
            'ত্র',
            'ক্ষ',
            '😀',
            '-',
            '+',
        ];
        let seed = 12345;
        const next = () => {
            seed = (Math.imul(seed, 1103515245) + 12345) & 0x7fffffff;

            return seed;
        };

        for (let round = 0; round < 3000; round++) {
            const text = Array.from({ length: 2 + (next() % 8) }, () => pieces[next() % pieces.length]!).join('');
            const { text: plain } = cleanText(text, 200);

            expect(plain.replace(invisible, '')).not.toMatch(markup);
            expect(cleanText(plain, 200).text).toBe(plain);
        }
    });

    it('survives a hostile text without taking long', () => {
        const started = performance.now();

        clean('a'.repeat(100_000) + '://', 600);
        clean('http://'.repeat(50_000), 600);
        clean('www.'.repeat(30_000), 600);

        expect(performance.now() - started).toBeLessThan(3000);
    });
});

describe('SHA-256 of a picture (O-16)', () => {
    const encode = (text: string) => new TextEncoder().encode(text);

    it('matches the known test vectors, in plain code and through the browser', async () => {
        const vectors: [string, string][] = [
            ['', 'e3b0c44298fc1c149afbf4c8996fb92427ae41e4649b934ca495991b7852b855'],
            ['abc', 'ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad'],
            [
                'abcdbcdecdefdefgefghfghighijhijkijkljklmklmnlmnomnopnopq',
                '248d6a61d20638b8e5c026930c3e6039a33ce45964ff2167f6ecedd419db06c1',
            ],
        ];

        for (const [input, digest] of vectors) {
            expect(sha256Pure(encode(input))).toBe(digest);
            expect(await sha256(encode(input))).toBe(digest);
        }

        expect(sha256Pure(encode('a'.repeat(1000)))).toBe(await sha256(encode('a'.repeat(1000))));
    });

    it('falls back to the plain implementation when the browser has no crypto.subtle', async () => {
        vi.stubGlobal('crypto', {});

        expect(await sha256(encode('abc'))).toBe('ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad');
    });

    it('hashes the bytes of a Blob (also where Blob has no arrayBuffer)', async () => {
        const blob = new Blob(['abc'], { type: 'image/png' });

        expect(await hashBlob(blob)).toBe('ba7816bf8f01cfea414140de5dae2223b00361a396177a9cb410ff61f20015ad');
        expect(Array.from(await bytesOfBlob(blob))).toEqual([97, 98, 99]);
        const legacy = new Blob(['abc']);
        Object.defineProperty(legacy, 'arrayBuffer', { value: undefined });
        expect(Array.from(await bytesOfBlob(legacy))).toEqual([97, 98, 99]);
    });
});

describe('SceneConvertError (O-16)', () => {
    it('carries its kind and slide, and is named by its kind', () => {
        const error = new SceneConvertError('SceneSlideFailed', 3);

        expect(error).toBeInstanceOf(Error);
        expect([error.kind, error.slide, error.name]).toEqual(['SceneSlideFailed', 3, 'SceneSlideFailed']);
        expect(error.message).toBe('SceneSlideFailed (slide 3)');
        expect(new SceneConvertError('SceneMacro')).toMatchObject({ slide: null, message: 'SceneMacro' });
    });
});

describe('finding the drawn shapes (O-16)', () => {
    const boxes = [rect(0, 0, 100, 100), rect(200, 0, 100, 100), rect(400, 0, 100, 100)];

    it('trusts the renderer mapping (the last n children) when the shapes lie where the model says', () => {
        const drawn = [rect(0, 0, 1280, 720), ...boxes];

        expect(locateNodes(boxes, 4, (child) => drawn[child]!)).toEqual({ found: [1, 2, 3], repaired: false });
    });

    it('leaves out a shape that lies somewhere else altogether, even when the mapping holds', () => {
        const drawn = [rect(0, 0, 1280, 720), boxes[0]!, rect(900, 500, 100, 100), boxes[2]!];

        expect(locateNodes(boxes, 4, (child) => drawn[child]!).found).toEqual([1, null, 3]);
    });

    it('looks for shapes by their boxes when the mapping does not hold, and never guesses', () => {
        const drawn = [boxes[2]!, boxes[1]!, boxes[0]!];

        expect(locateNodes(boxes, 3, (child) => drawn[child]!)).toEqual({ found: [2, 1, 0], repaired: true });
        // One shape was not drawn: the others are found, that one is not.
        expect(locateNodes(boxes, 2, (child) => [boxes[2]!, boxes[0]!][child]!)).toEqual({
            found: [1, null, 0],
            repaired: true,
        });
    });

    it('takes a shape with no box in the model from the mapping when it holds, and gives it no place when it does not', () => {
        expect(locateNodes([null, boxes[0]!], 2, (child) => [rect(0, 0, 5, 5), boxes[0]!][child]!)).toEqual({
            found: [0, 1],
            repaired: false,
        });

        const drawn = [boxes[1]!, boxes[0]!, rect(5, 5, 5, 5)];

        expect(locateNodes([null, boxes[0]!, boxes[1]!], 3, (child) => drawn[child]!)).toEqual({
            found: [null, 1, 0],
            repaired: true,
        });
    });

    it('moves measured boxes into scene pixels', () => {
        const metrics = { rect: rect(10, 20, 30, 40), textRect: rect(1, 2, 3, 4), text: 'x', filled: true };

        expect(scaleMetrics(metrics, 1)).toBe(metrics);
        expect(scaleMetrics(metrics, 2)).toEqual({
            rect: rect(20, 40, 60, 80),
            textRect: rect(2, 4, 6, 8),
            text: 'x',
            filled: true,
        });
        expect(scaleMetrics({ ...metrics, textRect: null }, 0.5).textRect).toBeNull();
    });
});

describe('measuring a drawn shape (O-16)', () => {
    it('knows a shape that paints a background, a picture or a coloured path from a frame for text', () => {
        const make = (html: string) => {
            const host = document.createElement('div');
            host.innerHTML = html;
            document.body.append(host);

            return host.firstElementChild as HTMLElement;
        };

        expect(hasFill(make('<div style="background-color: rgb(255, 192, 0)">x</div>'))).toBe(true);
        expect(hasFill(make('<div style="background-color: rgba(0, 0, 0, 0)">x</div>'))).toBe(false);
        expect(hasFill(make('<div>x</div>'))).toBe(false);
        expect(hasFill(make('<div><img alt=""></div>'))).toBe(true);
        expect(hasFill(make('<div><svg><path fill="#ffc000"/></svg></div>'))).toBe(true);
        expect(hasFill(make('<div><svg><path fill="none" stroke="none"/></svg></div>'))).toBe(false);
        expect(hasFill(make('<div><svg><path fill="none" stroke="#000" stroke-width="2"/></svg></div>'))).toBe(true);
    });

    it('finds the box around the visible text from its client rects, relative to the slide', () => {
        const element = document.createElement('div');
        element.textContent = 'যোগ';
        document.body.append(element);
        const rects = [
            { left: 110, top: 220, right: 150, bottom: 250, width: 40, height: 30 },
            { left: 100, top: 260, right: 130, bottom: 280, width: 30, height: 20 },
            { left: 0, top: 0, right: 0, bottom: 0, width: 0, height: 0 },
        ];
        const original = document.createRange;
        vi.spyOn(document, 'createRange').mockImplementation(() => {
            const range = original.call(document);
            range.getClientRects = () => rects as unknown as DOMRectList;

            return range;
        });

        expect(textRectOf(element, { left: 100, top: 200 })).toEqual(rect(0, 20, 50, 60));

        const empty = document.createElement('div');
        empty.textContent = '   ';
        expect(textRectOf(empty, { left: 0, top: 0 })).toBeNull();
    });
});

describe('the loader and the converter invariants (O-16)', () => {
    it('loads pptxDeck.ts once, through import(), and hands the same module back', async () => {
        const first = await loadPptxDeck();

        expect(await loadPptxDeck()).toBe(first);
        expect(typeof first.openPptx).toBe('function');
        expect(first.PPTX_MAX_BYTES).toBe(30 * 1024 * 1024);
    });

    it('has an invariant check that finds what the converter must never produce (so a pass means something)', () => {
        const valid = makeValidScene();

        expect(sceneInvariants(valid)).toEqual([]);
        const badTarget = structuredClone(valid);
        badTarget.slides[0]!.hotspots[0]!.jump = { to: 'nowhere' };
        expect(sceneInvariants(badTarget).join('\n')).toContain('jumps to nowhere');
        const badStep = structuredClone(valid);
        badStep.slides[0]!.hotspots[0]!.steps = [{ at: 70_000, op: 'show', layer: 'zz' }];
        expect(sceneInvariants(badStep).join('\n')).toMatch(/steps\[0\]: time 70000[\s\S]*layer zz/);
        const html = structuredClone(valid);
        html.slides[0]!.alt = 'see <b>this</b>';
        expect(sceneInvariants(html).join('\n')).toContain('not plain words');
        const noAlt = structuredClone(valid);
        noAlt.slides[0]!.alt = ' ';
        expect(sceneInvariants(noAlt).join('\n')).toContain('alt');
        const wide = structuredClone(valid);
        wide.slides[0]!.layers[0]!.x = -100;
        expect(sceneInvariants(wide).join('\n')).toContain('overhangs');
        const onNothing = structuredClone(valid);
        onNothing.slides[0]!.hotspots[0]!.layer = 'zz';
        expect(sceneInvariants(onNothing).join('\n')).toContain('sits on layer zz');
        const fast = structuredClone(valid);
        fast.slides[0]!.animations[0] = {
            layer: 'l1',
            effect: {
                kind: 'fade',
                keyframes: [
                    [0, 1],
                    [1, 0],
                ],
                dur: 100,
                repeat: 'indefinite',
                delay: 0,
            },
        };
        expect(sceneInvariants(fast).join('\n')).toContain('faster than 400');
        const unordered = structuredClone(valid);
        unordered.slides[0]!.animations[1] = {
            layer: 'l1',
            effect: {
                kind: 'rotate',
                keyframes: [
                    [0, 0],
                    [0.5, 4],
                    [0.5, -4],
                    [1, 0],
                ],
                dur: 800,
                repeat: 1,
                delay: 0,
            },
        };
        expect(sceneInvariants(unordered).join('\n')).toContain('strictly ascend');
    });
});

describe('a layer picture is large enough for the server (O-16)', () => {
    it('asks for at least 16 pixels on a side, whatever the picture scale', () => {
        expect(minLayerSide(1.25)).toBe(14);
        expect(minLayerSide(0.4167)).toBe(40);
        expect(minLayerSide(2)).toBe(9);
        expect(minLayerSide(0)).toBe(16);
    });

    it('grows a layer that lies almost wholly off the slide, inside the slide, around where it was', () => {
        const side = minLayerSide(1.25);
        const tiny = layerBox({ x: -80, y: 100, w: 76, h: 50 }, SLIDE)!;

        // The shape lies 4 px off the left edge: only 6 px of its padded box is on the slide.
        expect(tiny.w).toBe(6);

        const grown = layerBox({ x: -80, y: 100, w: 76, h: 50 }, SLIDE, side)!;

        expect(grown.w).toBeGreaterThanOrEqual(side);
        expect(grown.h).toBeGreaterThanOrEqual(side);
        expect(grown.x).toBeGreaterThanOrEqual(0);
        expect(grown.x + grown.w).toBeLessThanOrEqual(SLIDE.w);
        expect(grown.y).toBeLessThanOrEqual(tiny.y);
        expect((grown.w * 1.25) | 0).toBeGreaterThanOrEqual(16);
    });

    it('leaves a layer that is large enough alone, and a shape outside the slide still has no layer', () => {
        expect(layerBox(rect(100, 100, 200, 80), SLIDE, 14)).toEqual(layerBox(rect(100, 100, 200, 80), SLIDE));
        expect(layerBox(rect(1400, 100, 200, 80), SLIDE, 14)).toBeNull();
        expect(layerBox(rect(1270, 710, 40, 40), SLIDE, 14)).toEqual(rect(1260, 700, 20, 20));
    });
});
