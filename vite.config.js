import vue from '@vitejs/plugin-vue';
import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import tailwindcss from '@tailwindcss/vite';

export default defineConfig({
    plugins: [
        laravel({
            input: [
                'resources/css/app.css',
                'resources/js/app.js',
                'resources/js/workspace.js',
                'resources/js/panel-navigation.js',
                'resources/css/filament/admin/theme.css',
            ],
            refresh: true,
        }),
        vue(),
        tailwindcss(),
    ],
});
