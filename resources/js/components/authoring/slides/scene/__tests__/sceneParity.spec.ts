/**
 * The parity gate between the converter and the server's `SceneValidator` (O-16).
 *
 * The converter's output for the committed fixture decks, and what it makes of a table of awkward texts, are committed as
 * JSON under tests/Fixtures/scene/. The PHP tests feed exactly those files to the real SceneValidator, so the one oracle
 * is the server's own code, never a second copy of its rules in TypeScript. This spec keeps the files equal to what the
 * converter makes TODAY: when the converter (or a fixture deck) changes, the committed JSON no longer matches, this fails
 * with the command that rewrites it, and the PHP tests then run against the new output. Never edit those files by hand.
 *
 *     UPDATE_SCENE_FIXTURES=1 npx vitest run resources/js/components/authoring/slides/scene/__tests__/sceneParity.spec.ts
 */
import { describe, expect, it } from 'vitest';

import { convertPptxToScene } from '@/components/authoring/slides/scene/convert';
import { cleanText } from '@/components/authoring/slides/scene/text';
import { resolveSceneMedia, SCENE_LIMITS, sceneMediaRefs } from '@/components/slides/scene/types';

import { TEXTS } from './buildHarness';
import { fakeSceneDeps, sceneEdgeFixtureBytes, sceneFixtureBytes } from './fakeScene';
import { motionDeckBytes } from './motionTiming';
import { sceneInvariants } from './sceneInvariants';

// The project's TypeScript has no Node types (it is the browser's code); these tests run in Node, so the few things
// they need from it are reached through the global `process` and a dynamic import, typed here by hand.
interface NodeProcess {
    env: Record<string, string | undefined>;
    cwd(): string;
}
interface NodeFiles {
    mkdirSync(path: string, options: { recursive: boolean }): void;
    readFileSync(path: string, encoding: 'utf8'): string;
    writeFileSync(path: string, data: string): void;
}
const nodeProcess = (globalThis as unknown as { process: NodeProcess }).process;
const nodeFiles = (): Promise<NodeFiles> => import(/* @vite-ignore */ ['node', 'fs'].join(':')) as Promise<NodeFiles>;

/** Where the files live (the tests run from the project root). */
const DIRECTORY = `${nodeProcess.cwd().replace(/\\/g, '/')}/tests/Fixtures/scene/`;
const UPDATE = nodeProcess.env.UPDATE_SCENE_FIXTURES === '1';
const COMMAND =
    'UPDATE_SCENE_FIXTURES=1 npx vitest run resources/js/components/authoring/slides/scene/__tests__/sceneParity.spec.ts';

const CROCKFORD = '0123456789ABCDEFGHJKMNPQRSTVWXYZ';

/** A valid ULID that depends only on the picture's number: "01JSCENE" + zeros + the number in two base-32 digits. */
export const ulidOf = (n: number): string =>
    `01JSCENE${'0'.repeat(16)}${CROCKFORD[Math.floor(n / 32)]}${CROCKFORD[n % 32]}`;

const escapeCodePoint = (character: string): string =>
    [...character]
        .map((c) => c.codePointAt(0)!)
        .flatMap((cp) => (cp > 0xffff ? [0xd800 + ((cp - 0x10000) >> 10), 0xdc00 + ((cp - 0x10000) & 0x3ff)] : [cp]))
        .map((unit) => `\\u${unit.toString(16).padStart(4, '0')}`)
        .join('');

/** Pretty JSON, UTF-8, with the characters that cannot be seen (joiners, bidi marks, separators) written as escapes. */
const jsonOf = (value: unknown): string =>
    `${JSON.stringify(value, null, 2).replace(/[\p{Cf}\p{Zl}\p{Zp}\p{Co}]/gu, escapeCodePoint)}\n`;

async function committed(name: string, actual: string): Promise<void> {
    const path = `${DIRECTORY}${name}`;
    const files = await nodeFiles();

    if (UPDATE) {
        files.mkdirSync(DIRECTORY, { recursive: true });
        files.writeFileSync(path, actual);
    }

    let expected: string;

    try {
        expected = files.readFileSync(path, 'utf8');
    } catch {
        throw new Error(`tests/Fixtures/scene/${name} is missing: run ${COMMAND} and commit it.`);
    }

    // A readable difference first, then the exact bytes.
    expect(JSON.parse(actual)).toEqual(JSON.parse(expected));
    expect(actual, `tests/Fixtures/scene/${name} is out of date: run ${COMMAND}`).toBe(expected);
}

async function sceneOf(bytes: ArrayBuffer) {
    const fake = await fakeSceneDeps(bytes);
    const conversion = await convertPptxToScene(bytes, { texts: TEXTS }, fake.deps);
    const ids = new Map(conversion.images.map((image, index) => [image.id, ulidOf(index + 1)]));

    return { conversion, scene: resolveSceneMedia(conversion.draft, ids) };
}

