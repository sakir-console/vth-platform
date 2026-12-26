import { describe, expect, it } from 'vitest';

import {
    LINK_LIMITS,
    parseLinkReport,
    parseLinks,
    parseMedia,
    parseShapes,
    parseSlideXml,
    parseTiming,
    TIMING_LIMITS,
} from '@/components/authoring/slides/scene/slideXml';
import { Parts } from '@/components/authoring/slides/scene/parts';

import { sceneFixtureBytes } from './fakeScene';

const NS =
    'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"';

const sld = (inner: string) => `<p:sld ${NS}>${inner}</p:sld>`;
const tree = (shapes: string) => `<p:cSld><p:spTree>${shapes}</p:spTree></p:cSld>`;
const target = (spid: string | number) => `<p:tgtEl><p:spTgt spid="${spid}"/></p:tgtEl>`;
const set = (spid: string, value: string, delay = 0) =>
    `<p:set><p:cBhvr><p:cTn id="9" dur="1" fill="hold"><p:stCondLst><p:cond delay="${delay}"/></p:stCondLst></p:cTn>${target(spid)}` +
    `<p:attrNameLst><p:attrName>style.visibility</p:attrName></p:attrNameLst></p:cBhvr><p:to><p:strVal val="${value}"/></p:to></p:set>`;

/** A slide whose timing tree is a main sequence with these groups (`wait` groups wait for a click on the slide). */
function mainSeq(groups: { wait: boolean; delay?: number; effects: string }[]): string {
    return sld(
        '<p:cSld><p:spTree/></p:cSld><p:timing><p:tnLst><p:par><p:cTn id="1" dur="indefinite" nodeType="tmRoot"><p:childTnLst>' +
            '<p:seq><p:cTn id="2" dur="indefinite" nodeType="mainSeq"><p:childTnLst>' +
            groups
                .map(
                    (group) =>
                        `<p:par><p:cTn id="3" fill="hold"><p:stCondLst>${group.wait ? '<p:cond delay="indefinite"/>' : '<p:cond delay="indefinite"/><p:cond evt="onBegin" delay="0"><p:tn val="2"/></p:cond>'}</p:stCondLst>` +
                        `<p:childTnLst><p:par><p:cTn id="4" fill="hold"><p:stCondLst><p:cond delay="${group.delay ?? 0}"/></p:stCondLst>` +
                        `<p:childTnLst>${group.effects}</p:childTnLst></p:cTn></p:par></p:childTnLst></p:cTn></p:par>`,
                )
                .join('') +
            '</p:childTnLst></p:cTn></p:seq></p:childTnLst></p:cTn></p:par></p:tnLst></p:timing>',
    );
}

const effect = (attrs: string, inner: string, delay = 0) =>
    `<p:par><p:cTn id="5" ${attrs} fill="hold"><p:stCondLst><p:cond delay="${delay}"/></p:stCondLst><p:childTnLst>${inner}</p:childTnLst></p:cTn></p:par>`;

const pulse = (spid: string, repeat = '4000') =>
    effect(
        `presetID="26" presetClass="emph" repeatCount="${repeat}" nodeType="withEffect"`,
        `<p:animEffect transition="out" filter="fade"><p:cBhvr><p:cTn id="6" dur="1000" tmFilter="0, 0; .2, .5; .8, .5; 1, 0"/>${target(spid)}</p:cBhvr></p:animEffect>` +
            `<p:animScale><p:cBhvr><p:cTn id="7" dur="500" autoRev="1" fill="hold"/>${target(spid)}</p:cBhvr><p:by x="105000" y="105000"/></p:animScale>`,
    );

const interactive = (trigger: string, effects: string) =>
    sld(
        '<p:cSld><p:spTree/></p:cSld><p:timing><p:tnLst><p:par><p:cTn id="1" dur="indefinite" nodeType="tmRoot"><p:childTnLst>' +
            `<p:seq><p:cTn id="2" nodeType="interactiveSeq" fill="hold"><p:stCondLst>${trigger}</p:stCondLst><p:childTnLst>` +
            `<p:par><p:cTn id="3" fill="hold"><p:stCondLst><p:cond delay="0"/></p:stCondLst><p:childTnLst>${effects}</p:childTnLst></p:cTn></p:par>` +
            '</p:childTnLst></p:cTn></p:seq></p:childTnLst></p:cTn></p:par></p:tnLst></p:timing>',
    );

