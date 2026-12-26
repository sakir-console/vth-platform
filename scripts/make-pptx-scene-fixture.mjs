/**
 * Writes the interactive-deck fixtures of the scene converter (owner decision O-16):
 * tests/Fixtures/pptx/robot-mission-scene.pptx (the game deck, below) and
 * tests/Fixtures/pptx/scene-edge-cases.pptx (what the review of the feature asked the tests to cover, at the end of
 * this file). Run it with `node scripts/make-pptx-scene-fixture.mjs`; the output is byte-for-byte the same on every
 * run (stored ZIP entries, a fixed date, stored PNGs), so the committed files can be checked against it. The content is invented; only the XML patterns follow what
 * PowerPoint writes for a game-like deck (slide-jump links on text runs and on shapes, click-to-reveal
 * sequences, looping emphasis effects).
 *
 * Six 16:9 slides, in this order:
 * 1. Start: a title, a picture with the "Pulse" emphasis (repeat 4), a picture with "Teeter" (animRot steps),
 *    and a "Start" button (rounded rectangle) that pulses for ever and links, from the text run, to slide 2.
 * 2. Question: a correct answer with a link on the shape AND on its text run (to slide 3), and two wrong
 *    answers whose click sequences show a rounded "try again" rectangle and hide it 1500 ms later
 *    (`interactiveSeq`, `p:set style.visibility`). The two rectangles are the same shape in two places.
 * 3. Next: "Next" (shape link `hlinkshowjump?jump=nextslide`) and "Bonus" (text link to the hidden slide 4),
 *    with a fade transition.
 * 4. Bonus (HIDDEN, but linked): a picture with a description, "Back" (`lastslideviewed`) and "Finish"
 *    (`endshow`, on the text).
 * 5. Menu: "From the start" (`firstslide`), "To the end" (`lastslide`), and a link to a web address (dropped).
 * 6. Final, no links: a rectangle that appears 500 ms after the slide does ("Appear", with the slide) and one
 *    that waits for a click on the slide (a "Fade" entrance: not carried over).
 *
 * The Teeter of slide 1 repeats three times, as in the owner's deck, where the effect carries the repeat.
 *
 * Slides 1 and 6 have speaker notes. All text is Bangla (some in "Nikosh", which the Studio draws in Hind
 * Siliguri), except the English button words.
 */
import { mkdirSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { deflateSync } from 'node:zlib';

import JSZip from 'jszip';

const FIXTURES = resolve(dirname(fileURLToPath(import.meta.url)), '../tests/Fixtures/pptx');
const OUT = resolve(FIXTURES, 'robot-mission-scene.pptx');
const OUT_EDGE = resolve(FIXTURES, 'scene-edge-cases.pptx');

const NS = {
    a: 'http://schemas.openxmlformats.org/drawingml/2006/main',
    r: 'http://schemas.openxmlformats.org/officeDocument/2006/relationships',
    p: 'http://schemas.openxmlformats.org/presentationml/2006/main',
    rel: 'http://schemas.openxmlformats.org/package/2006/relationships',
    ct: 'http://schemas.openxmlformats.org/package/2006/content-types',
};
const RT = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';
const CT = 'application/vnd.openxmlformats-officedocument.presentationml';
const DECL = '<?xml version="1.0" encoding="UTF-8" standalone="yes"?>\n';
const ROOT_NS = `xmlns:a="${NS.a}" xmlns:r="${NS.r}" xmlns:p="${NS.p}"`;
const EMU = 9525; // per pixel at 96 dpi: the slide is 1280 × 720 px
const SLIDE = { cx: 12192000, cy: 6858000 };

function escape(text) {
    return text.replace(/&/g, '&amp;').replace(/</g, '&lt;').replace(/>/g, '&gt;').replace(/"/g, '&quot;');
}

function rels(list) {
    return (
        `${DECL}<Relationships xmlns="${NS.rel}">` +
        list
            .map(
                ([id, type, target, external]) =>
                    `<Relationship Id="${id}" Type="${type.startsWith('http') ? type : `${RT}/${type}`}" Target="${escape(target)}"${external ? ' TargetMode="External"' : ''}/>`,
            )
            .join('') +
        '</Relationships>'
    );
}

// ——— Pictures: small PNGs, stored (deflate level 0), so the bytes never change ———

function crc32(data) {
    let crc = 0xffffffff;

    for (const byte of data) {
        crc ^= byte;

        for (let bit = 0; bit < 8; bit++) {
            crc = crc & 1 ? (crc >>> 1) ^ 0xedb88320 : crc >>> 1;
        }
    }

    return (crc ^ 0xffffffff) >>> 0;
}

function pngChunk(type, data) {
    const out = Buffer.alloc(12 + data.length);
    out.writeUInt32BE(data.length, 0);
    out.write(type, 4, 'latin1');
    data.copy(out, 8);
    out.writeUInt32BE(crc32(out.subarray(4, 8 + data.length)), 8 + data.length);

    return out;
}

function png(width, height, [r, g, b]) {
    const header = Buffer.alloc(13);
    header.writeUInt32BE(width, 0);
    header.writeUInt32BE(height, 4);
    header.set([8, 2, 0, 0, 0], 8);
    const row = Buffer.alloc(1 + width * 3);

    for (let x = 0; x < width; x++) {
        row.set([r, g, b], 1 + x * 3);
    }

    const raw = Buffer.concat(Array.from({ length: height }, () => row));

    return Buffer.concat([
        Buffer.from([0x89, 0x50, 0x4e, 0x47, 0x0d, 0x0a, 0x1a, 0x0a]),
        pngChunk('IHDR', header),
        pngChunk('IDAT', deflateSync(raw, { level: 0 })),
        pngChunk('IEND', Buffer.alloc(0)),
    ]);
}

// ——— Shapes ———

const px = (value) => Math.round(value * EMU);
const xfrm = ([x, y, w, h], attrs = '') =>
    `<a:xfrm${attrs}><a:off x="${px(x)}" y="${px(y)}"/><a:ext cx="${px(w)}" cy="${px(h)}"/></a:xfrm>`;

/** The `creationId` extension PowerPoint adds to every shape's properties. */
const creation = (id) =>
    '<a:extLst><a:ext uri="{FF2B5EF4-FFF2-40B4-BE49-F238E27FC236}">' +
    `<a16:creationId xmlns:a16="http://schemas.microsoft.com/office/drawing/2014/main" id="{00000000-0000-4000-8000-${String(id).padStart(12, '0')}}"/>` +
    '</a:ext></a:extLst>';

/** A link as PowerPoint writes it: `r:id`, `action`, and the hyperlink-colour extension on text runs. */
const hlink = (action, rId = '', text = false) =>
    `<a:hlinkClick r:id="${rId}" action="${action}"` +
    (text
        ? '><a:extLst><a:ext uri="{A12FA001-AC4F-418D-AE19-62706E023703}"><ahyp:hlinkClr xmlns:ahyp="http://schemas.microsoft.com/office/drawing/2018/hyperlinkcolor" val="tx"/></a:ext></a:extLst></a:hlinkClick>'
        : '/>');

const JUMP = 'ppaction://hlinksldjump';
const SHOW = (to) => `ppaction://hlinkshowjump?jump=${to}`;

function run(text, { font, bold = false, size, link, fill } = {}) {
    const fonts = font ? `<a:latin typeface="${font}"/><a:cs typeface="${font}"/>` : '';
    const colour = fill ? `<a:solidFill><a:schemeClr val="${fill}"/></a:solidFill>` : '';

    return (
        `<a:r><a:rPr lang="bn-BD"${size ? ` sz="${size}"` : ''}${bold ? ' b="1"' : ''} dirty="0">${colour}${fonts}${link ?? ''}</a:rPr>` +
        `<a:t>${escape(text)}</a:t></a:r>`
    );
}

const paragraph = (runs, centred = false) => `<a:p>${centred ? '<a:pPr algn="ctr"/>' : ''}${runs.join('')}</a:p>`;

/** A text box (no fill unless `fill`), as PowerPoint draws a box made by dragging. */
function textBox(id, name, box, paragraphs, { fill, shapeLink, descr, hidden } = {}) {
    return (
        `<p:sp><p:nvSpPr><p:cNvPr id="${id}" name="${name}"${descr ? ` descr="${escape(descr)}"` : ''}${hidden ? ' hidden="1"' : ''}>${shapeLink ?? ''}${creation(id)}</p:cNvPr>` +
        '<p:cNvSpPr txBox="1"/><p:nvPr/></p:nvSpPr>' +
        `<p:spPr>${xfrm(box)}<a:prstGeom prst="rect"><a:avLst/></a:prstGeom>${fill ? `<a:solidFill><a:srgbClr val="${fill}"/></a:solidFill>` : '<a:noFill/>'}</p:spPr>` +
        '<p:txBody><a:bodyPr wrap="square" rtlCol="0"><a:spAutoFit/></a:bodyPr><a:lstStyle/>' +
        paragraphs.join('') +
        '</p:txBody></p:sp>'
    );
}

/** A rounded rectangle button, filled by its style (accent 4: gold) or by `fill`. */
function button(id, name, box, paragraphs, { fill, accent = 'accent4', shapeLink } = {}) {
    return (
        `<p:sp><p:nvSpPr><p:cNvPr id="${id}" name="${name}">${shapeLink ?? ''}${creation(id)}</p:cNvPr><p:cNvSpPr/><p:nvPr/></p:nvSpPr>` +
        `<p:spPr>${xfrm(box)}<a:prstGeom prst="roundRect"><a:avLst/></a:prstGeom>${fill ? `<a:solidFill><a:srgbClr val="${fill}"/></a:solidFill>` : ''}</p:spPr>` +
        `<p:style><a:lnRef idx="2"><a:schemeClr val="${accent}"><a:shade val="50000"/></a:schemeClr></a:lnRef>` +
        `<a:fillRef idx="1"><a:schemeClr val="${accent}"/></a:fillRef><a:effectRef idx="0"><a:schemeClr val="${accent}"/></a:effectRef>` +
        '<a:fontRef idx="minor"><a:schemeClr val="lt1"/></a:fontRef></p:style>' +
        `<p:txBody><a:bodyPr rtlCol="0" anchor="ctr"/><a:lstStyle/>${paragraphs.join('')}</p:txBody></p:sp>`
    );
}

function picture(id, name, box, rId, { descr } = {}) {
    return (
        `<p:pic><p:nvPicPr><p:cNvPr id="${id}" name="${name}"${descr ? ` descr="${escape(descr)}"` : ''}>${creation(id)}</p:cNvPr>` +
        '<p:cNvPicPr><a:picLocks noChangeAspect="1"/></p:cNvPicPr><p:nvPr/></p:nvPicPr>' +
        `<p:blipFill><a:blip r:embed="${rId}"/><a:stretch><a:fillRect/></a:stretch></p:blipFill>` +
        `<p:spPr>${xfrm(box)}<a:prstGeom prst="rect"><a:avLst/></a:prstGeom></p:spPr></p:pic>`
    );
}

function tree(shapes) {
    return (
        '<p:spTree><p:nvGrpSpPr><p:cNvPr id="1" name=""/><p:cNvGrpSpPr/><p:nvPr/></p:nvGrpSpPr>' +
        '<p:grpSpPr><a:xfrm><a:off x="0" y="0"/><a:ext cx="0" cy="0"/><a:chOff x="0" y="0"/><a:chExt cx="0" cy="0"/></a:xfrm></p:grpSpPr>' +
        shapes.join('') +
        '</p:spTree>'
    );
}

// ——— Timing, as PowerPoint writes it ———

/** Counts the time nodes of one slide, from 1. */
function ids() {
    let n = 0;

    return () => String(++n);
}

const target = (spid) => `<p:tgtEl><p:spTgt spid="${spid}"/></p:tgtEl>`;
const SLIDE_TARGET = '<p:tgtEl><p:sldTgt/></p:tgtEl>';

function setVisibility(next, spid, value, delay = 0) {
    return (
        `<p:set><p:cBhvr><p:cTn id="${next()}" dur="1" fill="hold"><p:stCondLst><p:cond delay="${delay}"/></p:stCondLst></p:cTn>` +
        `${target(spid)}<p:attrNameLst><p:attrName>style.visibility</p:attrName></p:attrNameLst></p:cBhvr>` +
        `<p:to><p:strVal val="${value}"/></p:to></p:set>`
    );
}

/** "Pulse": a fade (through the time function 0, .5, .5, 0) and a 105 % scale that goes back (autoRev). */
function pulse(next, spid, { repeat, nodeType, delay = 0, end = false }) {
    return (
        `<p:par><p:cTn id="${next()}" presetID="26" presetClass="emph" presetSubtype="0" repeatCount="${repeat}" fill="hold" nodeType="${nodeType}">` +
        `<p:stCondLst><p:cond delay="${delay}"/></p:stCondLst>` +
        (end
            ? `<p:endCondLst><p:cond evt="onNext" delay="0"><p:tgtEl><p:sldTgt/></p:tgtEl></p:cond></p:endCondLst>`
            : '') +
        '<p:childTnLst>' +
        `<p:animEffect transition="out" filter="fade"><p:cBhvr><p:cTn id="${next()}" dur="1000" tmFilter="0, 0; .2, .5; .8, .5; 1, 0"/>${target(spid)}</p:cBhvr></p:animEffect>` +
        `<p:animScale><p:cBhvr><p:cTn id="${next()}" dur="500" autoRev="1" fill="hold"/>${target(spid)}</p:cBhvr><p:by x="105000" y="105000"/></p:animScale>` +
        '</p:childTnLst></p:cTn></p:par>'
    );
}

/** The strokes of PowerPoint's Teeter: +2°, -4°, +4°, -4°, +2° (60000ths of a degree), 1 s in all. */
const TEETER = [
    [120000, 100, 0],
    [-240000, 200, 200],
    [240000, 200, 400],
    [-240000, 200, 600],
    [120000, 200, 800],
];

/** "Teeter": five turns each starting after the last; the effect carries the repeat (the whole wobble repeats). */
function teeter(next, spid, { repeat, nodeType, strokes = TEETER }) {
    return (
        `<p:par><p:cTn id="${next()}" presetID="32" presetClass="emph" presetSubtype="0"${repeat ? ` repeatCount="${repeat}"` : ''} fill="hold" nodeType="${nodeType}">` +
        '<p:stCondLst><p:cond delay="0"/></p:stCondLst><p:childTnLst>' +
        strokes
            .map(
                ([by, dur, delay]) =>
                    `<p:animRot by="${by}"><p:cBhvr><p:cTn id="${next()}" dur="${dur}" fill="hold"><p:stCondLst><p:cond delay="${delay}"/></p:stCondLst></p:cTn>` +
                    `${target(spid)}<p:attrNameLst><p:attrName>r</p:attrName></p:attrNameLst></p:cBhvr></p:animRot>`,
            )
            .join('') +
        '</p:childTnLst></p:cTn></p:par>'
    );
}

/** The main sequence: groups of effects; the first group starts with the slide, any other waits for a click. */
function mainSequence(next, groups) {
    const rootId = next();
    const seqId = next();

    return (
        '<p:timing><p:tnLst><p:par>' +
        `<p:cTn id="${rootId}" dur="indefinite" restart="never" nodeType="tmRoot"><p:childTnLst>` +
        `<p:seq concurrent="1" nextAc="seek"><p:cTn id="${seqId}" dur="indefinite" nodeType="mainSeq"><p:childTnLst>` +
        groups
            .map(
                ({ auto, effects }) =>
                    `<p:par><p:cTn id="${next()}" fill="hold"><p:stCondLst><p:cond delay="indefinite"/>` +
                    (auto ? `<p:cond evt="onBegin" delay="0"><p:tn val="${seqId}"/></p:cond>` : '') +
                    `</p:stCondLst><p:childTnLst><p:par><p:cTn id="${next()}" fill="hold"><p:stCondLst><p:cond delay="0"/></p:stCondLst>` +
                    `<p:childTnLst>${effects.join('')}</p:childTnLst></p:cTn></p:par></p:childTnLst></p:cTn></p:par>`,
            )
            .join('') +
        '</p:childTnLst></p:cTn>' +
        `<p:prevCondLst><p:cond evt="onPrev" delay="0">${SLIDE_TARGET}</p:cond></p:prevCondLst>` +
        `<p:nextCondLst><p:cond evt="onNext" delay="0">${SLIDE_TARGET}</p:cond></p:nextCondLst></p:seq>` +
        '</p:childTnLst></p:cTn></p:par></p:tnLst></p:timing>'
    );
}

/** A click on `trigger` shows `shown` at once and hides it again `after` ms later ("Appear", then "Disappear"). */
function clickToReveal(next, trigger, shown, after = 1500) {
    const seq = next();

    return (
        `<p:seq concurrent="1" nextAc="seek"><p:cTn id="${seq}" restart="whenNotActive" fill="hold" evtFilter="cancelBubble" nodeType="interactiveSeq">` +
        `<p:stCondLst><p:cond evt="onClick" delay="0">${target(trigger)}</p:cond></p:stCondLst>` +
        '<p:endSync evt="end" delay="0"><p:rtn val="all"/></p:endSync><p:childTnLst>' +
        `<p:par><p:cTn id="${next()}" fill="hold"><p:stCondLst><p:cond delay="0"/></p:stCondLst><p:childTnLst>` +
        `<p:par><p:cTn id="${next()}" fill="hold"><p:stCondLst><p:cond delay="0"/></p:stCondLst><p:childTnLst>` +
        `<p:par><p:cTn id="${next()}" presetID="1" presetClass="entr" presetSubtype="0" fill="hold" grpId="0" nodeType="clickEffect">` +
        `<p:stCondLst><p:cond delay="0"/></p:stCondLst><p:childTnLst>${setVisibility(next, shown, 'visible')}</p:childTnLst></p:cTn></p:par>` +
        '</p:childTnLst></p:cTn></p:par></p:childTnLst></p:cTn></p:par>' +
        `<p:par><p:cTn id="${next()}" fill="hold"><p:stCondLst><p:cond delay="0"/></p:stCondLst><p:childTnLst>` +
        `<p:par><p:cTn id="${next()}" presetID="1" presetClass="exit" presetSubtype="0" fill="hold" grpId="1" nodeType="afterEffect">` +
        `<p:stCondLst><p:cond delay="${after}"/></p:stCondLst><p:childTnLst>${setVisibility(next, shown, 'hidden')}</p:childTnLst></p:cTn></p:par>` +
        '</p:childTnLst></p:cTn></p:par></p:childTnLst></p:cTn>' +
        `<p:nextCondLst><p:cond evt="onClick" delay="0">${target(trigger)}</p:cond></p:nextCondLst></p:seq>`
    );
}

function interactiveTiming(next, sequences) {
    return (
        '<p:timing><p:tnLst><p:par>' +
        `<p:cTn id="${next()}" dur="indefinite" restart="never" nodeType="tmRoot"><p:childTnLst>${sequences.join('')}</p:childTnLst></p:cTn>` +
        '</p:par></p:tnLst></p:timing>'
    );
}

// ——— Slides ———

function slide(shapes, { timing = '', hidden = false, transition = '', background = 'DFF3FB' } = {}) {
    return (
        `${DECL}<p:sld ${ROOT_NS}${hidden ? ' show="0"' : ''}><p:cSld>` +
        `<p:bg><p:bgPr><a:solidFill><a:srgbClr val="${background}"/></a:solidFill><a:effectLst/></p:bgPr></p:bg>` +
        `${tree(shapes)}</p:cSld><p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr>${transition}${timing}</p:sld>`
    );
}

const TRY_AGAIN = [412, 0, 409, 36];
const tryAgain = (id, y) =>
    button(
        id,
        `Rectangle: Rounded Corners ${id - 1}`,
        [TRY_AGAIN[0], y, TRY_AGAIN[2], TRY_AGAIN[3]],
        [paragraph([run('আবার চেস্টা করো', { font: 'Nikosh' })], true)],
        { fill: 'FF0000', accent: 'accent2' },
    );

function questionSlide() {
    const next = ids();

    return slide(
        [
            textBox(
                2,
                'TextBox 1',
                [180, 120, 920, 120],
                [paragraph([run('২৫৩ + ৫২৫ = কত?', { font: 'Nikosh', bold: true, size: 6000 })])],
            ),
            tryAgain(15, 610),
            tryAgain(23, 660),
            textBox(
                18,
                'TextBox 17',
                [273, 330, 107, 42],
                [paragraph([run('৭৭৮', { font: 'Nikosh', bold: true, size: 2000, link: hlink(JUMP, 'rId4', true) })])],
                { shapeLink: hlink(JUMP, 'rId4') },
            ),
            textBox(
                20,
                'TextBox 19',
                [529, 320, 640, 55],
                [paragraph([run('৭৬৮', { font: 'Nikosh', bold: true, size: 2800 })])],
            ),
            textBox(
                22,
                'TextBox 21',
                [790, 320, 120, 55],
                [paragraph([run('৮৭৮', { font: 'Nikosh', bold: true, size: 2800 })])],
            ),
        ],
        { timing: interactiveTiming(next, [clickToReveal(next, '20', '15'), clickToReveal(next, '22', '23')]) },
    );
}

const slides = [
    // 1. Start
    (() => {
        const next = ids();

        return slide(
            [
                textBox(
                    2,
                    'TextBox 1',
                    [280, 190, 520, 90],
                    [paragraph([run('ব্যাটারি মিশন', { font: 'Nikosh', size: 4800 })])],
                    { fill: 'FFC000' },
                ),
                picture(9, 'Picture 8', [849, 290, 320, 300], 'rId2'),
                button(
                    11,
                    'Rectangle: Rounded Corners 10',
                    [508, 415, 211, 137],
                    [
                        paragraph(
                            [run('Start', { bold: true, size: 6600, fill: 'tx1', link: hlink(JUMP, 'rId4', true) })],
                            true,
                        ),
                    ],
                ),
                picture(13, 'Picture 12', [382, 105, 464, 162], 'rId3'),
            ],
            {
                timing: mainSequence(next, [
                    {
                        auto: true,
                        effects: [
                            pulse(next, '9', { repeat: 4000, nodeType: 'afterEffect' }),
                            pulse(next, '11', { repeat: 'indefinite', nodeType: 'withEffect', end: true }),
                            teeter(next, '13', { nodeType: 'withEffect', repeat: 3000 }),
                        ],
                    },
                ]),
            },
        );
    })(),
    // 2. Question
    questionSlide(),
    // 3. Next
    slide(
        [
            textBox(
                2,
                'TextBox 1',
                [180, 150, 920, 100],
                [paragraph([run('সাবাশ! সঠিক উত্তর।', { font: 'Nikosh', bold: true, size: 5400 })])],
            ),
            button(
                11,
                'Rectangle: Rounded Corners 10',
                [300, 420, 230, 110],
                [paragraph([run('Next', { bold: true, size: 4400, fill: 'tx1' })], true)],
                { shapeLink: hlink(SHOW('nextslide')) },
            ),
            button(
                12,
                'Rectangle: Rounded Corners 11',
                [750, 420, 230, 110],
                [
                    paragraph(
                        [
                            run('বোনাস', {
                                font: 'Nikosh',
                                bold: true,
                                size: 4400,
                                fill: 'tx1',
                                link: hlink(JUMP, 'rId4', true),
                            }),
                        ],
                        true,
                    ),
                ],
                { accent: 'accent6' },
            ),
        ],
        { transition: '<p:transition spd="med"><p:fade/></p:transition>' },
    ),
    // 4. Bonus (hidden, linked from slide 3)
    slide(
        [
            textBox(
                2,
                'TextBox 1',
                [180, 120, 920, 100],
                [paragraph([run('বোনাস! আরও একটি রোবট', { font: 'Nikosh', bold: true, size: 5400 })])],
            ),
            picture(3, 'Picture 2', [480, 250, 320, 240], 'rId2', { descr: 'একটি হাসিখুশি সবুজ রোবট হাত নাড়ছে' }),
            button(
                11,
                'Rectangle: Rounded Corners 10',
                [300, 560, 260, 100],
                [paragraph([run('ফিরে যাও', { font: 'Nikosh', bold: true, size: 3600, fill: 'tx1' })], true)],
                { shapeLink: hlink(SHOW('lastslideviewed')) },
            ),
            button(
                12,
                'Rectangle: Rounded Corners 11',
                [720, 560, 260, 100],
                [
                    paragraph(
                        [
                            run('শেষ', {
                                font: 'Nikosh',
                                bold: true,
                                size: 3600,
                                fill: 'tx1',
                                link: hlink(SHOW('endshow'), '', true),
                            }),
                        ],
                        true,
                    ),
                ],
                { accent: 'accent6' },
            ),
        ],
        { hidden: true },
    ),
    // 5. Menu
    slide([
        textBox(
            2,
            'TextBox 1',
            [180, 120, 920, 100],
            [paragraph([run('কোথায় যাবে?', { font: 'Nikosh', bold: true, size: 5400 })])],
        ),
        button(
            11,
            'Rectangle: Rounded Corners 10',
            [200, 330, 360, 110],
            [paragraph([run('প্রথম থেকে', { font: 'Nikosh', bold: true, size: 3600, fill: 'tx1' })], true)],
            { shapeLink: hlink(SHOW('firstslide')) },
        ),
        button(
            12,
            'Rectangle: Rounded Corners 11',
            [720, 330, 360, 110],
            [
                paragraph(
                    [
                        run('শেষে যাও', {
                            font: 'Nikosh',
                            bold: true,
                            size: 3600,
                            fill: 'tx1',
                            link: hlink(SHOW('lastslide'), '', true),
                        }),
                    ],
                    true,
                ),
            ],
            { accent: 'accent6' },
        ),
        textBox(
            13,
            'TextBox 12',
            [480, 560, 320, 50],
            [paragraph([run('আরও জানো', { font: 'Nikosh', size: 2400, link: hlink('', 'rId5', true) })])],
        ),
    ]),
    // 6. Final: no links
    (() => {
        const next = ids();

        return slide(
            [
                textBox(
                    2,
                    'TextBox 1',
                    [180, 120, 920, 100],
                    [paragraph([run('অভিনন্দন! মিশন শেষ', { font: 'Nikosh', bold: true, size: 5400 })])],
                ),
                button(
                    3,
                    'Rectangle: Rounded Corners 2',
                    [380, 300, 520, 110],
                    [
                        paragraph(
                            [run('তুমি ৩টি রোবট বানিয়েছ', { font: 'Nikosh', bold: true, size: 3200, fill: 'tx1' })],
                            true,
                        ),
                    ],
                    { accent: 'accent6' },
                ),
                button(
                    4,
                    'Rectangle: Rounded Corners 3',
                    [380, 450, 520, 110],
                    [paragraph([run('আবার দেখা হবে', { font: 'Nikosh', bold: true, size: 3200, fill: 'tx1' })], true)],
                ),
            ],
            {
                timing: mainSequence(next, [
                    {
                        auto: true,
                        effects: [
                            `<p:par><p:cTn id="${next()}" presetID="1" presetClass="entr" presetSubtype="0" fill="hold" nodeType="withEffect">` +
                                `<p:stCondLst><p:cond delay="500"/></p:stCondLst><p:childTnLst>${setVisibility(next, '3', 'visible')}</p:childTnLst></p:cTn></p:par>`,
                        ],
                    },
                    {
                        auto: false,
                        effects: [
                            `<p:par><p:cTn id="${next()}" presetID="10" presetClass="entr" presetSubtype="0" fill="hold" nodeType="clickEffect">` +
                                `<p:stCondLst><p:cond delay="0"/></p:stCondLst><p:childTnLst>${setVisibility(next, '4', 'visible')}` +
                                `<p:animEffect transition="in" filter="fade"><p:cBhvr><p:cTn id="${next()}" dur="500"/>${target('4')}</p:cBhvr></p:animEffect>` +
                                '</p:childTnLst></p:cTn></p:par>',
                        ],
                    },
                ]),
            },
        );
    })(),
];

const SLIDE_RELS = [
    // 1: Start → slide 2; pictures; notes
    [
        ['rId2', 'image', '../media/image1.png'],
        ['rId3', 'image', '../media/image2.png'],
        ['rId4', 'slide', 'slide2.xml'],
    ],
    // 2: correct answer → slide 3
    [['rId4', 'slide', 'slide3.xml']],
    // 3: Bonus → slide 4 (hidden)
    [['rId4', 'slide', 'slide4.xml']],
    // 4: a picture
    [['rId2', 'image', '../media/image1.png']],
    // 5: a link to a web address
    [['rId5', 'hyperlink', 'http://example.invalid/more', true]],
    // 6: none
    [],
];

const NOTES = new Map([
    [1, 'স্বাগতম! Start বোতামে চাপ দিয়ে মিশন শুরু করো।'],
    [6, 'শিক্ষার্থীদের অভিনন্দন জানাও।'],
]);

function notes(number, text) {
    const image =
        '<p:sp><p:nvSpPr><p:cNvPr id="2" name="Slide Image Placeholder 1"/><p:cNvSpPr><a:spLocks noGrp="1" noRot="1" noChangeAspect="1"/></p:cNvSpPr>' +
        '<p:nvPr><p:ph type="sldImg"/></p:nvPr></p:nvSpPr><p:spPr/></p:sp>';
    const body =
        '<p:sp><p:nvSpPr><p:cNvPr id="3" name="Notes Placeholder 2"/><p:cNvSpPr><a:spLocks noGrp="1"/></p:cNvSpPr>' +
        '<p:nvPr><p:ph type="body" idx="1"/></p:nvPr></p:nvSpPr><p:spPr/><p:txBody><a:bodyPr/><a:lstStyle/>' +
        `<a:p>${run(text, { size: 1200 })}</a:p></p:txBody></p:sp>`;

    return `${DECL}<p:notes ${ROOT_NS}><p:cSld>${tree([image, body])}</p:cSld><p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:notes>`;
}

function theme(name) {
    const colors = [
        ['dk1', '<a:sysClr val="windowText" lastClr="000000"/>'],
        ['lt1', '<a:sysClr val="window" lastClr="FFFFFF"/>'],
        ['dk2', '<a:srgbClr val="44546A"/>'],
        ['lt2', '<a:srgbClr val="E7E6E6"/>'],
        ['accent1', '<a:srgbClr val="4472C4"/>'],
        ['accent2', '<a:srgbClr val="ED7D31"/>'],
        ['accent3', '<a:srgbClr val="A5A5A5"/>'],
        ['accent4', '<a:srgbClr val="FFC000"/>'],
        ['accent5', '<a:srgbClr val="5B9BD5"/>'],
        ['accent6', '<a:srgbClr val="70AD47"/>'],
        ['hlink', '<a:srgbClr val="0563C1"/>'],
        ['folHlink', '<a:srgbClr val="954F72"/>'],
    ];
    const fill = '<a:solidFill><a:schemeClr val="phClr"/></a:solidFill>';
    const line = '<a:ln w="6350"><a:solidFill><a:schemeClr val="phClr"/></a:solidFill></a:ln>';

    return (
        `${DECL}<a:theme xmlns:a="${NS.a}" name="${name}"><a:themeElements>` +
        `<a:clrScheme name="Office">${colors.map(([key, value]) => `<a:${key}>${value}</a:${key}>`).join('')}</a:clrScheme>` +
        '<a:fontScheme name="Office">' +
        '<a:majorFont><a:latin typeface="Calibri Light"/><a:ea typeface=""/><a:cs typeface=""/></a:majorFont>' +
        '<a:minorFont><a:latin typeface="Calibri"/><a:ea typeface=""/><a:cs typeface=""/></a:minorFont>' +
        '</a:fontScheme>' +
        '<a:fmtScheme name="Office">' +
        `<a:fillStyleLst>${fill}${fill}${fill}</a:fillStyleLst>` +
        `<a:lnStyleLst>${line}${line}${line}</a:lnStyleLst>` +
        '<a:effectStyleLst><a:effectStyle><a:effectLst/></a:effectStyle><a:effectStyle><a:effectLst/></a:effectStyle><a:effectStyle><a:effectLst/></a:effectStyle></a:effectStyleLst>' +
        `<a:bgFillStyleLst>${fill}${fill}${fill}</a:bgFillStyleLst>` +
        '</a:fmtScheme></a:themeElements><a:objectDefaults/><a:extraClrSchemeLst/></a:theme>'
    );
}

const CLR_MAP =
    'bg1="lt1" tx1="dk1" bg2="lt2" tx2="dk2" accent1="accent1" accent2="accent2" accent3="accent3" accent4="accent4" accent5="accent5" accent6="accent6" hlink="hlink" folHlink="folHlink"';
const LEVEL =
    '<a:lvl1pPr><a:defRPr sz="1800"><a:latin typeface="+mn-lt"/><a:ea typeface="+mn-ea"/><a:cs typeface="+mn-cs"/></a:defRPr></a:lvl1pPr>';

const master =
    `${DECL}<p:sldMaster ${ROOT_NS}><p:cSld><p:bg><p:bgRef idx="1001"><a:schemeClr val="bg1"/></p:bgRef></p:bg>${tree([])}</p:cSld>` +
    `<p:clrMap ${CLR_MAP}/><p:sldLayoutIdLst><p:sldLayoutId id="2147483649" r:id="rId1"/></p:sldLayoutIdLst>` +
    `<p:txStyles><p:titleStyle>${LEVEL}</p:titleStyle><p:bodyStyle>${LEVEL}</p:bodyStyle><p:otherStyle>${LEVEL}</p:otherStyle></p:txStyles></p:sldMaster>`;
const layout = `${DECL}<p:sldLayout ${ROOT_NS} type="blank" preserve="1"><p:cSld name="Blank">${tree([])}</p:cSld><p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:sldLayout>`;
const notesMaster =
    `${DECL}<p:notesMaster ${ROOT_NS}><p:cSld><p:bg><p:bgRef idx="1001"><a:schemeClr val="bg1"/></p:bgRef></p:bg>${tree([])}</p:cSld>` +
    `<p:clrMap ${CLR_MAP}/><p:notesStyle>${LEVEL}</p:notesStyle></p:notesMaster>`;

/** One package of these slides, their relationships and notes (the same master, layout, themes and pictures). */
async function writeDeck(out, slides, SLIDE_RELS, NOTES) {
    const numbers = slides.map((_, index) => index + 1);
    const noted = numbers.filter((n) => NOTES.has(n));

    const parts = [
        [
            '[Content_Types].xml',
            `${DECL}<Types xmlns="${NS.ct}">` +
                '<Default Extension="rels" ContentType="application/vnd.openxmlformats-package.relationships+xml"/>' +
                '<Default Extension="xml" ContentType="application/xml"/><Default Extension="png" ContentType="image/png"/>' +
                `<Override PartName="/ppt/presentation.xml" ContentType="${CT}.presentation.main+xml"/>` +
                `<Override PartName="/ppt/slideMasters/slideMaster1.xml" ContentType="${CT}.slideMaster+xml"/>` +
                `<Override PartName="/ppt/slideLayouts/slideLayout1.xml" ContentType="${CT}.slideLayout+xml"/>` +
                `<Override PartName="/ppt/notesMasters/notesMaster1.xml" ContentType="${CT}.notesMaster+xml"/>` +
                '<Override PartName="/ppt/theme/theme1.xml" ContentType="application/vnd.openxmlformats-officedocument.theme+xml"/>' +
                '<Override PartName="/ppt/theme/theme2.xml" ContentType="application/vnd.openxmlformats-officedocument.theme+xml"/>' +
                numbers
                    .map((n) => `<Override PartName="/ppt/slides/slide${n}.xml" ContentType="${CT}.slide+xml"/>`)
                    .join('') +
                noted
                    .map(
                        (n) =>
                            `<Override PartName="/ppt/notesSlides/notesSlide${n}.xml" ContentType="${CT}.notesSlide+xml"/>`,
                    )
                    .join('') +
                '</Types>',
        ],
        ['_rels/.rels', rels([['rId1', 'officeDocument', 'ppt/presentation.xml']])],
        [
            'ppt/presentation.xml',
            `${DECL}<p:presentation ${ROOT_NS} saveSubsetFonts="1">` +
                '<p:sldMasterIdLst><p:sldMasterId id="2147483648" r:id="rId1"/></p:sldMasterIdLst>' +
                '<p:notesMasterIdLst><p:notesMasterId r:id="rId20"/></p:notesMasterIdLst>' +
                `<p:sldIdLst>${numbers.map((n) => `<p:sldId id="${255 + n}" r:id="rId${n + 1}"/>`).join('')}</p:sldIdLst>` +
                `<p:sldSz cx="${SLIDE.cx}" cy="${SLIDE.cy}"/><p:notesSz cx="6858000" cy="9144000"/>` +
                '</p:presentation>',
        ],
        [
            'ppt/_rels/presentation.xml.rels',
            rels([
                ['rId1', 'slideMaster', 'slideMasters/slideMaster1.xml'],
                ...numbers.map((n) => [`rId${n + 1}`, 'slide', `slides/slide${n}.xml`]),
                ['rId20', 'notesMaster', 'notesMasters/notesMaster1.xml'],
                ['rId21', 'theme', 'theme/theme1.xml'],
            ]),
        ],
        ['ppt/slideMasters/slideMaster1.xml', master],
        [
            'ppt/slideMasters/_rels/slideMaster1.xml.rels',
            rels([
                ['rId1', 'slideLayout', '../slideLayouts/slideLayout1.xml'],
                ['rId2', 'theme', '../theme/theme1.xml'],
            ]),
        ],
        ['ppt/slideLayouts/slideLayout1.xml', layout],
        [
            'ppt/slideLayouts/_rels/slideLayout1.xml.rels',
            rels([['rId1', 'slideMaster', '../slideMasters/slideMaster1.xml']]),
        ],
        ['ppt/notesMasters/notesMaster1.xml', notesMaster],
        ['ppt/notesMasters/_rels/notesMaster1.xml.rels', rels([['rId1', 'theme', '../theme/theme2.xml']])],
        ['ppt/theme/theme1.xml', theme('Office Theme')],
        ['ppt/theme/theme2.xml', theme('Notes Theme')],
        ...slides.flatMap((xml, index) => {
            const n = index + 1;
            const list = [['rId1', 'slideLayout', '../slideLayouts/slideLayout1.xml'], ...SLIDE_RELS[index]];

            if (NOTES.has(n)) {
                list.push(['rId9', 'notesSlide', `../notesSlides/notesSlide${n}.xml`]);
            }

            return [
                [`ppt/slides/slide${n}.xml`, xml],
                [`ppt/slides/_rels/slide${n}.xml.rels`, rels(list)],
            ];
        }),
        ...noted.flatMap((n) => [
            [`ppt/notesSlides/notesSlide${n}.xml`, notes(n, NOTES.get(n))],
            [
                `ppt/notesSlides/_rels/notesSlide${n}.xml.rels`,
                rels([
                    ['rId1', 'notesMaster', '../notesMasters/notesMaster1.xml'],
                    ['rId2', 'slide', `../slides/slide${n}.xml`],
                ]),
            ],
        ]),
        ['ppt/media/image1.png', png(64, 60, [0x70, 0xad, 0x47])],
        ['ppt/media/image2.png', png(96, 34, [0xed, 0x7d, 0x31])],
    ];

    // ——— A stored ZIP with a fixed date (1980-01-01 00:00 UTC), parts in the order above ———

    const archive = new JSZip();
    const FIXED = new Date(Date.UTC(1980, 0, 1, 0, 0, 0));

    for (const [name, content] of parts) {
        archive.file(name, content, { date: FIXED, compression: 'STORE', createFolders: false });
    }

    const bytes = await archive.generateAsync({ type: 'nodebuffer', compression: 'STORE', platform: 'DOS' });

    mkdirSync(dirname(out), { recursive: true });
    writeFileSync(out, bytes);
    console.log(`Wrote ${out} (${bytes.length} bytes, ${slides.length} slides)`);
}

await writeDeck(OUT, slides, SLIDE_RELS, NOTES);

// ——— The edge-case deck: what the review of the interactive slides asked the tests to cover ———
//
// 1. Click through, no links, speaker notes holding an answer that must never reach a description.
// 2. Text with a web address and a "<": the converter writes plain words.
// 3. One text box, three runs, three different links (one hotspot per run).
// 4. A shape hidden in the Selection Pane (with text and a link of its own): not drawn, not a button.
// 5. A slide that says a click does not move on (advClick="0"): the author is told.
// 6. A "Next" arrow on a shape that starts hidden and appears after a click on the answer.
// 7. A Teeter that repeats for ever, and a caption drawn above the picture it wobbles.
// 8. A second click on the same shape (the effect waits for it): not a timed step.
// 9. Links to a program, to an action the player does not know, and to a web address.

const EDGE_SLIDES = [
    // 1. Click through
    slide([
        textBox(
            2,
            'TextBox 1',
            [180, 120, 920, 100],
            [paragraph([run('পরিচিতি: আজ আমরা যোগ শিখব', { font: 'Nikosh', bold: true, size: 4400 })])],
        ),
        textBox(
            3,
            'TextBox 2',
            [180, 300, 920, 80],
            [paragraph([run('পরের পাতায় যেতে ক্লিক করো', { font: 'Nikosh', size: 2800 })])],
        ),
    ]),
    // 2. A web address and a less-than sign in the text, a button named with an address
    slide([
        textBox(
            2,
            'TextBox 1',
            [180, 100, 920, 120],
            [paragraph([run('দেখো: https://nctb.gov.bd/book এবং মনে রাখো ৩ < ৫', { font: 'Nikosh', size: 3200 })])],
        ),
        button(
            11,
            'Rectangle: Rounded Corners 10',
            [400, 420, 480, 110],
            [
                paragraph(
                    [
                        run('শুরু www.example.org', {
                            font: 'Nikosh',
                            bold: true,
                            size: 3600,
                            fill: 'tx1',
                            link: hlink(JUMP, 'rId4', true),
                        }),
                    ],
                    true,
                ),
            ],
        ),
    ]),
    // 3. Three links in one text box
    slide([
        textBox(
            2,
            'TextBox 1',
            [180, 120, 920, 100],
            [paragraph([run('কোনটি সঠিক?', { font: 'Nikosh', bold: true, size: 4400 })])],
        ),
        textBox(
            3,
            'TextBox 2',
            [300, 330, 700, 80],
            [
                paragraph([
                    run('ক', { font: 'Nikosh', size: 4000, link: hlink(JUMP, 'rId4', true) }),
                    run('     ', { font: 'Nikosh', size: 4000 }),
                    run('খ', { font: 'Nikosh', size: 4000, link: hlink(JUMP, 'rId5', true) }),
                    run('     ', { font: 'Nikosh', size: 4000 }),
                    run('গ', { font: 'Nikosh', size: 4000, link: hlink(JUMP, 'rId6', true) }),
                ]),
            ],
        ),
    ]),
    // 4. A hidden answer
    slide([
        textBox(
            2,
            'TextBox 1',
            [180, 120, 920, 100],
            [paragraph([run('২ + ৩ = কত?', { font: 'Nikosh', bold: true, size: 5400 })])],
        ),
        textBox(
            3,
            'Hidden answer',
            [180, 400, 520, 80],
            [paragraph([run('গোপন উত্তর: ৫', { font: 'Nikosh', size: 3200, link: hlink(JUMP, 'rId4', true) })])],
            { hidden: true, shapeLink: hlink(JUMP, 'rId4') },
        ),
    ]),
    // 5. A click does not move on
    slide(
        [
            textBox(
                2,
                'TextBox 1',
                [180, 200, 920, 100],
                [paragraph([run('এই পাতা থেকে এগোনো যায় না', { font: 'Nikosh', bold: true, size: 4400 })])],
            ),
        ],
        { transition: '<p:transition advClick="0"><p:fade/></p:transition>' },
    ),
    // 6. A "Next" arrow that appears after the answer is clicked
    (() => {
        const next = ids();

        return slide(
            [
                textBox(
                    2,
                    'TextBox 1',
                    [180, 100, 920, 100],
                    [paragraph([run('৪ + ৪ = কত?', { font: 'Nikosh', bold: true, size: 5400 })])],
                ),
                textBox(
                    20,
                    'TextBox 19',
                    [300, 300, 160, 70],
                    [paragraph([run('৮', { font: 'Nikosh', bold: true, size: 4000 })])],
                ),
                button(
                    30,
                    'Arrow: Right 29',
                    [850, 480, 260, 120],
                    [paragraph([run('Next', { bold: true, size: 4400, fill: 'tx1' })], true)],
                    { shapeLink: hlink(SHOW('nextslide')) },
                ),
            ],
            {
                timing: interactiveTiming(next, [
                    (() => {
                        const seq = next();

                        return (
                            `<p:seq concurrent="1" nextAc="seek"><p:cTn id="${seq}" restart="whenNotActive" fill="hold" evtFilter="cancelBubble" nodeType="interactiveSeq">` +
                            `<p:stCondLst><p:cond evt="onClick" delay="0">${target('20')}</p:cond></p:stCondLst><p:endSync evt="end" delay="0"><p:rtn val="all"/></p:endSync><p:childTnLst>` +
                            `<p:par><p:cTn id="${next()}" fill="hold"><p:stCondLst><p:cond delay="0"/></p:stCondLst><p:childTnLst>` +
                            `<p:par><p:cTn id="${next()}" fill="hold"><p:stCondLst><p:cond delay="0"/></p:stCondLst><p:childTnLst>` +
                            `<p:par><p:cTn id="${next()}" presetID="1" presetClass="entr" presetSubtype="0" fill="hold" grpId="0" nodeType="clickEffect">` +
                            `<p:stCondLst><p:cond delay="0"/></p:stCondLst><p:childTnLst>${setVisibility(next, '30', 'visible')}</p:childTnLst></p:cTn></p:par>` +
                            '</p:childTnLst></p:cTn></p:par></p:childTnLst></p:cTn></p:par></p:childTnLst></p:cTn>' +
                            `<p:nextCondLst><p:cond evt="onClick" delay="0">${target('20')}</p:cond></p:nextCondLst></p:seq>`
                        );
                    })(),
                ]),
            },
        );
    })(),
    // 7. A Teeter that repeats for ever (the owner's slide 2: strokes of 50 and 100 ms), under a caption
    (() => {
        const next = ids();

        return slide(
            [
                picture(9, 'Picture 8', [500, 250, 320, 300], 'rId2'),
                textBox(
                    12,
                    'TextBox 11',
                    [540, 280, 240, 60],
                    [paragraph([run('রোবট', { font: 'Nikosh', bold: true, size: 3600, fill: 'tx1' })], true)],
                ),
                textBox(
                    13,
                    'TextBox 12',
                    [180, 100, 920, 100],
                    [paragraph([run('দেখো, রোবট দুলছে', { font: 'Nikosh', size: 4400 })])],
                ),
            ],
            {
                timing: mainSequence(next, [
                    {
                        auto: true,
                        effects: [
                            teeter(next, '9', {
                                nodeType: 'withEffect',
                                repeat: 'indefinite',
                                strokes: [
                                    [120000, 50, 0],
                                    [-240000, 100, 100],
                                    [240000, 100, 200],
                                    [-240000, 100, 300],
                                    [120000, 100, 400],
                                ],
                            }),
                        ],
                    },
                ]),
            },
        );
    })(),
    // 8. A second click on the same shape: the banner is shown by the first, hidden by the second (not timed)
    (() => {
        const next = ids();
        const seq = next();

        return slide(
            [
                textBox(
                    2,
                    'TextBox 1',
                    [180, 100, 920, 100],
                    [paragraph([run('৭ + ৭ = কত?', { font: 'Nikosh', bold: true, size: 5400 })])],
                ),
                tryAgain(15, 610),
                textBox(
                    4,
                    'TextBox 3',
                    [300, 330, 160, 60],
                    [paragraph([run('৭২৪', { font: 'Nikosh', bold: true, size: 3600 })])],
                ),
            ],
            {
                timing: interactiveTiming(next, [
                    `<p:seq concurrent="1" nextAc="seek"><p:cTn id="${seq}" restart="whenNotActive" fill="hold" evtFilter="cancelBubble" nodeType="interactiveSeq">` +
                        `<p:stCondLst><p:cond evt="onClick" delay="0">${target('4')}</p:cond></p:stCondLst><p:endSync evt="end" delay="0"><p:rtn val="all"/></p:endSync><p:childTnLst>` +
                        `<p:par><p:cTn id="${next()}" fill="hold"><p:stCondLst><p:cond delay="0"/></p:stCondLst><p:childTnLst>` +
                        `<p:par><p:cTn id="${next()}" fill="hold"><p:stCondLst><p:cond delay="0"/></p:stCondLst><p:childTnLst>` +
                        `<p:par><p:cTn id="${next()}" presetID="1" presetClass="entr" presetSubtype="0" fill="hold" grpId="0" nodeType="clickEffect">` +
                        `<p:stCondLst><p:cond delay="0"/></p:stCondLst><p:childTnLst>${setVisibility(next, '15', 'visible')}</p:childTnLst></p:cTn></p:par>` +
                        '</p:childTnLst></p:cTn></p:par></p:childTnLst></p:cTn></p:par>' +
                        `<p:par><p:cTn id="${next()}" fill="hold"><p:stCondLst><p:cond delay="indefinite"/></p:stCondLst><p:childTnLst>` +
                        `<p:par><p:cTn id="${next()}" fill="hold"><p:stCondLst><p:cond delay="0"/></p:stCondLst><p:childTnLst>` +
                        `<p:par><p:cTn id="${next()}" presetID="1" presetClass="exit" presetSubtype="0" fill="hold" grpId="1" nodeType="clickEffect">` +
                        `<p:stCondLst><p:cond delay="1500"/></p:stCondLst><p:childTnLst>${setVisibility(next, '15', 'hidden')}</p:childTnLst></p:cTn></p:par>` +
                        '</p:childTnLst></p:cTn></p:par></p:childTnLst></p:cTn></p:par></p:childTnLst></p:cTn>' +
                        `<p:nextCondLst><p:cond evt="onClick" delay="0">${target('4')}</p:cond></p:nextCondLst></p:seq>`,
                ]),
            },
        );
    })(),
    // 9. Links to a program, to an action the player does not know, and to a web address; and the way out
    slide([
        textBox(
            2,
            'TextBox 1',
            [180, 80, 920, 100],
            [paragraph([run('শেষ পাতা', { font: 'Nikosh', bold: true, size: 4400 })])],
        ),
        button(
            11,
            'Run program',
            [100, 250, 340, 100],
            [paragraph([run('প্রোগ্রাম', { font: 'Nikosh', bold: true, size: 3000, fill: 'tx1' })], true)],
            { shapeLink: hlink('ppaction://program') },
        ),
        button(
            12,
            'Custom show',
            [470, 250, 340, 100],
            [paragraph([run('কাস্টম শো', { font: 'Nikosh', bold: true, size: 3000, fill: 'tx1' })], true)],
            { shapeLink: hlink('ppaction://customshow?id=0&amp;return=true') },
        ),
        button(
            13,
            'Web page',
            [840, 250, 340, 100],
            [paragraph([run('ওয়েব', { font: 'Nikosh', bold: true, size: 3000, fill: 'tx1' })], true)],
            { shapeLink: hlink('', 'rId5') },
        ),
        button(
            14,
            'Finish',
            [450, 480, 380, 110],
            [paragraph([run('শেষ করো', { font: 'Nikosh', bold: true, size: 3600, fill: 'tx1' })], true)],
            { shapeLink: hlink(SHOW('endshow')), accent: 'accent6' },
        ),
    ]),
];

const EDGE_RELS = [
    [],
    // 2: Start → slide 3
    [['rId4', 'slide', 'slide3.xml']],
    // 3: ক → 4, খ → 5, গ → 6
    [
        ['rId4', 'slide', 'slide4.xml'],
        ['rId5', 'slide', 'slide5.xml'],
        ['rId6', 'slide', 'slide6.xml'],
    ],
    // 4: the hidden answer → slide 5
    [['rId4', 'slide', 'slide5.xml']],
    [],
    [],
    // 7: a picture
    [['rId2', 'image', '../media/image1.png']],
    [],
    // 9: a web address
    [['rId5', 'hyperlink', 'https://example.invalid/page', true]],
];

const EDGE_NOTES = new Map([
    [1, 'উত্তর: সাত। ছাত্রদের আগে ভাবতে দাও, তারপর উত্তর বলো।'],
    [4, 'গোপন উত্তর হলো ৫।'],
]);

await writeDeck(OUT_EDGE, EDGE_SLIDES, EDGE_RELS, EDGE_NOTES);
