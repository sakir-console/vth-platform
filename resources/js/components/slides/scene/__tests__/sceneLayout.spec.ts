import { describe, expect, it } from 'vitest';

/*
 * jsdom does no layout, so the stage's size is checked where it is decided: in scene.css. These tests read the
 * stylesheet, evaluate the `width` the stage gets for some real viewports and compare it with the room the page
 * leaves (the sticky header, the fixed tab bar of a phone, the tools under the stage).
 */
// Vitest hands CSS imports (`?raw` too) back empty, and the app's TypeScript has no Node types by design: the file is
// read with Node's own loader, from the project root that Vitest runs in.
const nodeFs = 'node:fs';
const { readFileSync } = (await import(/* @vite-ignore */ nodeFs)) as {
    readFileSync: (path: string, encoding: 'utf8') => string;
};
const root = (globalThis as unknown as { process: { cwd: () => string } }).process.cwd();
const css = readFileSync(`${root}/resources/js/components/slides/scene/scene.css`, 'utf8');
if (css.length < 500) {
    throw new Error('scene.css was not read');
}

const REM = 16;
/** What the panel keeps for itself (panel.css, side.css): the sticky header, the phone tab bar, the tools row. */
const HEADER = 60;
const TAB_BAR = 68;
const TOOLS = 64;
const SCENE = { w: 1280, h: 720 };

function lengthOf(name: string, from: string): number {
    const match = new RegExp(`${name}:\\s*([\\d.]+)rem`).exec(from);

    if (match === null) {
        throw new Error(`${name} is not declared in ${from.slice(0, 40)}`);
    }

    return Number(match[1]) * REM;
}

/** The declarations of the rule that follows `anchor`, up to its closing brace. */
function blockAfter(anchor: string | RegExp): string {
    const match = typeof anchor === 'string' ? css.indexOf(anchor) : css.search(anchor);

    if (match < 0) {
        throw new Error(`no rule for ${String(anchor)}`);
    }

    const open = css.indexOf('{', match);
    const close = css.indexOf('}', open);

    return css.slice(open + 1, close);
}