describe('parseTiming (O-16)', () => {
    it('reports no timing for a slide without one, for empty text and for XML that does not parse', () => {
        const none = { hasTiming: false, effects: [], truncated: false };

        expect(parseTiming(sld('<p:cSld/>'))).toEqual(none);
        expect(parseTiming('')).toEqual(none);
        expect(parseTiming('<p:sld><unclosed>')).toEqual(none);
    });

    it('reads Pulse: a fade through a time function and a scale that goes back, four times', () => {
        const model = parseTiming(mainSeq([{ wait: false, effects: pulse('9') }]));

        expect(model.hasTiming).toBe(true);
        expect(model.effects).toHaveLength(1);
        const [pulseEffect] = model.effects;
        expect(pulseEffect).toMatchObject({
            presetClass: 'emph',
            presetId: 26,
            nodeType: 'withEffect',
            repeat: 4,
            delay: 0,
            seqType: 'mainSeq',
            startsWithSlide: true,
            waitsForClick: false,
            trigger: null,
        });
        expect(pulseEffect!.behaviours).toEqual([
            expect.objectContaining({
                type: 'animEffect',
                spid: '9',
                partial: false,
                dur: 1000,
                filter: 'fade',
                transition: 'out',
                tmFilter: '0, 0; .2, .5; .8, .5; 1, 0',
            }),
            expect.objectContaining({ type: 'animScale', spid: '9', dur: 500, autoRev: true, by: [1.05, 1.05] }),
        ]);
    });

    it('reads a repeat of "indefinite", and an effect with no repeat as 1', () => {
        const model = parseTiming(
            mainSeq([
                {
                    wait: false,
                    effects:
                        pulse('9', 'indefinite') + effect('presetID="32" presetClass="emph" nodeType="withEffect"', ''),
                },
            ]),
        );

        expect(model.effects.map((item) => item.repeat)).toEqual(['indefinite', 1]);
    });

    it('reads Teeter: animRot steps in sixty-thousandths of a degree, each with its own start', () => {
        const strokes = [
            [120000, 100, 0],
            [-240000, 200, 200],
            [240000, 200, 400],
        ]
            .map(
                ([by, dur, delay]) =>
                    `<p:animRot by="${by}"><p:cBhvr><p:cTn id="8" dur="${dur}" fill="hold"><p:stCondLst><p:cond delay="${delay}"/></p:stCondLst></p:cTn>${target('13')}` +
                    '<p:attrNameLst><p:attrName>r</p:attrName></p:attrNameLst></p:cBhvr></p:animRot>',
            )
            .join('');
        const [teeter] = parseTiming(
            mainSeq([
                { wait: false, effects: effect('presetID="32" presetClass="emph" nodeType="withEffect"', strokes) },
            ]),
        ).effects;

        expect(teeter!.behaviours.map((b) => [b.type, b.byDeg, b.dur, b.delay, b.attr])).toEqual([
            ['animRot', 2, 100, 0, ['r']],
            ['animRot', -4, 200, 200, ['r']],
            ['animRot', 4, 200, 400, ['r']],
        ]);
    });

    it('adds the start delay of the groups an effect sits in to its own', () => {
        const [delayed] = parseTiming(
            mainSeq([
                {
                    wait: false,
                    delay: 700,
                    effects: effect('presetID="1" presetClass="entr" nodeType="withEffect"', set('3', 'visible'), 500),
                },
            ]),
        ).effects;

        expect(delayed!.delay).toBe(1200);
    });

    it('tells a group that starts with the slide from one that waits for a click on the slide', () => {
        const model = parseTiming(
            mainSeq([
                {
                    wait: false,
                    effects: effect('presetID="1" presetClass="entr" nodeType="withEffect"', set('3', 'visible')),
                },
                {
                    wait: true,
                    effects: effect('presetID="10" presetClass="entr" nodeType="clickEffect"', set('4', 'visible')),
                },
            ]),
        );

        expect(model.effects.map((item) => [item.startsWithSlide, item.waitsForClick])).toEqual([
            [true, false],
            [false, true],
        ]);
    });

    it('reads an interactive sequence started by a click on a shape: its trigger, steps and delays', () => {
        const model = parseTiming(
            interactive(
                `<p:cond evt="onClick" delay="0">${target('20')}</p:cond>`,
                effect('presetID="1" presetClass="entr" nodeType="clickEffect"', set('15', 'visible')) +
                    effect('presetID="1" presetClass="exit" nodeType="afterEffect"', set('15', 'hidden'), 1500),
            ),
        );

        expect(model.effects).toHaveLength(2);
        expect(model.effects.every((item) => item.seqType === 'interactiveSeq')).toBe(true);
        expect(model.effects.every((item) => item.trigger?.on === 'click' && item.trigger.spid === '20')).toBe(true);
        expect(model.effects.map((item) => [item.presetClass, item.delay])).toEqual([
            ['entr', 0],
            ['exit', 1500],
        ]);
        expect(model.effects[0]!.behaviours[0]).toMatchObject({
            type: 'set',
            spid: '15',
            value: 'visible',
            attr: ['style.visibility'],
        });
        expect(model.effects[1]!.behaviours[0]).toMatchObject({ value: 'hidden' });
    });

    it('marks an interactive sequence that starts any other way (hover) as "other"', () => {
        const [hover] = parseTiming(
            interactive(
                `<p:cond evt="onMouseOver" delay="0">${target('20')}</p:cond>`,
                effect('presetID="1" presetClass="entr" nodeType="clickEffect"', set('15', 'visible')),
            ),
        ).effects;

        expect(hover!.trigger).toEqual({ on: 'other', evt: 'onMouseOver' });
    });

    it('marks a target that is a piece of a shape (a paragraph) as partial, and one that is not a shape as no shape', () => {
        const [first] = parseTiming(
            mainSeq([
                {
                    wait: false,
                    effects: effect(
                        'presetID="1" presetClass="entr" nodeType="withEffect"',
                        '<p:set><p:cBhvr><p:cTn id="9" dur="1"/><p:tgtEl><p:spTgt spid="4"><p:txEl><p:pRg st="0" end="0"/></p:txEl></p:spTgt></p:tgtEl>' +
                            '<p:attrNameLst><p:attrName>style.visibility</p:attrName></p:attrNameLst></p:cBhvr><p:to><p:strVal val="visible"/></p:to></p:set>' +
                            `<p:set><p:cBhvr><p:cTn id="9" dur="1"/><p:tgtEl><p:sldTgt/></p:tgtEl></p:cBhvr></p:set>`,
                    ),
                },
            ]),
        ).effects;

        expect(first!.behaviours.map((b) => [b.spid, b.partial])).toEqual([
            ['4', true],
            [null, false],
        ]);
    });

    it('reads the fixture: Start slide has three emphasis shapes, the question slide two click sequences', async () => {
        const parts = new Parts(new Uint8Array(sceneFixtureBytes()), (input) => input);
        const first = parseTiming((await parts.read('ppt/slides/slide1.xml'))!);
        const second = parseTiming((await parts.read('ppt/slides/slide2.xml'))!);

        expect(new Set(first.effects.flatMap((item) => item.behaviours.map((b) => b.spid)))).toEqual(
            new Set(['9', '11', '13']),
        );
        expect(first.effects.every((item) => item.presetClass === 'emph' && item.startsWithSlide)).toBe(true);
        expect(
            second.effects
                .filter((item) => item.trigger?.on === 'click')
                .map((item) => (item.trigger as { spid: string }).spid),
        ).toEqual(['20', '20', '22', '22']);
    });
});

