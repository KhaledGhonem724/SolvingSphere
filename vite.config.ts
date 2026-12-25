import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import laravel from 'laravel-vite-plugin';
import { resolve } from 'node:path';
import { defineConfig } from 'vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            refresh: false,
        }),
        react(),
        tailwindcss(),
    ],
    build: {
        rollupOptions: {
            output: {
                // Code shared by a page and a part it loads later would be put in the page's own file. The page
                // then has no entry in the manifest, and Laravel cannot open it.
                manualChunks: (id) => (id.endsWith('/js/kids/engine.ts') ? 'kids-engine' : undefined),
            },
        },
    },
    esbuild: {
        jsx: 'automatic',
    },
    resolve: {
        alias: {
            'ziggy-js': resolve(__dirname, 'vendor/tightenco/ziggy'),
        },
    },
    server: {
        hmr: false,
        watch: {
            ignored: ['node_modules/**'],
        },
    },
});