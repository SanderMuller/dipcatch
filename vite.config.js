import {
    defineConfig
} from 'vite';
import laravel from 'laravel-vite-plugin';
import {
    bunny
} from 'laravel-vite-plugin/fonts';
import tailwindcss from "@tailwindcss/vite";

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/passkeys.js', 'resources/css/filament/app/theme.css'],
            refresh: true,
            // Downloaded at build time and served by the app, so no page waits
            // for another host's stylesheet. Every page needs the Latin files,
            // so only those are preloaded.
            fonts: [
                bunny('Geist', {
                    weights: [400, 500, 600],
                }),
                bunny('Geist', {
                    alias: 'geist-extended',
                    weights: [400, 500, 600],
                    subsets: ['latin-ext', 'cyrillic', 'cyrillic-ext', 'vietnamese'],
                    preload: false,
                }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        cors: true,
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