describe('parseLinks (O-16)', () => {
    const link = (extra: string) => `<a:hlinkClick r:id="rId4" action="ppaction://hlinksldjump"${extra}/>`;

    it('reads a link on a shape and a link on a run of its text, each with its shape id', () => {
        const xml = sld(
            tree(
                `<p:sp><p:nvSpPr><p:cNvPr id="18" name="TextBox 17">${link(' tooltip="go"')}</p:cNvPr><p:cNvSpPr/><p:nvPr/></p:nvSpPr><p:spPr/>` +
                    `<p:txBody><a:p><a:r><a:rPr>${link('')}</a:rPr><a:t>৭৭</a:t><a:t>৮</a:t></a:r></a:p></p:txBody></p:sp>`,
            ),
        );

        expect(parseLinks(xml)).toEqual([
            {
                spid: '18',
                level: 'shape',
                action: 'ppaction://hlinksldjump',
                rId: 'rId4',
                text: '',
                occurrence: 0,
                tooltip: 'go',
                colourFromText: false,
            },
            {
                spid: '18',
                level: 'text',
                action: 'ppaction://hlinksldjump',
                rId: 'rId4',
                text: '৭৭৮',
                occurrence: 0,
                tooltip: '',
                colourFromText: false,
            },
        ]);
    });

    it('reads the show-jump variants and a plain hyperlink with no action', () => {
        const xml = sld(
            tree(
                ['nextslide', 'previousslide', 'firstslide', 'lastslide', 'lastslideviewed', 'endshow']
                    .map(
                        (jump, index) =>
                            `<p:sp><p:nvSpPr><p:cNvPr id="${index + 2}" name="s"><a:hlinkClick r:id="" action="ppaction://hlinkshowjump?jump=${jump}"/></p:cNvPr></p:nvSpPr></p:sp>`,
                    )
                    .join('') +
                    '<p:sp><p:nvSpPr><p:cNvPr id="9" name="web"/></p:nvSpPr><p:txBody><a:p><a:r><a:rPr><a:hlinkClick r:id="rId5"/></a:rPr><a:t>আরও</a:t></a:r></a:p></p:txBody></p:sp>',
            ),
        );
        const links = parseLinks(xml);

        expect(links.slice(0, 6).map((item) => item.action.split('=')[1])).toEqual([
            'nextslide',
            'previousslide',
            'firstslide',
            'lastslide',
            'lastslideviewed',
            'endshow',
        ]);
        expect(links[6]).toMatchObject({ spid: '9', level: 'text', action: '', rId: 'rId5', text: 'আরও' });
    });

    it('leaves out an empty link (no action, no relationship) and a link anywhere else', () => {
        const xml = sld(
            tree(
                '<p:sp><p:nvSpPr><p:cNvPr id="2" name="x"><a:hlinkClick r:id=""/></p:cNvPr></p:nvSpPr></p:sp>' +
                    '<p:sp><p:nvSpPr><p:cNvPr id="3" name="y"/></p:nvSpPr><p:extra><a:hlinkClick r:id="rId1" action="ppaction://hlinksldjump"/></p:extra></p:sp>',
            ),
        );

        expect(parseLinks(xml)).toEqual([]);
        expect(parseLinks('')).toEqual([]);
    });

    it('finds the owner of a text link in a picture or a connector as well', () => {
        const xml = sld(
            tree(
                '<p:cxnSp><p:nvCxnSpPr><p:cNvPr id="31" name="c"/></p:nvCxnSpPr><p:txBody><a:p><a:r><a:rPr><a:hlinkClick r:id="rId2" action="ppaction://hlinksldjump"/></a:rPr><a:t>x</a:t></a:r></a:p></p:txBody></p:cxnSp>',
            ),
        );

        expect(parseLinks(xml)[0]).toMatchObject({ spid: '31', level: 'text' });
    });

    it('reads the fixture: both links of the correct answer, and an external link on the menu', async () => {
        const parts = new Parts(new Uint8Array(sceneFixtureBytes()), (input) => input);
        const question = parseLinks((await parts.read('ppt/slides/slide2.xml'))!);
        const menu = parseLinks((await parts.read('ppt/slides/slide5.xml'))!);

        expect(question.map((item) => [item.spid, item.level, item.rId])).toEqual([
            ['18', 'shape', 'rId4'],
            ['18', 'text', 'rId4'],
        ]);
        expect(menu.map((item) => [item.spid, item.level, item.action])).toEqual([
            ['11', 'shape', 'ppaction://hlinkshowjump?jump=firstslide'],
            ['12', 'text', 'ppaction://hlinkshowjump?jump=lastslide'],
            ['13', 'text', ''],
        ]);
    });
});

