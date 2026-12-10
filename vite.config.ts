import tailwindcss from '@tailwindcss/vite';
import vue from '@vitejs/plugin-vue';
import laravel from 'laravel-vite-plugin';
import { defineConfig } from 'vite';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.ts'],
            refresh: true,
        }),
        vue({
            template: {
                transformAssetUrls: {
                    base: null,
                    includeAbsolute: false,
                },
            },
        }),
        tailwindcss(),
    ],
    resolve: {
        alias: {
            '@': '/resources/js',
        },
    },
    server: {
        // In Docker the dev server must listen on all interfaces; the browser still uses localhost.
        ...(process.env.VITE_DEV_SERVER_IN_DOCKER
            ? { host: '0.0.0.0', port: 5173, strictPort: true, hmr: { host: 'localhost' } }
            : {}),
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
