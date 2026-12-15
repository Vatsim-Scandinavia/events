import { fileURLToPath, URL } from 'node:url';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { fontsource } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';
import react from '@vitejs/plugin-react';
import inertia from '@inertiajs/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.tsx'],
            refresh: true,
            // Read from node_modules, so a build never depends on a font CDN being reachable.
            fonts: [
                fontsource('Roboto', {
                    weights: [400, 500, 600],
                }),
                // For ICAO codes, callsigns and times, so they look the same on every system.
                fontsource('Roboto Mono', {
                    weights: [400, 500],
                }),
            ],
        }),
        tailwindcss(),
        react(),
        inertia(),
    ],
    resolve: {
        alias: {
            '@': fileURLToPath(new URL('./resources/js', import.meta.url)),
        },
    },
    server: {
        // Inertia's dev SSR links CSS through Vite's own URL, which would be localhost.
        // Pinning the host keeps it on the 127.0.0.1 origin the CSP and APP_URL use.
        host: '127.0.0.1',
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
