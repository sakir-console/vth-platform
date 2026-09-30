/**
 * Writes the small PowerPoint fixture used by the `.pptx` importer tests
 * (O-10): tests/Fixtures/pptx/bangla-notes.pptx. Run it with
 * `node scripts/make-pptx-fixture.mjs`; the output is byte-for-byte the same
 * on every run (stored ZIP entries, a fixed date, a stored PNG), so the
 * committed file can be checked against it.
 *
 * Three 16:9 slides with speaker notes:
 * 1. Unicode Bangla in "Nikosh" (not embedded; the Studio maps it to Hind
 *    Siliguri), a blue rectangle, and two paragraphs of Unicode notes.
 * 2. A Unicode title and a body in the legacy Bijoy font SutonnyMJ ("Avwg
 *    fvZ LvB" is আমি ভাত খাই typed for Bijoy), with Unicode notes.
 * 3. Latin and Bangla text, an embedded PNG picture, a hyperlink and a
 *    picture linked from outside the file (both external relationships the
 *    importer strips, so nothing is ever fetched), with notes in SutonnyMJ.
 *
 * It also writes tests/Fixtures/pptx/colour-payloads.pptx: the same deck
 * whose slide background, text run, shape and theme colours are CSS that
 * would add a remote `url(…)` background layer (the importer normalises
 * every colour first, so nothing is fetched).
 */
import { mkdirSync, writeFileSync } from 'node:fs';
import { dirname, resolve } from 'node:path';
import { fileURLToPath } from 'node:url';
import { deflateSync } from 'node:zlib';

const OUT = resolve(dirname(fileURLToPath(import.meta.url)), '../tests/Fixtures/pptx/bangla-notes.pptx');
const PAYLOADS_OUT = resolve(dirname(OUT), 'colour-payloads.pptx');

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

// ——— Picture: a 64 × 48 blue PNG, stored (deflate level 0), so the bytes never change ———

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

// ——— Parts ———

const EMU = 914400;
const SLIDE = { cx: 12192000, cy: 6858000 };

function run(text, { font, bold = false, size = 3200, link } = {}) {
    const fonts = font ? `<a:latin typeface="${font}"/><a:cs typeface="${font}"/>` : '';
    const hyperlink = link ? `<a:hlinkClick r:id="${link}"/>` : '';

    return `<a:r><a:rPr lang="bn-BD" sz="${size}"${bold ? ' b="1"' : ''} dirty="0">${fonts}${hyperlink}</a:rPr><a:t>${escape(text)}</a:t></a:r>`;
}

function textBox(id, name, [x, y, w, h], paragraphs) {
    return (
        `<p:sp><p:nvSpPr><p:cNvPr id="${id}" name="${name}"/><p:cNvSpPr txBox="1"/><p:nvPr/></p:nvSpPr>` +
        `<p:spPr><a:xfrm><a:off x="${x * EMU}" y="${y * EMU}"/><a:ext cx="${w * EMU}" cy="${h * EMU}"/></a:xfrm>` +
        '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom><a:noFill/></p:spPr>' +
        '<p:txBody><a:bodyPr wrap="square" rtlCol="0"><a:spAutoFit/></a:bodyPr><a:lstStyle/>' +
        paragraphs.map((runs) => `<a:p>${runs.join('')}</a:p>`).join('') +
        '</p:txBody></p:sp>'
    );
}

function rectangle(id, [x, y, w, h], color) {
    return (
        `<p:sp><p:nvSpPr><p:cNvPr id="${id}" name="Rectangle ${id}"/><p:cNvSpPr/><p:nvPr/></p:nvSpPr>` +
        `<p:spPr><a:xfrm><a:off x="${x * EMU}" y="${y * EMU}"/><a:ext cx="${w * EMU}" cy="${h * EMU}"/></a:xfrm>` +
        `<a:prstGeom prst="rect"><a:avLst/></a:prstGeom><a:solidFill><a:srgbClr val="${color}"/></a:solidFill>` +
        '<a:ln><a:noFill/></a:ln></p:spPr></p:sp>'
    );
}

