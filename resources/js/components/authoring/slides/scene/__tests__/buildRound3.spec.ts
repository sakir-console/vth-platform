/**
 * The builder after the third review of the interactive-slides feature (O-16):
 *
 * - C3-1: the text and descriptions of the shapes inside a group that STARTS HIDDEN are not the slide's description
 *   (a feedback bubble grouped with its words would be read out before the child answers);
 * - C3-7: the name of a shape, which a note shows to the author, has no control, bidirectional or invisible
 *   characters and is bounded.
 */
import { describe, expect, it } from 'vitest';

import { cleanSubject, SUBJECT_MAX } from '@/components/authoring/slides/scene/text';
import { groupNotes } from '@/components/authoring/slides/sceneSummary';
import type { Scene } from '@/components/slides/scene/types';

import {
    animScale,
    effect,
    mainSequence,
    runBuild,
    setVisibility,
    target,
    type BuildRun,
    type ShapeSpec,
} from './buildHarness';
import { sceneInvariants } from './sceneInvariants';

const LINK: [string, string] = ['ppaction://hlinksldjump', 'rId4'];

/** A click on `spid` shows `shown`: one interactive sequence, as PowerPoint writes a Trigger. */
const showOnClick = (spid: string, shown: string) =>
    '<p:timing><p:tnLst><p:par><p:cTn id="1" dur="indefinite" nodeType="tmRoot"><p:childTnLst>' +
    `<p:seq><p:cTn id="2" nodeType="interactiveSeq" fill="hold"><p:stCondLst><p:cond evt="onClick" delay="0">${target(spid)}</p:cond></p:stCondLst><p:childTnLst>` +
    `<p:par><p:cTn id="3" fill="hold"><p:stCondLst><p:cond delay="0"/></p:stCondLst><p:childTnLst>${effect('presetID="1" presetClass="entr" nodeType="clickEffect"', setVisibility(shown, 'visible'))}</p:childTnLst></p:cTn></p:par>` +
    '</p:childTnLst></p:cTn></p:seq></p:childTnLst></p:cTn></p:par></p:tnLst></p:timing>';

function asScene(run: BuildRun): Scene {
    const other = { ...run.slide, key: 's2', alt: 'অন্য', layers: [], hotspots: [], animations: [], onEnter: [] };

    return {
        v: 1,
        size: { w: 1280, h: 720 },
        start: run.slide.key,
        slides: [run.slide, other, { ...other, key: 's3' }],
    };
}

const TITLE: ShapeSpec = { id: '2', name: 'Title', text: 'What is 6 x 7?', rect: [100, 40, 800, 80] };
const BUTTON: ShapeSpec = { id: '20', name: 'Answer', text: '42', filled: true, rect: [100, 500, 200, 80] };
/** The group is the one node of the drawn slide, with its own id; its children are no nodes. */
const GROUP: ShapeSpec = { id: '910', name: 'Feedback', filled: true, rect: [400, 300, 400, 160] };

