/**
 * PowerPoint files for the `.pptx` importer tests: the committed fixture
 * (tests/Fixtures/pptx/bangla-notes.pptx, written by
 * scripts/make-pptx-fixture.mjs), small presentations built in memory for
 * the edge cases, and the signature of a legacy `.ppt`.
 */
import FIXTURE_URL from '../../../../../tests/Fixtures/pptx/bangla-notes.pptx?inline';

import { zip } from './zipFixtures';

/** The committed fixture as a data URL (Vite's `?inline`). */
export const FIXTURE = FIXTURE_URL;

/** The bytes of a data URL. */
export function bytesOf(dataUrl: string): ArrayBuffer {
    const binary = atob(dataUrl.slice(dataUrl.indexOf(',') + 1));
    const bytes = new Uint8Array(binary.length);

    for (let index = 0; index < binary.length; index++) {
        bytes[index] = binary.charCodeAt(index);
    }

    return bytes.buffer;
}

/** The first bytes of an OLE compound file: a legacy `.ppt` (or an encrypted Office file). */
export function legacyPpt(): ArrayBuffer {
    return new Uint8Array([0xd0, 0xcf, 0x11, 0xe0, 0xa1, 0xb1, 0x1a, 0xe1, 0, 0, 0, 0]).buffer;
}

const NS =
    'xmlns:a="http://schemas.openxmlformats.org/drawingml/2006/main" xmlns:r="http://schemas.openxmlformats.org/officeDocument/2006/relationships" xmlns:p="http://schemas.openxmlformats.org/presentationml/2006/main"';
const RT = 'http://schemas.openxmlformats.org/officeDocument/2006/relationships';

function rels(list: [string, string, string][]): string {
    return (
        '<Relationships xmlns="http://schemas.openxmlformats.org/package/2006/relationships">' +
        list
            .map(([id, type, target]) => `<Relationship Id="${id}" Type="${RT}/${type}" Target="${target}"/>`)
            .join('') +
        '</Relationships>'
    );
}

export interface SlideSpec {
    /** The runs of the slide's one text box. */
    body: string;
    hidden?: boolean;
    /** Plain notes text (one run, no font). */
    notes?: string;
}

/** A small presentation: one master and theme, a text box per slide, notes where given. */
export function pptx(options: {
    slides: SlideSpec[];
    method?: number;
    minorLatin?: string;
    presentationRoot?: string;
    /** The slide (by index) each entry of the slide list names; by default each slide once, in order. */
    slideList?: number[];
}): Promise<ArrayBuffer> {
    const method = options.method ?? 0;
    const root = options.presentationRoot ?? 'presentation';
    const entries: { name: string; data: string; method: number }[] = [
        { name: '_rels/.rels', data: rels([['rId1', 'officeDocument', 'ppt/presentation.xml']]), method },
        {
            name: 'ppt/presentation.xml',
            data:
                `<p:${root} ${NS}><p:sldIdLst>` +
                (options.slideList ?? options.slides.map((_, index) => index))
                    .map((slide, index) => `<p:sldId id="${256 + index}" r:id="rId${slide + 2}"/>`)
                    .join('') +
                `</p:sldIdLst><p:sldSz cx="12192000" cy="6858000"/></p:${root}>`,
            method,
        },
        {
            name: 'ppt/_rels/presentation.xml.rels',
            data: rels([
                ['rId1', 'slideMaster', 'slideMasters/slideMaster1.xml'],
                ...options.slides.map((_, index): [string, string, string] => [
                    `rId${index + 2}`,
                    'slide',
                    `slides/slide${index + 1}.xml`,
                ]),
            ]),
            method,
        },
        { name: 'ppt/slideMasters/slideMaster1.xml', data: `<p:sldMaster ${NS}><p:cSld/></p:sldMaster>`, method },
        {
            name: 'ppt/slideMasters/_rels/slideMaster1.xml.rels',
            data: rels([['rId1', 'theme', '../theme/theme1.xml']]),
            method,
        },
        {
            name: 'ppt/theme/theme1.xml',
            data:
                `<a:theme ${NS}><a:themeElements><a:fontScheme name="x">` +
                '<a:majorFont><a:latin typeface="Calibri Light"/></a:majorFont>' +
                `<a:minorFont><a:latin typeface="${options.minorLatin ?? 'Calibri'}"/></a:minorFont>` +
                '</a:fontScheme></a:themeElements></a:theme>',
            method,
        },
    ];

    options.slides.forEach((slide, index) => {
        const n = index + 1;
        entries.push(
            {
                name: `ppt/slides/slide${n}.xml`,
                data:
                    `<p:sld ${NS}${slide.hidden ? ' show="0"' : ''}><p:cSld><p:spTree><p:sp><p:txBody><a:bodyPr/>` +
                    `<a:p>${slide.body}</a:p></p:txBody></p:sp></p:spTree></p:cSld></p:sld>`,
                method,
            },
            {
                name: `ppt/slides/_rels/slide${n}.xml.rels`,
                data: rels([
                    ['rId1', 'slideLayout', '../slideLayouts/slideLayout1.xml'],
                    ...(slide.notes === undefined
                        ? []
                        : [['rId2', 'notesSlide', `../notesSlides/notesSlide${n}.xml`] as [string, string, string]]),
                ]),
                method,
            },
        );

        if (slide.notes !== undefined) {
            entries.push({
                name: `ppt/notesSlides/notesSlide${n}.xml`,
                data:
                    `<p:notes ${NS}><p:cSld><p:spTree><p:sp><p:nvSpPr><p:nvPr><p:ph type="body" idx="1"/></p:nvPr></p:nvSpPr>` +
                    `<p:txBody><a:p><a:r><a:t>${slide.notes}</a:t></a:r></a:p></p:txBody></p:sp></p:spTree></p:cSld></p:notes>`,
                method,
            });
        }
    });

    entries.push(
        {
            name: 'ppt/slideLayouts/slideLayout1.xml',
            data: `<p:sldLayout ${NS}><p:cSld/></p:sldLayout>`,
            method,
        },
        {
            name: 'ppt/slideLayouts/_rels/slideLayout1.xml.rels',
            data: rels([['rId1', 'slideMaster', '../slideMasters/slideMaster1.xml']]),
            method,
        },
    );

    return zip(entries);
}