describe('parseShapes and parseMedia (O-16)', () => {
    it('lists shapes once each, with description, group membership and hidden flag', () => {
        const xml = sld(
            tree(
                '<p:sp><p:nvSpPr><p:cNvPr id="2" name="A" descr="  একটি ছবি  "/></p:nvSpPr></p:sp>' +
                    '<p:grpSp><p:nvGrpSpPr><p:cNvPr id="3" name="G"/></p:nvGrpSpPr>' +
                    '<p:sp><p:nvSpPr><p:cNvPr id="4" name="Inner" hidden="1"/></p:nvSpPr></p:sp></p:grpSp>' +
                    '<p:sp><p:nvSpPr><p:cNvPr id="2" name="A again"/></p:nvSpPr></p:sp>',
            ),
        );

        expect(parseShapes(xml)).toEqual([
            {
                id: '2',
                name: 'A',
                descr: 'একটি ছবি',
                text: '',
                inGroup: false,
                groupIds: [],
                isPicture: false,
                hidden: false,
            },
            {
                id: '3',
                name: 'G',
                descr: '',
                text: '',
                inGroup: false,
                groupIds: [],
                isPicture: false,
                hidden: false,
            },
            {
                id: '4',
                name: 'Inner',
                descr: '',
                text: '',
                inGroup: true,
                groupIds: ['3'],
                isPicture: false,
                hidden: true,
            },
        ]);
    });

    it('names the groups around a shape, innermost first, and none for a shape of the slide itself (C3-1)', () => {
        const xml = sld(
            tree(
                '<p:sp><p:nvSpPr><p:cNvPr id="2" name="Top"/></p:nvSpPr></p:sp>' +
                    '<p:grpSp><p:nvGrpSpPr><p:cNvPr id="10" name="Outer"/></p:nvGrpSpPr>' +
                    '<p:sp><p:nvSpPr><p:cNvPr id="11" name="One"/></p:nvSpPr></p:sp>' +
                    '<p:grpSp><p:nvGrpSpPr><p:cNvPr id="20" name="Inner"/></p:nvGrpSpPr>' +
                    '<p:sp><p:nvSpPr><p:cNvPr id="21" name="Two"/></p:nvSpPr></p:sp></p:grpSp></p:grpSp>',
            ),
        );
        const ids = Object.fromEntries(parseShapes(xml).map((shape) => [shape.id, shape.groupIds]));

        expect(ids).toEqual({ '2': [], '10': [], '11': ['10'], '20': ['10'], '21': ['20', '10'] });
    });

    it('reads a transition, an automatic advance, sound and video', () => {
        expect(parseMedia(sld('<p:cSld/>'))).toEqual({
            transition: null,
            advanceAfterMs: null,
            advanceOnClick: true,
            audio: false,
            video: false,
        });
        expect(
            parseMedia(
                sld(
                    '<p:cSld/><p:transition spd="med" advTm="4500"><p:fade/><p:sndAc><p:stSnd><p:snd r:embed="rId1" name="x"/></p:stSnd></p:sndAc></p:transition>',
                ),
            ),
        ).toEqual({
            transition: 'fade',
            advanceAfterMs: 4500,
            advanceOnClick: true,
            audio: true,
            video: false,
        });
        expect(
            parseMedia(
                sld(
                    tree(
                        '<p:pic><p:nvPicPr><p:cNvPr id="2" name="v"/><p:nvPr><a:videoFile r:link="rId2"/></p:nvPr></p:nvPicPr></p:pic>',
                    ),
                ),
            ).video,
        ).toBe(true);
        expect(parseMedia('<broken').audio).toBe(false);
    });

    it('reads the fixture as one set: hidden slide, descriptions, transition', async () => {
        const parts = new Parts(new Uint8Array(sceneFixtureBytes()), (input) => input);
        const bonus = parseSlideXml((await parts.read('ppt/slides/slide4.xml'))!);
        const next = parseSlideXml((await parts.read('ppt/slides/slide3.xml'))!);

        expect(bonus.shapes.find((shape) => shape.id === '3')!.descr).toBe('একটি হাসিখুশি সবুজ রোবট হাত নাড়ছে');
        expect(bonus.timing.hasTiming).toBe(false);
        expect(next.media.transition).toBe('fade');
        expect(next.links.map((item) => item.spid)).toEqual(['11', '12']);
    });
});