describe('the scenes the server is asked to validate (O-16)', () => {
    it('are the committed scene of the robot-mission deck, picture ids made into fixed ULIDs', async () => {
        const { scene } = await sceneOf(sceneFixtureBytes());

        await committed('robot-mission.scene.json', jsonOf(scene));
    });

    it('are the committed scene of the edge-case deck: hotspots on layers, rotate cycles, a way forward, full-width brackets', async () => {
        const { scene } = await sceneOf(sceneEdgeFixtureBytes());

        await committed('edge-cases.scene.json', jsonOf(scene));
    });

    it('are the committed scene of the deck of awkward timings (D-248): a Teeter of seven 57 ms strokes, 24 effects 100 ms apart, chained fades, a fade no speed can save', async () => {
        const { scene } = await sceneOf(await motionDeckBytes());

        await committed('motion-converted.scene.json', jsonOf(scene));
    });

    it("use valid ULIDs for every picture, and satisfy the converter's own invariants", async () => {
        for (const bytes of [sceneFixtureBytes(), sceneEdgeFixtureBytes(), await motionDeckBytes()]) {
            const { scene } = await sceneOf(bytes);
            const refs = sceneMediaRefs(scene);

            expect(refs.length).toBeGreaterThan(5);
            expect(refs.every((id) => /^[0-7][0-9A-HJKMNP-TV-Z]{25}$/.test(id))).toBe(true);
            expect(sceneInvariants(scene)).toEqual([]);
        }

        expect(new Set([1, 2, 31, 32, 33, 150].map(ulidOf)).size).toBe(6);
        expect(ulidOf(150)).toBe(`01JSCENE${'0'.repeat(16)}4P`);
    });
});

/** Texts as decks hold them. The converter's answer is committed with each; an empty answer means "no usable words". */
const TEXT_INPUTS: string[] = [
    // Web addresses
    'দেখো: https://nctb.gov.bd/book তারপর বলো',
    'Watch the video: https://youtu.be/abc123',
    'Download ftp://files.example.org/a.zip now',
    'See www.example.org for more',
    'Write to mailto:teacher@example.org please',
    'javascript:alert(1)',
    'javascript: is a language',
    'vbscript : x',
    'livescript:x',
    'Open data:text/html;base64,PHNjcmlwdD4= now',
    'Call tel:+8801700000000',
    'file:///C:/secret.txt and about:blank',
    'java\u200dscript:alert(1) hidden by a joiner',
    'ht\u200btps://hidden.example/x by a zero-width space',
    'Only an address: https://example.org/',
    'Data: 3, 5, 7 (not an address)',
    'সময় ১০:৩০ এ পৌঁছাও (not an address)',
    // Brackets and maths
    '৩ < ৫ এবং ৯ > ৭',
    'a<b and c>d',
    '<b>bold</b> and <i>italic</i>',
    '<!-- hidden --> text',
    '<script>alert(1)</script>',
    '<img/src=x onerror=alert(1)>',
    '<svg/onload=alert(1)>',
    'x &lt; y',
    // Nothing to read
    '',
    '   ',
    '\u200b\u200c\u200d\u2060\ufeff',
    '\u09cd\u09be',
    '\u3164\uffa0\u2800',
    '\u0000\u0007\u001f',
    // Right to left and bidi controls
    'مرحبا بالعالم',
    '\u202eevil\u202c text',
    '\u2066isolated\u2069 text',
    'Hello \u200fworld\u200e',
    'שלום עולם',
    // Digits and Bangla
    '১২৩ + ৪৫৬ = ৫৭৯',
    'প্রশ্ন ১: ২৫৩ + ৫২৫ = কত?',
    'র\u200d্যাব এবং ক্ষ জ্ঞ ত্র',
    'স্লাইড ৩',
    // White space
    'ক\tখ\nগ\r\nঘ\u00a0ঙ',
    '  leading and trailing  ',
    // Surrogates and emoji
    '😀 and 👨\u200d👩\u200d👧',
    'lone \ud800 surrogate',
    // Long
    'শব্দ '.repeat(150),
    'x'.repeat(900),
    '😀'.repeat(300),
    'ক্ষ'.repeat(120),
    // Long, and the cut falls right after a word that ends in a colon: "Data:…" would be an address (conv-4)
    `${'word '.repeat(37)}Data: 123456789 more words`,
    `${'word '.repeat(38)}Tel: 0123456789 more words`,
    `${'word '.repeat(37)}File: Data: 123456789 more words`,
    `${'শব্দ '.repeat(36)}ms-excel: ${'1234567890'.repeat(3)} more words`,
    `${'word '.repeat(37)}Data:123456789 more words`,
];

describe('texts as the converter makes them plain (O-16)', () => {
    const cases = TEXT_INPUTS.map((input) => ({ input, output: cleanText(input, SCENE_LIMITS.labelChars).text }));

    it('are the committed table of {input, output}: what the server accepts as a label or an alt, or "" for nothing', async () => {
        await committed('text-cases.json', jsonOf(cases));
    });

    it('leave a text of at most 200 characters, none of them a bracket, and the table covers every kind', () => {
        for (const { output } of cases) {
            expect([...output].length).toBeLessThanOrEqual(SCENE_LIMITS.labelChars);
            expect(output).not.toMatch(/[<>]/);
            expect(output).not.toMatch(/[a-z][a-z0-9+.-]*:\/\//i);
            expect(cleanText(output, SCENE_LIMITS.labelChars).text).toBe(output);
        }

        expect(cases.filter(({ output }) => output === '').length).toBeGreaterThanOrEqual(8);
        expect(cases.filter(({ input, output }) => input !== output).length).toBeGreaterThan(30);
        expect(cases.some(({ output }) => output.includes('\uff1c'))).toBe(true);
        expect(cases.some(({ input }) => /[\u202a-\u202e\u2066-\u2069]/.test(input))).toBe(true);
    });
});
