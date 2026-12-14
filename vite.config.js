import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import react from '@vitejs/plugin-react';

export default defineConfig(({ command }) => ({
    server: {
        host: '127.0.0.1',
        cors: true,
    },
    build: {
        sourcemap: false,
    },
    esbuild: {
        drop: command === 'build' ? ['console', 'debugger'] : [],
    },
    plugins: [
        laravel({
            input: 'resources/js/app.tsx',
            refresh: true,
        }),
        react(),
    ],
}));