describe('the text of a group that starts hidden is not the slide’s description (C3-1)', () => {
    it('a feedback bubble grouped with its words, shown on a click: the alt holds only what is visible', async () => {
        const run = await runBuild({
            shapes: [
                TITLE,
                BUTTON,
                GROUP,
                {
                    id: '10',
                    name: 'Words',
                    text: 'Correct! The answer is 42',
                    descr: 'A green tick',
                    group: '910',
                    located: false,
                },
            ],
            timing: showOnClick('20', '910'),
        });

        // The group is the hidden layer; the child is not a node of its own.
        expect(run.slide.layers).toMatchObject([{ key: 'l910', hidden: true }]);
        expect(run.slide.alt).toBe('What is 6 x 7? 42');
        expect(run.slide.alt).not.toContain('Correct');
        expect(run.slide.alt).not.toContain('green tick');
        expect(sceneInvariants(asScene(run))).toEqual([]);
    });

    it('leaves out the picture descriptions of a hidden group too, and the text of a group inside a group', async () => {
        const run = await runBuild({
            shapes: [
                TITLE,
                BUTTON,
                GROUP,
                { id: '920', name: 'Inner', group: '910', rect: [410, 310, 300, 100] },
                { id: '30', name: 'Tick', picture: true, descr: 'The answer is forty-two', group: '920' },
                { id: '31', name: 'Words', text: 'Well done, a deep one', group: '920', located: false },
                { id: '32', name: 'Words 2', text: 'Another hidden line', group: '910', located: false },
            ],
            timing: showOnClick('20', '910'),
        });

        expect(run.slide.layers).toMatchObject([{ key: 'l910', hidden: true }]);
        expect(run.slide.alt).toBe('What is 6 x 7? 42');
    });

    it('keeps the text and descriptions of a group that is shown from the start', async () => {
        const run = await runBuild({
            shapes: [
                TITLE,
                GROUP,
                { id: '10', name: 'Words', text: 'Six times seven', descr: 'A blue box', group: '910', located: false },
                { id: '11', name: 'Picture', picture: true, descr: 'A calculator', group: '910', located: false },
            ],
        });

        expect(run.slide.layers).toEqual([]);
        expect(run.slide.alt).toBe('What is 6 x 7? A blue box Six times seven A calculator');
    });

    it('keeps the text of a group that only pulses: it is a layer, but it does not start hidden', async () => {
        const run = await runBuild({
            shapes: [TITLE, GROUP, { id: '10', name: 'Words', text: 'Six times seven', group: '910', located: false }],
            timing: mainSequence([
                {
                    auto: true,
                    effects: effect(
                        'presetID="26" presetClass="emph" nodeType="withEffect"',
                        animScale('910', 105_000, 500, ''),
                    ),
                },
            ]),
        });

        expect(run.slide.layers).toMatchObject([{ key: 'l910', hidden: false }]);
        expect(run.slide.alt).toBe('What is 6 x 7? Six times seven');
    });

    it('keeps the text of a visible group next to a hidden one, and leaves out only the hidden one’s', async () => {
        const run = await runBuild({
            shapes: [
                TITLE,
                BUTTON,
                { id: '800', name: 'Question box', filled: true, rect: [100, 150, 500, 100] },
                { id: '12', name: 'Hint', text: 'Think of 6 sevens', group: '800', located: false },
                GROUP,
                { id: '10', name: 'Words', text: 'Correct! The answer is 42', group: '910', located: false },
            ],
            timing: showOnClick('20', '910'),
        });

        expect(run.slide.alt).toBe('What is 6 x 7? 42 Think of 6 sevens');
    });

    it('a group that appears by itself is treated like a plain shape that does: its text is not in the alt (round 4)', async () => {
        // An automatic Appear (with the previous effect, at 0 ms or later) makes the layer start hidden and puts a show step
        // on entry. A plain shape's words have never been part of the slide's description then, and a group's are not
        // either: the two are one rule, "what starts hidden is not what the slide shows when it appears". A slide whose
        // only words are in such a part gets the numbered fallback and the note; one that has other words keeps them.
        const appears = (spid: string, delay: number) =>
            mainSequence([
                {
                    auto: true,
                    effects: effect(
                        'presetID="1" presetClass="entr" nodeType="withEffect"',
                        setVisibility(spid, 'visible'),
                        delay,
                    ),
                },
            ]);
        const words: ShapeSpec = { id: '10', name: 'Words', text: 'Welcome friends', rect: [100, 200, 600, 80] };

        for (const delay of [0, 500]) {
            const plain = await runBuild({ shapes: [words], timing: appears('10', delay) });
            const group = await runBuild({
                shapes: [GROUP, { ...words, group: '910', located: false }],
                timing: appears('910', delay),
            });
            const withTitle = await runBuild({
                shapes: [TITLE, GROUP, { ...words, group: '910', located: false }],
                timing: appears('910', delay),
            });

            for (const [name, run] of [
                ['plain shape', plain],
                ['group', group],
            ] as const) {
                const key = run.slide.layers[0]!.key;

                expect(run.slide.layers, name).toMatchObject([{ hidden: true }]);
                expect(run.slide.onEnter, name).toEqual([{ at: delay, op: 'show', layer: key }]);
                expect(run.slide.alt, name).toBe('স্লাইড 1');
                expect(
                    run.notes.map((note) => note.code),
                    name,
                ).toContain('alt_missing');
            }

            expect(withTitle.slide.alt).toBe('What is 6 x 7?');
            expect(withTitle.notes.map((note) => note.code)).not.toContain('alt_missing');
        }
    });

    it('a button inside a hidden group is not a button on the slide, and no label takes the words of the group', async () => {
        const run = await runBuild({
            shapes: [
                TITLE,
                BUTTON,
                GROUP,
                {
                    id: '10',
                    name: 'Next arrow',
                    text: 'Correct! Go on',
                    shapeLink: LINK,
                    filled: true,
                    group: '910',
                    located: false,
                },
            ],
            timing: showOnClick('20', '910'),
        });

        // The tap area of a child of a group cannot be found (the drawn slide holds the group, not its children):
        // it is reported, and no button is made, so no button name can hold the hidden words.
        expect(run.notes.map((note) => [note.code, note.subject])).toContainEqual(['shape_in_group', 'Next arrow']);
        expect(run.slide.hotspots.map((hotspot) => hotspot.label).join(' ')).not.toContain('Correct');
        expect(run.slide.alt).toBe('What is 6 x 7? 42');
    });

    it('a link on the hidden group itself sits on its layer, so it is inert until the group appears', async () => {
        const run = await runBuild({
            shapes: [
                TITLE,
                BUTTON,
                { ...GROUP, shapeLink: LINK, descr: 'Go on' },
                { id: '10', name: 'Words', text: 'Correct! The answer is 42', group: '910', located: false },
            ],
            timing: showOnClick('20', '910'),
        });

        expect(run.slide.hotspots.find((hotspot) => hotspot.key === 'h910')).toMatchObject({ layer: 'l910' });
        expect(run.slide.alt).toBe('What is 6 x 7? 42');
    });
});