/** Evaluates a `width: ...;` value of the stylesheet for a viewport: min/max/calc, vh/dvh/rem, 100% and the vars. */
function evaluate(value: string, view: { w: number; h: number }, container: number, vars: Record<string, number>) {
    const expression = value
        .replace(/var\((--[a-z-]+)\)/g, (_all, name: string) => {
            if (!(name in vars)) {
                throw new Error(`unknown variable ${name}`);
            }

            return String(vars[name]);
        })
        .replace(/([\d.]+)dvh/g, (_all, n: string) => `(${n}*${view.h}/100)`)
        .replace(/([\d.]+)vh/g, (_all, n: string) => `(${n}*${view.h}/100)`)
        .replace(/([\d.]+)rem/g, (_all, n: string) => `(${n}*${REM})`)
        .replace(/100%/g, String(container))
        .replace(/calc\(/g, '(')
        .replace(/\bmin\(/g, 'Math.min(')
        .replace(/\bmax\(/g, 'Math.max(');

    return Function(`"use strict"; return (${expression});`)() as number;
}

function declared(property: string, block: string): string {
    const match = new RegExp(`${property}:\\s*([^;]+);`).exec(block);

    if (match === null) {
        throw new Error(`no ${property} in ${block.slice(0, 60)}`);
    }

    return match[1]!.replace(/\s+/g, ' ').trim();
}

const stageWidth = declared('width', blockAfter(/@supports \(height: 100dvh\) \{\s*\.scene__stage/));
const phoneChrome = lengthOf('--scene-chrome', blockAfter('@media (max-width: 640px)'));
const wideChrome = lengthOf('--scene-chrome', blockAfter('.scene {'));
const minHeight = lengthOf('--scene-min-h', blockAfter('.scene {'));

/** The stage's height for a viewport, as the stylesheet sizes it (the page is `view.w` wide, with 32 px gutters). */
function stageHeight(view: { w: number; h: number }, phone: boolean): number {
    const width = evaluate(stageWidth, view, view.w - 32 - 34, {
        '--scene-chrome': phone ? phoneChrome : wideChrome,
        '--scene-min-h': minHeight,
        '--scene-w': SCENE.w,
        '--scene-h': SCENE.h,
    });

    return (width * SCENE.h) / SCENE.w;
}

describe('the stage fits the room the page leaves', () => {
    it('keeps the 70vh cap where there is room, as before', () => {
        // a computer: 70 % of the window, not a pixel more
        expect(stageHeight({ w: 1280, h: 720 }, false)).toBeCloseTo(0.7 * 720, 5);
        expect(stageHeight({ w: 1920, h: 1080 }, false)).toBeCloseTo(0.7 * 1080, 5);
    });

    it.each([
        ['a phone on its side', { w: 640, h: 360 }, true],
        ['a small phone on its side', { w: 568, h: 320 }, true],
        ['a big phone on its side, wider than the tab bar layout', { w: 844, h: 390 }, false],
        ['a tablet on its side', { w: 1024, h: 768 }, false],
        ['a laptop with a small window', { w: 1000, h: 500 }, false],
    ])('is no taller than the band between the header, the tab bar and the tools on %s', (_name, view, phone) => {
        const band = view.h - HEADER - (phone ? TAB_BAR : 0) - TOOLS;

        expect(stageHeight(view, phone)).toBeLessThanOrEqual(band + 0.01);
        expect(stageHeight(view, phone)).toBeLessThanOrEqual(0.7 * view.h + 0.01);
    });

    it('is never taller than the old 70vh stage was: it only ever gets smaller on a short window', () => {
        for (const view of [
            { w: 640, h: 360 },
            { w: 568, h: 320 },
            { w: 844, h: 390 },
        ]) {
            expect(stageHeight(view, view.w <= 640)).toBeLessThanOrEqual(0.7 * view.h + 0.01);
        }
    });

    it('never shrinks below the least height, so a very short window scrolls instead', () => {
        expect(stageHeight({ w: 568, h: 200 }, true)).toBeCloseTo(minHeight, 5);
        expect(stageHeight({ w: 800, h: 150 }, false)).toBeCloseTo(minHeight, 5);
    });

    it('is as wide as the page allows on a phone held upright, where the width is what limits it', () => {
        const view = { w: 360, h: 800 };
        const width = (stageHeight(view, true) * SCENE.w) / SCENE.h;

        expect(width).toBeCloseTo(view.w - 32 - 34, 5);
    });

    it('keeps a plain 70vh rule for browsers without dvh', () => {
        expect(css).toMatch(
            /\.scene__stage \{[^}]*width: min\(100%, calc\(70vh \* var\(--scene-w\) \/ var\(--scene-h\)\)\);/,
        );
    });

    it('keeps more room for the phone layout than for the wide one: the tab bar', () => {
        expect(phoneChrome).toBeGreaterThan(wideChrome);
    });
});

describe('full screen', () => {
    const fullWidth = declared('width', blockAfter(/@supports \(height: 100dvh\) \{\s*\.scene--full \.scene__stage/));
    const toolsHeight = (view: { w: number }) =>
        lengthOf(
            '--scene-tools',
            view.w <= 600 ? blockAfter('@media (max-width: 600px)') : blockAfter('.scene--full {'),
        );

    it.each([
        ['a phone on its side', { w: 640, h: 360 }],
        ['a small phone on its side', { w: 568, h: 320 }],
        ['a computer', { w: 1280, h: 720 }],
    ])('puts the stage and the tools on the screen together on %s', (_name, view) => {
        const tools = toolsHeight(view);
        const width = evaluate(fullWidth, view, view.w - 16, {
            '--scene-tools': tools,
            '--scene-w': SCENE.w,
            '--scene-h': SCENE.h,
        });
        const height = (width * SCENE.h) / SCENE.w;

        expect(height + tools).toBeLessThanOrEqual(view.h + 0.01);
    });
});

describe('the look of the stage', () => {
    it('widens no button over its neighbours: a tap beside a small button is handed on by the stage instead', () => {
        expect(css).not.toMatch(/\.scene__hotspot::(before|after)/);
    });

    it('lets a tap beside a small answer through the whole-slide button to the stage (it takes no pointer events)', () => {
        const block = blockAfter('.scene__hotspot--background {');

        expect(block).toMatch(/pointer-events:\s*none/);
        // ... and only that: it stays a button in the document, so the keyboard still reaches it
        expect(block).not.toMatch(/display:\s*none|visibility:\s*hidden/);
        expect(css).not.toMatch(/\.scene__hotspot--background[^{]*\{[^}]*(?:display|visibility|width|height):/);
    });

    it('tints a button on hover only where a pointer can hover, and never the whole-slide one', () => {
        const hover = /@media \(hover: hover\) \{\s*\.scene__hotspot:not\(\.scene__hotspot--background\):hover \{/;

        expect(css).toMatch(hover);
        // no hover tint outside that media query
        expect(css.replace(hover, '')).not.toMatch(/\.scene__hotspot[^{,]*:hover/);
        expect(css).toMatch(/\.scene__hotspot:not\(\.scene__hotspot--background\):active \{/);
        expect(css).not.toMatch(/\.scene__hotspot:active/);
    });

    it('keeps the focus ring on every button, the background one too', () => {
        expect(css).toMatch(/\.scene__hotspot:focus-visible \{[^}]*outline: 3px solid #fff/);
        expect(css).not.toMatch(/:not\(\.scene__hotspot--background\):focus-visible/);
    });

    it('shows a mouse that a click anywhere advances, on the stage of a slide that has the background button', () => {
        expect(blockAfter('.scene__stage--through {')).toMatch(/cursor:\s*pointer/);
    });

    it('draws the placeholder over the whole stage without moving anything, and lets every tap through', () => {
        const block = blockAfter('.scene__loading {');

        expect(block).toMatch(/position:\s*absolute/);
        expect(block).toMatch(/inset:\s*0/);
        expect(block).toMatch(/pointer-events:\s*none/);
        expect(block).toMatch(/background:\s*var\(--bg-muted\)/);
    });

    it('holds the placeholder still for a child who asked for reduced motion', () => {
        expect(blockAfter('.scene__loading-bar {')).toMatch(/animation:\s*scene-loading-pulse/);
        expect(css).toMatch(
            /@media \(prefers-reduced-motion: reduce\) \{\s*\.scene__loading-bar \{\s*animation: none;/,
        );
    });

    it('draws the lost-picture note over the whole stage, above every tap area, and takes the taps itself (P3-4)', () => {
        const block = blockAfter('.scene__failed {');

        expect(block).toMatch(/position:\s*absolute/);
        expect(block).toMatch(/inset:\s*0/);
        expect(block).toMatch(/background:\s*var\(--bg-muted\)/);
        // not like the placeholder: a finger must reach "Try again" and nothing under the note
        expect(block).not.toMatch(/pointer-events:\s*none/);
        // the tap areas are stacked 1 to 24 inside the stage (SCENE_LIMITS.hotspotsPerSlide); the note is above all of them
        expect(Number(/z-index:\s*(\d+)/.exec(block)?.[1])).toBeGreaterThan(24);
        // ... and the stacking stays inside the stage, never above the page's own bars
        expect(blockAfter('.scene__stage {')).toMatch(/isolation:\s*isolate/);
    });

    it('lets a finger fall through the end card and the page’s bars for a moment after the game, and hides nothing', () => {
        const block = blockAfter('.slide-end-hold {');

        expect(block).toMatch(/pointer-events:\s*none/);
        // a hit test only: the buttons stay in the document and in the accessibility tree, and keep their look
        expect(block).not.toMatch(/display:|visibility:|opacity:|filter:/);
    });

    it('draws the focus rings of the tools in white on the black full screen, not in the theme’s purple', () => {
        const block = blockAfter(
            /\.scene--full \.slide-button:focus-visible,\s*\.scene--full \.scene__stage:focus-visible \{/,
        );

        expect(block).toMatch(/outline:\s*3px solid #fff/);
        expect(block).not.toMatch(/link-text/);
    });

    it('keeps the full-screen background black, which the white ring is measured against', () => {
        expect(blockAfter('.scene--full {')).toMatch(/background:\s*#000/);
    });

    it('shows the native highlight colour of the focus ring in forced-colors mode too', () => {
        expect(css).toMatch(/forced-colors: active\) \{\s*\.scene--full \.slide-button:focus-visible/);
    });
});