describe('the second click, the caps and the new fields (O-16)', () => {
    it('marks a group of a click sequence that waits for a further click on the shape', () => {
        const xml = sld(
            '<p:cSld><p:spTree/></p:cSld><p:timing><p:tnLst><p:par><p:cTn id="1" dur="indefinite" nodeType="tmRoot"><p:childTnLst>' +
                `<p:seq><p:cTn id="2" nodeType="interactiveSeq" fill="hold"><p:stCondLst><p:cond evt="onClick" delay="0">${target('4')}</p:cond></p:stCondLst><p:childTnLst>` +
                `<p:par><p:cTn id="3" fill="hold"><p:stCondLst><p:cond delay="0"/></p:stCondLst><p:childTnLst>${effect('presetID="1" presetClass="entr" nodeType="clickEffect"', set('15', 'visible'))}</p:childTnLst></p:cTn></p:par>` +
                `<p:par><p:cTn id="4" fill="hold"><p:stCondLst><p:cond delay="indefinite"/></p:stCondLst><p:childTnLst>${effect('presetID="1" presetClass="exit" nodeType="clickEffect"', set('15', 'hidden'), 1500)}</p:childTnLst></p:cTn></p:par>` +
                '</p:childTnLst></p:cTn></p:seq></p:childTnLst></p:cTn></p:par></p:tnLst></p:timing>',
        );

        // The first group is the click itself; the second waits for another click, so it is not timed from the first.
        expect(parseTiming(xml).effects.map((item) => [item.presetClass, item.waitsForClick])).toEqual([
            ['entr', false],
            ['exit', true],
        ]);
    });

    it('gives each behaviour to the effect around it, so nested effects cannot multiply them', () => {
        const depth = 200;
        const behaviours = Array.from({ length: 500 }, (_, index) => set(String(index + 2), 'visible')).join('');
        let nested = behaviours;

        for (let level = 0; level < depth; level++) {
            nested = effect('presetID="1" presetClass="entr" nodeType="withEffect"', nested);
        }

        const started = performance.now();
        const model = parseTiming(mainSeq([{ wait: false, effects: nested }]));

        // jsdom parses the 170 KB tree in about a second; the point is the counts below, and that it ends.
        expect(performance.now() - started).toBeLessThan(20_000);
        expect(model.effects).toHaveLength(depth);
        // 500 behaviours in all (not 200 x 500): each is the innermost effect's.
        expect(model.effects.reduce((sum, item) => sum + item.behaviours.length, 0)).toBe(500);
        expect(model.truncated).toBe(false);
    });

    it('stops reading a timing tree that is longer than the caps and says so', () => {
        const many = Array.from({ length: TIMING_LIMITS.effects + 20 }, (_, index) =>
            effect('presetID="1" presetClass="entr" nodeType="withEffect"', set(String(index + 2), 'visible')),
        ).join('');
        const model = parseTiming(mainSeq([{ wait: false, effects: many }]));

        expect(model.effects).toHaveLength(TIMING_LIMITS.effects);
        expect(model.truncated).toBe(true);

        const behaviours = Array.from({ length: TIMING_LIMITS.behaviours + 5 }, (_, index) =>
            set(String((index % 90) + 2), 'visible'),
        ).join('');
        const flooded = parseTiming(
            mainSeq([
                { wait: false, effects: effect('presetID="1" presetClass="entr" nodeType="withEffect"', behaviours) },
            ]),
        );

        expect(flooded.effects[0]!.behaviours).toHaveLength(TIMING_LIMITS.behaviours);
        expect(flooded.truncated).toBe(true);
    });

    it('reads which run of equal words a link is on, and the text colour extension', () => {
        const colour =
            '<a:extLst><a:ext uri="{A12FA001-AC4F-418D-AE19-62706E023703}"><ahyp:hlinkClr xmlns:ahyp="http://schemas.microsoft.com/office/drawing/2018/hyperlinkcolor" val="tx"/></a:ext></a:extLst>';
        const xml = sld(
            tree(
                '<p:sp><p:nvSpPr><p:cNvPr id="7" name="Answers"/></p:nvSpPr><p:txBody><a:p>' +
                    '<a:r><a:rPr/><a:t>ক</a:t></a:r>' +
                    '<a:r><a:rPr><a:hlinkClick r:id="rId2" action="ppaction://hlinksldjump"/></a:rPr><a:t>ক</a:t></a:r>' +
                    `<a:r><a:rPr><a:hlinkClick r:id="rId3" action="ppaction://hlinksldjump">${colour}</a:hlinkClick></a:rPr><a:t>ক</a:t></a:r>` +
                    '</a:p></p:txBody></p:sp>',
            ),
        );

        expect(parseLinks(xml).map((item) => [item.text, item.occurrence, item.colourFromText])).toEqual([
            ['ক', 1, false],
            ['ক', 2, true],
        ]);
    });

    it("reads a shape's own text, hidden through a group, and pictures", () => {
        const xml = sld(
            tree(
                '<p:sp><p:nvSpPr><p:cNvPr id="2" name="Q"/></p:nvSpPr><p:txBody><a:p><a:r><a:t>প্রশ্ন</a:t></a:r><a:br/><a:r><a:t>এক</a:t></a:r></a:p><a:p><a:r><a:t>দুই</a:t></a:r></a:p></p:txBody></p:sp>' +
                    '<p:grpSp><p:nvGrpSpPr><p:cNvPr id="3" name="G" hidden="1"/></p:nvGrpSpPr>' +
                    '<p:sp><p:nvSpPr><p:cNvPr id="4" name="Answer"/></p:nvSpPr><p:txBody><a:p><a:r><a:t>উত্তর</a:t></a:r></a:p></p:txBody></p:sp></p:grpSp>' +
                    '<p:pic><p:nvPicPr><p:cNvPr id="5" name="Picture 4" descr="রোবট"/></p:nvPicPr></p:pic>',
            ),
        );
        const shapes = Object.fromEntries(parseShapes(xml).map((shape) => [shape.id, shape]));

        expect(shapes['2']).toMatchObject({ text: 'প্রশ্ন এক দুই', hidden: false, isPicture: false });
        // The text of the group's child is the child's own, and the child is hidden with its group.
        expect(shapes['3']).toMatchObject({ text: '', hidden: true });
        expect(shapes['4']).toMatchObject({ text: 'উত্তর', hidden: true, inGroup: true });
        expect(shapes['5']).toMatchObject({ descr: 'রোবট', isPicture: true });
    });

    it('reads that a click does not advance the slide (advClick="0")', () => {
        expect(parseMedia(sld('<p:cSld/><p:transition advClick="0"><p:fade/></p:transition>')).advanceOnClick).toBe(
            false,
        );
        expect(parseMedia(sld('<p:cSld/><p:transition advClick="false"/>')).advanceOnClick).toBe(false);
        expect(parseMedia(sld('<p:cSld/><p:transition advClick="1" advTm="3000"/>')).advanceOnClick).toBe(true);
    });
});

