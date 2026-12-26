import { describe, expect, it } from 'vitest';

/**
 * Bundle isolation by source scan (D-197, §10.9 (1)): only `components/slides/lottie.ts` may import
 * `lottie-web`, and only its light build through a dynamic import; only
 * `components/authoring/slides/pdfDeck.ts` may import `pdfjs-dist`, never its viewer layers or sandbox;
 * `loadAnimation` is called only by `LottieView.vue`, with the SVG renderer and never a path; no element
 * carries the class or attribute that lottie-web's own start-up scan would load by itself; and learner code
 * never reaches the Studio. Only `components/authoring/slides/pptxDeck.ts` may import
 * `@aiden0z/pptx-renderer` and `html-to-image`, and only through `import()` (O-10); no file names
 * the renderer's own dependencies (echarts, zrender, jszip, mtx-decompressor), and `pptxDeck.ts` itself
 * is reached only through `import()` (or `import type`). Tests are excluded, since they name the
 * patterns they look for.
 */
const FILES = import.meta.glob<string>('/resources/js/**/*.{vue,ts}', {
    eager: true,
    query: '?raw',
    import: 'default',
});

/** Paths relative to resources/js, e.g. `components/slides/lottie.ts`. */
const SOURCES: [path: string, source: string][] = Object.entries(FILES)
    .map(([path, source]): [string, string] => [path.replace(/^\/resources\/js\//, ''), source])
    .filter(([path]) => !path.includes('__tests__/') && !path.endsWith('.spec.ts'));

const LOTTIE_LOADER = 'components/slides/lottie.ts';
const PDF_LOADER = 'components/authoring/slides/pdfDeck.ts';
const LOTTIE_VIEW = 'components/slides/LottieView.vue';
const PPTX_LOADER = 'components/authoring/slides/pptxDeck.ts';
const PPTX_PACKAGES = ['@aiden0z/pptx-renderer', 'html-to-image'];
const PPTX_DEPENDENCIES = ['echarts', 'zrender', 'jszip', 'mtx-decompressor'];

/** Whether a specifier names a package or one of its files. */
function names(specifier: string, pkg: string): boolean {
    return specifier === pkg || specifier.startsWith(`${pkg}/`);
}
const LEARNER_AREAS = ['pages/student/', 'pages/guardian/', 'components/learning/', 'components/slides/'];

interface Import {
    specifier: string;
    dynamic: boolean;
    /** `import type` / `export type`: erased from the build. */
    typeOnly: boolean;
}

/** Every module specifier of a source: static imports and re-exports, side-effect imports and `import()`. */
export function importsOf(source: string): Import[] {
    const found: Import[] = [];

    for (const match of source.matchAll(/\b(?:import|export)(\s+type\b)?[^'"`;()]*?\bfrom\s*['"]([^'"]+)['"]/g)) {
        found.push({ specifier: match[2]!, dynamic: false, typeOnly: match[1] !== undefined });
    }

    for (const match of source.matchAll(/(?:^|[\s;])import\s*['"]([^'"]+)['"]/g)) {
        found.push({ specifier: match[1]!, dynamic: false, typeOnly: false });
    }

    for (const match of source.matchAll(/\bimport\s*\(\s*['"`]([^'"`]+)['"`]\s*\)/g)) {
        found.push({ specifier: match[1]!, dynamic: true, typeOnly: false });
    }

    for (const match of source.matchAll(/\brequire\s*\(\s*['"`]([^'"`]+)['"`]\s*\)/g)) {
        found.push({ specifier: match[1]!, dynamic: false, typeOnly: false });
    }

    return found;
}

/** The argument text of every `.loadAnimation(...)` call, matched by brackets. */
export function loadAnimationCalls(source: string): string[] {
    const calls: string[] = [];

    for (const match of source.matchAll(/\.\s*loadAnimation\s*\(/g)) {
        let depth = 1;
        let end = match.index + match[0].length;

        while (end < source.length && depth > 0) {
            depth += source[end] === '(' ? 1 : source[end] === ')' ? -1 : 0;
            end += 1;
        }

        calls.push(source.slice(match.index + match[0].length, end - 1));
    }

    return calls;
}

/** Class tokens a file can put on an element: `class` attributes, `:class` strings and `classList` calls. */
export function classTokensOf(source: string): string[] {
    const tokens: string[] = [];
    const strings = (text: string) => [...text.matchAll(/(['"`])((?:(?!\1).)*)\1/g)].map((match) => match[2]!);

    for (const match of source.matchAll(/(?:^|[\s<])class\s*=\s*"([^"]*)"/g)) {
        tokens.push(...match[1]!.split(/\s+/));
    }

    for (const match of source.matchAll(/(?::class|v-bind:class)\s*=\s*"([^"]*)"/g)) {
        strings(match[1]!).forEach((text) => tokens.push(...text.split(/\s+/)));
        // Object syntax names classes by key: { lottie: flag }.
        for (const key of match[1]!.matchAll(/[{,]\s*['"]?([\w-]+)['"]?\s*:/g)) {
            tokens.push(key[1]!);
        }
    }

    for (const match of source.matchAll(/\bclassList\s*\.\s*\w+\s*\(([^)]*)\)/g)) {
        strings(match[1]!).forEach((text) => tokens.push(...text.split(/\s+/)));
    }

    for (const match of source.matchAll(/\bclassName\s*=\s*([^;\n]+)/g)) {
        strings(match[1]!).forEach((text) => tokens.push(...text.split(/\s+/)));
    }

    return tokens.filter((token) => token !== '');
}

/** The path (under resources/js, no extension) an import in `file` names, or null for a package. */
export function resolveSpecifier(file: string, specifier: string): string | null {
    if (specifier.startsWith('@/')) {
        return specifier.slice(2);
    }

    if (!specifier.startsWith('.')) {
        return null;
    }

    const parts = file.split('/').slice(0, -1);

    for (const part of specifier.split('/')) {
        if (part === '..') {
            parts.pop();
        } else if (part !== '.') {
            parts.push(part);
        }
    }

    return parts.join('/');
}

/** Whether an import of `file` reaches the Studio's authoring components. */
export function reachesAuthoring(file: string, specifier: string): boolean {
    return resolveSpecifier(file, specifier)?.startsWith('components/authoring') ?? false;
}

/** The scene converter (O-16): about 3 000 lines that load only when an author chooses a PowerPoint file. */
const SCENE_CONVERTER = 'components/authoring/slides/scene/';

/** Whether an import of `file` names a module of the scene converter from outside it. */
export function reachesSceneConverter(file: string, specifier: string): boolean {
    const target = resolveSpecifier(file, specifier);

    return !file.startsWith(SCENE_CONVERTER) && target !== null && `${target}/`.startsWith(SCENE_CONVERTER);
}

const LAUNCH_ATTRIBUTES = /\b(?:data-animation-path|data-bm-path|bm-path)\b/;
const BANNED_CLASSES = ['lottie', 'bodymovin'];

describe('package isolation (§10.9)', () => {
    it('scans the application sources, including both loaders', () => {
        const paths = SOURCES.map(([path]) => path);

        expect(paths).toContain(LOTTIE_LOADER);
        expect(paths).toContain(LOTTIE_VIEW);
        expect(paths).toContain(PPTX_LOADER);
        expect(paths.length).toBeGreaterThan(100);
    });

    it('imports lottie-web only in lottie.ts, only its light build and only dynamically', () => {
        const importers = SOURCES.filter(([, source]) =>
            importsOf(source).some((entry) => entry.specifier.startsWith('lottie-web')),
        ).map(([path]) => path);

        expect(importers).toEqual([LOTTIE_LOADER]);

        const loader = importsOf(SOURCES.find(([path]) => path === LOTTIE_LOADER)![1]).filter((entry) =>
            entry.specifier.startsWith('lottie-web'),
        );
        expect(loader).toEqual([{ specifier: 'lottie-web/build/player/lottie_light', dynamic: true, typeOnly: false }]);
    });

    it('imports pdfjs-dist only in pdfDeck.ts, dynamically apart from types and its worker URL, never its viewer layers or sandbox', () => {
        const importers = SOURCES.filter(([, source]) =>
            importsOf(source).some((entry) => entry.specifier.startsWith('pdfjs-dist')),
        );

        expect(importers.map(([path]) => path).filter((path) => path !== PDF_LOADER)).toEqual([]);

        for (const [, source] of importers) {
            for (const entry of importsOf(source).filter((item) => item.specifier.startsWith('pdfjs-dist'))) {
                expect(
                    entry.dynamic || entry.typeOnly || entry.specifier === 'pdfjs-dist/build/pdf.worker.min.mjs?url',
                    entry.specifier,
                ).toBe(true);
            }
        }

        const viewers = SOURCES.flatMap(([path, source]) =>
            importsOf(source)
                .filter(({ specifier }) => specifier.startsWith('pdfjs-dist/web/') || specifier.includes('pdf.sandbox'))
                .map(({ specifier }) => `${path}: ${specifier}`),
        );
        expect(viewers).toEqual([]);
    });

    it('imports the PowerPoint renderer and html-to-image only in pptxDeck.ts, and only dynamically', () => {
        const importers = SOURCES.filter(([, source]) =>
            importsOf(source).some((entry) => PPTX_PACKAGES.some((pkg) => names(entry.specifier, pkg))),
        ).map(([path]) => path);

        expect(importers).toEqual([PPTX_LOADER]);

        const loader = importsOf(SOURCES.find(([path]) => path === PPTX_LOADER)![1]).filter((entry) =>
            PPTX_PACKAGES.some((pkg) => names(entry.specifier, pkg)),
        );
        expect(loader).toEqual([
            { specifier: '@aiden0z/pptx-renderer', dynamic: true, typeOnly: false },
            { specifier: 'html-to-image', dynamic: true, typeOnly: false },
        ]);

        const dependencies = SOURCES.flatMap(([path, source]) =>
            importsOf(source)
                .filter(({ specifier }) => PPTX_DEPENDENCIES.some((pkg) => names(specifier, pkg)))
                .map(({ specifier }) => `${path}: ${specifier}`),
        );
        expect(dependencies).toEqual([]);
    });

    it('reaches pptxDeck.ts only through import() or import type', () => {
        const offenders = SOURCES.flatMap(([path, source]) =>
            importsOf(source)
                .filter((entry) => /(^|\/)pptxDeck(\.ts)?$/.test(entry.specifier) && !entry.dynamic && !entry.typeOnly)
                .map(({ specifier }) => `${path}: ${specifier}`),
        );

        expect(offenders).toEqual([]);
        // The positive control: the scanner does see the scene converter's loader (scene/deck.ts), a dynamic door.
        expect(
            SOURCES.filter(([, source]) =>
                importsOf(source).some((entry) => entry.specifier === '../pptxDeck' && entry.dynamic),
            ).map(([path]) => path),
        ).toContain('components/authoring/slides/scene/deck.ts');
    });

    it('reaches the scene converter from outside its folder only through import() or import type', () => {
        const reaching = SOURCES.flatMap(([path, source]) =>
            importsOf(source)
                .filter(({ specifier }) => reachesSceneConverter(path, specifier))
                .map((entry) => ({ path, ...entry })),
        );
        const offenders = reaching.filter((entry) => !entry.dynamic && !entry.typeOnly);

        expect(offenders.map(({ path, specifier }) => `${path}: ${specifier}`)).toEqual([]);
        // The positive control: the scanner does see the Studio's doors to the converter and the uploader.
        expect(reaching.filter((entry) => entry.dynamic).length).toBeGreaterThan(0);
        expect(SOURCES.some(([path]) => path.startsWith(SCENE_CONVERTER))).toBe(true);
    });

    it('calls loadAnimation only in LottieView, with the svg renderer and never a path or assets path', () => {
        const callers = SOURCES.filter(([, source]) => loadAnimationCalls(source).length > 0).map(([path]) => path);

        expect(callers).toEqual([LOTTIE_VIEW]);

        for (const call of loadAnimationCalls(SOURCES.find(([path]) => path === LOTTIE_VIEW)![1])) {
            expect(call).toMatch(/\brenderer:\s*'svg'/);
            expect(call).toMatch(/\banimationData\b/);
            expect(call).not.toMatch(/\bpath\s*:/);
            expect(call).not.toMatch(/\bassetsPath\b/);
            expect(call).toMatch(/\bautoplay:\s*false\b/);
        }
    });

    it('never gives an element the class lottie or bodymovin, or a lottie-web path attribute', () => {
        const offenders = SOURCES.filter(
            ([, source]) =>
                classTokensOf(source).some((token) => BANNED_CLASSES.includes(token)) || LAUNCH_ATTRIBUTES.test(source),
        ).map(([path]) => path);

        expect(offenders).toEqual([]);
    });

    it('never imports the Studio from learner code', () => {
        const offenders = SOURCES.filter(([path]) => LEARNER_AREAS.some((area) => path.startsWith(area))).flatMap(
            ([path, source]) =>
                importsOf(source)
                    .filter(({ specifier }) => reachesAuthoring(path, specifier))
                    .map(({ specifier }) => `${path}: ${specifier}`),
        );

        expect(offenders).toEqual([]);
    });

    describe('the scanners themselves', () => {
        it('find static, side-effect, dynamic and type imports', () => {
            const source = [
                "import lottie from 'lottie-web';",
                "import type { AnimationItem } from 'lottie-web/build/player/lottie_light';",
                "export { x } from 'pdfjs-dist/web/pdf_viewer';",
                "import 'pdfjs-dist/build/pdf.sandbox.mjs';",
                "const pdf = await import('pdfjs-dist');",
            ].join('\n');

            expect(importsOf(source)).toEqual([
                { specifier: 'lottie-web', dynamic: false, typeOnly: false },
                { specifier: 'lottie-web/build/player/lottie_light', dynamic: false, typeOnly: true },
                { specifier: 'pdfjs-dist/web/pdf_viewer', dynamic: false, typeOnly: false },
                { specifier: 'pdfjs-dist/build/pdf.sandbox.mjs', dynamic: false, typeOnly: false },
                { specifier: 'pdfjs-dist', dynamic: true, typeOnly: false },
            ]);
        });

        it('find loadAnimation calls with their arguments', () => {
            const calls = loadAnimationCalls("player.loadAnimation({ path: '/a.json', renderer: f('x') }); a.load()");

            expect(calls).toEqual(["{ path: '/a.json', renderer: f('x') }"]);
        });

        it('find banned class tokens in templates, bindings and classList calls', () => {
            expect(classTokensOf('<div class="slide lottie"></div>')).toContain('lottie');
            expect(classTokensOf(`<div :class="['a', 'bodymovin']"></div>`)).toContain('bodymovin');
            expect(classTokensOf('<div :class="{ lottie: on }"></div>')).toContain('lottie');
            expect(classTokensOf("el.classList.add('lottie')")).toContain('lottie');
            expect(classTokensOf('<div class="slide-lottie"></div>')).not.toContain('lottie');
            expect(LAUNCH_ATTRIBUTES.test('<div data-bm-path="/a.json">')).toBe(true);
        });

        it("resolve the scene converter's doors, relative and by alias, and not its neighbours or itself", () => {
            const studio = 'components/authoring/slides/SceneDeckImporter.vue';

            expect(resolveSpecifier(studio, './scene/convert')).toBe('components/authoring/slides/scene/convert');
            expect(resolveSpecifier('components/authoring/slides/scene/deck.ts', '../pptxDeck')).toBe(
                'components/authoring/slides/pptxDeck',
            );
            expect(resolveSpecifier(studio, 'vue')).toBeNull();
            expect(reachesSceneConverter(studio, './scene/convert')).toBe(true);
            expect(reachesSceneConverter(studio, '@/components/authoring/slides/scene/upload')).toBe(true);
            expect(reachesSceneConverter('components/slides/SlidePlayer.vue', '@/components/slides/scene/types')).toBe(
                false,
            );
            expect(reachesSceneConverter(studio, './sceneSummary')).toBe(false);
            expect(reachesSceneConverter('components/authoring/slides/scene/convert.ts', './build')).toBe(false);
        });

        it('resolve relative imports into the Studio', () => {
            expect(reachesAuthoring('components/slides/X.vue', '../authoring/MediaPicker.vue')).toBe(true);
            expect(reachesAuthoring('pages/student/P.vue', '@/components/authoring/slides/pdfDeck')).toBe(true);
            expect(reachesAuthoring('components/slides/X.vue', './LottieView.vue')).toBe(false);
        });
    });
});
