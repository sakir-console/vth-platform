import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { readFileSync } from 'node:fs';
import { fileURLToPath, URL } from 'node:url';
import { defineConfig, type Plugin } from 'vite';

/** Vite's own file: the licence text of every package bundled into the build, written at each build. */
const LICENSES = 'third-party-licenses.md';
/** What those licence texts do not carry: code bundled inside another package's build, and NOTICE files. */
const NOTICES = 'third-party-notices.md';

function packageFile(path: string): string {
    return readFileSync(fileURLToPath(new URL(`./node_modules/${path}`, import.meta.url)), 'utf8').trim();
}

/**
 * Writes third-party-notices.md next to the build (O-10): the PowerPoint renderer bundles mtx-decompressor
 * (MPL-2.0) inside its own build, so Vite's licence file names only the renderer; the renderer's notices say
 * where the MPL-covered source is, and ECharts (Apache-2.0) has a NOTICE file that must travel with it.
 */
function thirdPartyNotices(): Plugin {
    return {
        name: 'vth:third-party-notices',
        apply: 'build',
        generateBundle(_options, bundle) {
            const modules = Object.values(bundle).flatMap((file) => (file.type === 'chunk' ? file.moduleIds : []));
            const bundles = (name: string) =>
                modules.some((id) => id.replace(/\\/g, '/').includes(`/node_modules/${name}/`));
            const sections = [
                '# Third-party notices',
                `The licence texts of every package bundled into this build are in ${LICENSES}, next to this file. ` +
                    'This file adds the notices those texts do not carry.',
            ];

            if (bundles('@aiden0z/pptx-renderer')) {
                const version = (JSON.parse(packageFile('@aiden0z/pptx-renderer/package.json')) as { version: string })
                    .version;
                sections.push(
                    `## @aiden0z/pptx-renderer ${version}: its third-party notices`,
                    packageFile('@aiden0z/pptx-renderer/THIRD_PARTY_NOTICES.md').replace(/^# .*\n+/, ''),
                    '### licenses/mtx-decompressor-MPL-2.0.txt',
                    packageFile('@aiden0z/pptx-renderer/licenses/mtx-decompressor-MPL-2.0.txt'),
                    '### licenses/ECMA-text-copyright-notice.txt',
                    packageFile('@aiden0z/pptx-renderer/licenses/ECMA-text-copyright-notice.txt'),
                );
            }

            if (bundles('echarts')) {
                const version = (JSON.parse(packageFile('echarts/package.json')) as { version: string }).version;
                sections.push(
                    `## echarts ${version}: NOTICE`,
                    packageFile('echarts/NOTICE'),
                    '### licenses/LICENSE-d3',
                    packageFile('echarts/licenses/LICENSE-d3'),
                );
            }

            if (bundles('jszip')) {
                // The browser build of JSZip carries pako inside it; its header (dropped by minification) says so.
                const header = /^\/\*!([\s\S]*?)\*\//.exec(packageFile('jszip/dist/jszip.min.js'))?.[1]?.trim() ?? '';
                sections.push(
                    '## jszip: the header of its browser build',
                    header,
                    '### pako: LICENSE',
                    packageFile('pako/LICENSE'),
                );
            }

            this.emitFile({ type: 'asset', fileName: NOTICES, source: `${sections.join('\n\n')}\n` });
        },
    };
}

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.ts'],
            refresh: true,
        }),
        vue({
            template: {
                // Keep asset URLs in templates as written so Laravel's
                // public paths are not rewritten by the Vue compiler.
                transformAssetUrls: { base: null, includeAbsolute: false },
            },
        }),
        thirdPartyNotices(),
    ],
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
            '@css': fileURLToPath(new URL('./resources/css', import.meta.url)),
        },
    },
    build: {
        // Third-party licences and notices ship with the build (O-10: the .pptx importer sends the Executable
        // Form of MPL-2.0 and Apache-2.0 code to every author who opens it).
        license: { fileName: LICENSES },
        rolldownOptions: {
            output: {
                // Minification drops the packages' own licence comments: every chunk with third-party code
                // says where they are (the chunks live in build/assets/).
                postBanner: (chunk) =>
                    chunk.moduleIds.some((id) => /[\\/]node_modules[\\/]/.test(id))
                        ? `/*! Third-party software: licences in ../${LICENSES}, notices in ../${NOTICES} */`
                        : '',
            },
        },
    },
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