describe('which words a link is on, and how long reading takes (conv-5, conv-11)', () => {
    const link = (id: string, text: string) =>
        `<a:r><a:rPr><a:hlinkClick r:id="${id}" action="ppaction://hlinksldjump"/></a:rPr><a:t>${text}</a:t></a:r>`;
    const plain = (text: string) => `<a:r><a:rPr/><a:t>${text}</a:t></a:r>`;
    const shapeOf = (id: number, runs: string) =>
        `<p:sp><p:nvSpPr><p:cNvPr id="${id}" name="Shape ${id}"/></p:nvSpPr><p:txBody><a:p>${runs}</a:p></p:txBody></p:sp>`;

    it('counts the same words inside an earlier, longer word: "৭৮" after "৭৭৮" is the second time they occur', () => {
        const xml = sld(tree(shapeOf(7, link('rId2', '৭৭৮') + plain('  ') + link('rId3', '৭৮'))));

        expect(parseLinks(xml).map((item) => [item.text, item.occurrence])).toEqual([
            ['৭৭৮', 0],
            ['৭৮', 1],
        ]);
    });

    it('counts them inside earlier text that is not linked, a question for example, and across spaces of every kind', () => {
        const xml = sld(
            tree(
                shapeOf(
                    7,
                    plain('৭ + ৫ = ?  ') +
                        plain('ক) ') +
                        link('rId2', '৫') +
                        plain('  খ) ') +
                        link('rId3', '১২') +
                        link('rId4', ' ২') +
                        link('rId5', 'ক) ৫'),
                ),
            ),
        );

        expect(parseLinks(xml).map((item) => [item.text, item.occurrence])).toEqual([
            // "৫" is in the question too.
            ['৫', 1],
            ['১২', 0],
            // "২" is inside "১২"; the blank in front of it is not part of the words.
            [' ২', 1],
            // "ক) ৫" occurs once before (the plain "ক) " and the linked "৫" together).
            ['ক) ৫', 1],
        ]);
    });

    it('counts per shape: the same words in another shape are not earlier text', () => {
        const xml = sld(tree(shapeOf(7, plain('ক') + link('rId2', 'ক')) + shapeOf(8, link('rId3', 'ক'))));

        expect(parseLinks(xml).map((item) => [item.spid, item.occurrence])).toEqual([
            ['7', 1],
            ['8', 0],
        ]);
    });

    it('reads at most 100 text links of a shape and 1000 of a slide, and says that some were left out', () => {
        const runs = (count: number) => Array.from({ length: count }, (_, index) => link('rId2', `ক${index}`)).join('');
        const one = parseLinkReport(sld(tree(shapeOf(7, runs(150)))));
        const few = parseLinkReport(sld(tree(shapeOf(7, runs(100)))));
        const many = parseLinkReport(
            sld(tree(Array.from({ length: 12 }, (_, index) => shapeOf(10 + index, runs(100))).join(''))),
        );

        expect(one.links).toHaveLength(LINK_LIMITS.textPerShape);
        expect(one.truncated).toBe(true);
        expect(one.links.map((item) => item.text).slice(0, 2)).toEqual(['ক0', 'ক1']);
        expect(few.truncated).toBe(false);
        expect(many.links).toHaveLength(LINK_LIMITS.textPerSlide);
        expect(many.truncated).toBe(true);
        expect(parseSlideXml(sld(tree(shapeOf(7, runs(150))))).linksTruncated).toBe(true);
        expect(parseSlideXml(sld(tree(shapeOf(7, runs(3))))).linksTruncated).toBe(false);
    });

    it('does not slow down with the number of runs: thousands of linked runs and tens of thousands of paragraphs', () => {
        const runs = Array.from({ length: 6000 }, (_, index) => link('rId2', `ক${index}`)).join('');
        const paragraphs = Array.from({ length: 30_000 }, (_, index) => `<a:p>${plain(`শব্দ${index}`)}</a:p>`).join('');
        const xml = sld(
            tree(
                shapeOf(7, runs) +
                    `<p:sp><p:nvSpPr><p:cNvPr id="8" name="Long"/></p:nvSpPr><p:txBody>${paragraphs}</p:txBody></p:sp>`,
            ),
        );
        const started = performance.now();
        const parsed = parseSlideXml(xml);
        const elapsed = performance.now() - started;

        expect(parsed.links).toHaveLength(LINK_LIMITS.textPerShape);
        expect(parsed.shapes.find((shape) => shape.id === '8')!.text.length).toBeGreaterThan(100_000);
        // Before: every link walked all the runs of its shape (38 s for 1200 runs in this environment).
        expect(elapsed).toBeLessThan(8000);
    }, 30_000);
});
