import vue from '@vitejs/plugin-vue';
import { fileURLToPath, URL } from 'node:url';
import { defineConfig } from 'vitest/config';

// Deliberately separate from vite.config.ts: the Laravel plugin writes
// public/hot when a Vite server starts, which tests must not do.
export default defineConfig({
    plugins: [vue()],
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
            '@css': fileURLToPath(new URL('./resources/css', import.meta.url)),
        },
    },
    test: {
        environment: 'jsdom',
        include: ['resources/js/**/*.spec.ts'],
        setupFiles: ['resources/js/test-utils/setup.ts'],
        restoreMocks: true,
        unstubGlobals: true,
    },
});