describe('the name of a shape in a note is plain (C3-7)', () => {
    const subjectsOf = async (name: string) => {
        const run = await runBuild({
            shapes: [
                { id: '3', name, text: '৮', inGroup: true, located: false },
                { id: '5', text: 'ঠিক' },
            ],
            timing: showOnClick('3', '5'),
        });

        return run.notes.filter((note) => note.code === 'shape_in_group').map((note) => note.subject);
    };

    it('takes out an unclosed right-to-left override, isolates, marks and invisible characters', async () => {
        expect(await subjectsOf('Oval \u202e7 evil\u2066x\u200b\u200e\u061c\u00ad\ufeff\u2060 end')).toEqual([
            'Oval 7 evilx end',
        ]);
    });

    it('takes out control characters, makes line breaks spaces and keeps the joiners Bangla is written with', async () => {
        expect(await subjectsOf('এক\n\tদুই র\u200d্য ক\u200cষ')).toEqual(['এক দুই র\u200d্য ক\u200cষ']);
    });

    it('keeps no more than a bound of characters of a huge name, cut at a whole character', async () => {
        const [subject] = await subjectsOf('😀'.repeat(50_000));

        expect([...subject!]).toHaveLength(SUBJECT_MAX);
        expect(subject).toBe('😀'.repeat(SUBJECT_MAX));
    });

    it('has no subject when nothing readable is left of the name', async () => {
        expect(await subjectsOf('\u202e\u200b \u2066')).toEqual([null]);
    });

    it('is what the Studio then shortens and prints', async () => {
        const run = await runBuild({
            shapes: [
                { id: '3', name: `A\u202e${'x'.repeat(100)}`, text: '৮', inGroup: true, located: false },
                { id: '5', text: 'ঠিক' },
            ],
            timing: showOnClick('3', '5'),
        });
        const [group] = groupNotes(run.notes.filter((note) => note.code === 'shape_in_group'));

        expect(group!.subjects.map((subject) => subject.subject)).toEqual([`A${'x'.repeat(38)}…`]);
    });

    it('cleanSubject on its own: whitespace collapsed, NFC, null for nothing', () => {
        // A letter and a combining accent become the one letter (NFC); the tab and the spaces become one space.
        expect(cleanSubject(`  e${String.fromCharCode(0x301)}\t b  `)).toBe('é b');
        // XML cannot carry most control characters, so a name read from a file never has them; the function drops them.
        expect(cleanSubject(`a${String.fromCharCode(7)}b${String.fromCharCode(0x7f)}c`)).toBe('abc');
        expect(cleanSubject('')).toBeNull();
        expect(cleanSubject(' \u202e ')).toBeNull();
        expect(cleanSubject('\ud800')).toBeNull();
        // Web addresses and brackets are a name's own business: it is printed as text, never as markup.
        expect(cleanSubject('<b>www.x.test</b>')).toBe('<b>www.x.test</b>');
    });
});
