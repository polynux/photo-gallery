import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/css/gallery.css',
                'resources/css/filament/admin/theme.css',
                'resources/js/app.js',
                'resources/js/gallery.js',
                'resources/js/gallery-access.js',
                'resources/js/univers-layout.js',
            ],
            refresh: true,
        }),
        tailwindcss(),
    ],
});