function picture(id, name, [x, y, w, h], blip) {
    return (
        `<p:pic><p:nvPicPr><p:cNvPr id="${id}" name="${name}" descr=""/><p:cNvPicPr><a:picLocks noChangeAspect="1"/></p:cNvPicPr><p:nvPr/></p:nvPicPr>` +
        `<p:blipFill>${blip}<a:stretch><a:fillRect/></a:stretch></p:blipFill>` +
        `<p:spPr><a:xfrm><a:off x="${x * EMU}" y="${y * EMU}"/><a:ext cx="${w * EMU}" cy="${h * EMU}"/></a:xfrm>` +
        '<a:prstGeom prst="rect"><a:avLst/></a:prstGeom></p:spPr></p:pic>'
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

function slide(shapes) {
    return `${DECL}<p:sld ${ROOT_NS}><p:cSld>${tree(shapes)}</p:cSld><p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:sld>`;
}

function notes(number, paragraphs) {
    const image =
        '<p:sp><p:nvSpPr><p:cNvPr id="2" name="Slide Image Placeholder 1"/><p:cNvSpPr><a:spLocks noGrp="1" noRot="1" noChangeAspect="1"/></p:cNvSpPr>' +
        '<p:nvPr><p:ph type="sldImg"/></p:nvPr></p:nvSpPr><p:spPr/></p:sp>';
    const body =
        '<p:sp><p:nvSpPr><p:cNvPr id="3" name="Notes Placeholder 2"/><p:cNvSpPr><a:spLocks noGrp="1"/></p:cNvSpPr>' +
        '<p:nvPr><p:ph type="body" idx="1"/></p:nvPr></p:nvSpPr><p:spPr/><p:txBody><a:bodyPr/><a:lstStyle/>' +
        paragraphs.map((runs) => `<a:p>${runs.join('')}</a:p>`).join('') +
        '</p:txBody></p:sp>';
    const slideNumber =
        '<p:sp><p:nvSpPr><p:cNvPr id="4" name="Slide Number Placeholder 3"/><p:cNvSpPr><a:spLocks noGrp="1"/></p:cNvSpPr>' +
        '<p:nvPr><p:ph type="sldNum" sz="quarter" idx="5"/></p:nvPr></p:nvSpPr><p:spPr/><p:txBody><a:bodyPr/><a:lstStyle/>' +
        `<a:p><a:fld id="{B6F15528-21DE-4FAA-801E-634DDDAF4B2B}" type="slidenum"><a:rPr lang="en-US"/><a:t>${number}</a:t></a:fld></a:p>` +
        '</p:txBody></p:sp>';

    return `${DECL}<p:notes ${ROOT_NS}><p:cSld>${tree([image, body, slideNumber])}</p:cSld><p:clrMapOvr><a:masterClrMapping/></p:clrMapOvr></p:notes>`;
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

const slides = [
    slide([
        rectangle(2, [0.8, 0.6, 12.2, 0.25], '4472C4'),
        textBox(3, 'Title 1', [0.8, 1.1, 11.7, 1.4], [[run('যোগ করি', { font: 'Nikosh', bold: true, size: 5400 })]]),
        textBox(4, 'Body 2', [0.8, 3.0, 11.7, 1.4], [[run('২ + ৩ = ৫', { font: 'Nikosh', size: 4400 })]]),
    ]),
    slide([
        textBox(
            2,
            'Title 1',
            [0.8, 1.1, 11.7, 1.4],
            [[run('বিজয় ফন্টের লেখা', { font: 'Nikosh', bold: true, size: 5400 })]],
        ),
        textBox(3, 'Body 2', [0.8, 3.0, 11.7, 1.4], [[run('Avwg fvZ LvB', { font: 'SutonnyMJ', size: 4400 })]]),
    ]),
    slide([
        picture(2, 'Picture 1', [9.4, 1.0, 3.0, 2.25], '<a:blip r:embed="rId2"/>'),
        picture(3, 'Linked picture 2', [9.4, 3.9, 3.0, 2.25], '<a:blip r:link="rId4"/>'),
        textBox(4, 'Title 3', [0.8, 1.1, 8.2, 1.4], [[run('I eat rice.', { bold: true, size: 5400 })]]),
        textBox(
            5,
            'Body 4',
            [0.8, 3.0, 8.2, 2.4],
            [
                [run('আমি ভাত খাই।', { font: 'Nikosh', size: 4000 })],
                [run('আরও পড়ো', { font: 'Nikosh', size: 2800, link: 'rId5' })],
            ],
        ),
    ]),
];

const notesPages = [
    notes(1, [
        [run('দুটি আপেলের সঙ্গে আরও তিনটি আপেল যোগ করলে পাঁচটি আপেল হয়।', { size: 1200 })],
        [run('আঙুল গুনে দেখাও।', { size: 1200 })],
    ]),
    notes(2, [[run('এই স্লাইডের লেখা পুরোনো বিজয় ফন্টে লেখা।', { size: 1200 })]]),
    notes(3, [[run('Avwg cÖwZw`b fvZ LvB|', { font: 'SutonnyMJ', size: 1200 })]]),
];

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
            [1, 2, 3]
                .map(
                    (n) =>
                        `<Override PartName="/ppt/slides/slide${n}.xml" ContentType="${CT}.slide+xml"/>` +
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
            '<p:notesMasterIdLst><p:notesMasterId r:id="rId5"/></p:notesMasterIdLst>' +
            '<p:sldIdLst><p:sldId id="256" r:id="rId2"/><p:sldId id="257" r:id="rId3"/><p:sldId id="258" r:id="rId4"/></p:sldIdLst>' +
            `<p:sldSz cx="${SLIDE.cx}" cy="${SLIDE.cy}"/><p:notesSz cx="6858000" cy="9144000"/>` +
            '</p:presentation>',
    ],
    [
        'ppt/_rels/presentation.xml.rels',
        rels([
            ['rId1', 'slideMaster', 'slideMasters/slideMaster1.xml'],
            ['rId2', 'slide', 'slides/slide1.xml'],
            ['rId3', 'slide', 'slides/slide2.xml'],
            ['rId4', 'slide', 'slides/slide3.xml'],
            ['rId5', 'notesMaster', 'notesMasters/notesMaster1.xml'],
            ['rId6', 'theme', 'theme/theme1.xml'],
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
        const list = [
            ['rId1', 'slideLayout', '../slideLayouts/slideLayout1.xml'],
            ['rId3', 'notesSlide', `../notesSlides/notesSlide${n}.xml`],
        ];

        if (n === 3) {
            list.push(
                ['rId2', 'image', '../media/image1.png'],
                ['rId4', 'image', 'http://example.invalid/tracker.png', true],
                ['rId5', 'hyperlink', 'http://example.invalid/more', true],
            );
        }

        return [
            [`ppt/slides/slide${n}.xml`, xml],
            [`ppt/slides/_rels/slide${n}.xml.rels`, rels(list)],
        ];
    }),
    ...notesPages.flatMap((xml, index) => [
        [`ppt/notesSlides/notesSlide${index + 1}.xml`, xml],
        [
            `ppt/notesSlides/_rels/notesSlide${index + 1}.xml.rels`,
            rels([
                ['rId1', 'notesMaster', '../notesMasters/notesMaster1.xml'],
                ['rId2', 'slide', `../slides/slide${index + 1}.xml`],
            ]),
        ],
    ]),
    ['ppt/media/image1.png', png(64, 48, [0x44, 0x72, 0xc4])],
];

// ——— A stored ZIP with a fixed date (1980-01-01 00:00) ———

function zip(entries) {
    const locals = [];
    const centrals = [];
    let offset = 0;

    for (const [name, content] of entries) {
        const data = Buffer.isBuffer(content) ? content : Buffer.from(content, 'utf8');
        const file = Buffer.from(name, 'utf8');
        const crc = crc32(data);
        const local = Buffer.alloc(30 + file.length);
        local.writeUInt32LE(0x04034b50, 0);
        local.writeUInt16LE(20, 4);
        local.writeUInt16LE(0x0800, 6);
        local.writeUInt16LE(0, 8);
        local.writeUInt16LE(0, 10);
        local.writeUInt16LE(0x0021, 12);
        local.writeUInt32LE(crc, 14);
        local.writeUInt32LE(data.length, 18);
        local.writeUInt32LE(data.length, 22);
        local.writeUInt16LE(file.length, 26);
        file.copy(local, 30);

        const central = Buffer.alloc(46 + file.length);
        central.writeUInt32LE(0x02014b50, 0);
        central.writeUInt16LE(20, 4);
        central.writeUInt16LE(20, 6);
        central.writeUInt16LE(0x0800, 8);
        central.writeUInt16LE(0, 10);
        central.writeUInt16LE(0, 12);
        central.writeUInt16LE(0x0021, 14);
        central.writeUInt32LE(crc, 16);
        central.writeUInt32LE(data.length, 20);
        central.writeUInt32LE(data.length, 24);
        central.writeUInt16LE(file.length, 28);
        central.writeUInt32LE(offset, 42);
        file.copy(central, 46);

        locals.push(local, data);
        centrals.push(central);
        offset += local.length + data.length;
    }

    const directory = Buffer.concat(centrals);
    const end = Buffer.alloc(22);
    end.writeUInt32LE(0x06054b50, 0);
    end.writeUInt16LE(entries.length, 8);
    end.writeUInt16LE(entries.length, 10);
    end.writeUInt32LE(directory.length, 12);
    end.writeUInt32LE(offset, 16);

    return Buffer.concat([...locals, directory, end]);
}

// ——— The same deck with colour values that are CSS (tests/Fixtures/pptx/colour-payloads.pptx) ———
//
// Each would add a remote background layer if copied into CSS as written (the renderer builds
// `linear-gradient(…)` from colour values and sets it with `style.background`): the slide background, a
// text run's gradient fill, a shape's gradient fill, and the theme's accent and light colours (used by a
// shape and by the master background on every slide). The importer must fetch none of them.

const payload = (name) => `000000 0%), url(http://payload.invalid/${name}.png), linear-gradient(#000, #000`;
const gradient = (name) =>
    `<a:gradFill><a:gsLst><a:gs pos="0"><a:srgbClr val="FFFFFF"/></a:gs><a:gs pos="100000"><a:srgbClr val="${escape(payload(name))}"/></a:gs></a:gsLst><a:lin ang="0"/></a:gradFill>`;

function replaced(xml, from, to) {
    if (!xml.includes(from)) {
        throw new Error(`fixture: "${from}" not found`);
    }

    return xml.replace(from, to);
}

const hostileSlide = replaced(
    replaced(
        replaced(
            slides[0],
            '<p:cSld>',
            `<p:cSld><p:bg><p:bgPr>${gradient('background')}<a:effectLst/></p:bgPr></p:bg>`,
        ),
        '<a:solidFill><a:srgbClr val="4472C4"/></a:solidFill>',
        gradient('shape'),
    ),
    '<a:rPr lang="bn-BD" sz="5400" b="1" dirty="0">',
    `<a:rPr lang="bn-BD" sz="5400" b="1" dirty="0">${gradient('text')}`,
).replace(
    '</p:spTree>',
    `${replaced(rectangle(5, [0.8, 5.0, 4.0, 1.0], '000000'), '<a:srgbClr val="000000"/>', '<a:schemeClr val="accent1"/>')}</p:spTree>`,
);
const hostileTheme = replaced(
    replaced(
        theme('Office Theme'),
        '<a:srgbClr val="4472C4"/>',
        `<a:srgbClr val="${escape(payload('theme-accent'))}"/>`,
    ),
    'lastClr="FFFFFF"',
    `lastClr="${escape(payload('theme-light'))}"`,
);
const hostileParts = parts.map(([name, content]) =>
    name === 'ppt/slides/slide1.xml'
        ? [name, hostileSlide]
        : name === 'ppt/theme/theme1.xml'
          ? [name, hostileTheme]
          : [name, content],
);

mkdirSync(dirname(OUT), { recursive: true });
writeFileSync(OUT, zip(parts));
console.log(`Wrote ${OUT}`);
writeFileSync(PAYLOADS_OUT, zip(hostileParts));
console.log(`Wrote ${PAYLOADS_OUT}`);
