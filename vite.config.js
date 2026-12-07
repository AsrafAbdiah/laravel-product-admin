import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import { local } from 'laravel-vite-plugin/fonts';
import tailwindcss from '@tailwindcss/vite';

const font = (file, weight, style = 'normal') => ({ src: `resources/fonts/${file}.woff2`, weight, style });

export default defineConfig({
    plugins: [
        laravel({
            // hero.js only loads on the public home page (GSAP isn't needed anywhere else).
            input: ['resources/css/app.css', 'resources/js/app.js', 'resources/js/hero.js'],
            refresh: true,
            // Our own copies (resources/fonts) rather than a font service: its CSS listed every
            // weight twice, as woff2 and woff, and browsers downloaded both. Which page loads
            // which font is set in resources/views/partials/head.blade.php.
            fonts: [
                // Body and UI text. The bold weight is only in the logo, so it can arrive later.
                local('Plus Jakarta Sans', {
                    variants: [400, 500, 600, 700].map((weight) => font(`plus-jakarta-sans-${weight}-normal`, weight)),
                    preload: [400, 500, 600].map((weight) => ({ weight, style: 'normal' })),
                    optimizedFallbacks: false,
                }),
                // Editorial display headlines.
                local('Instrument Serif', {
                    variants: [font('instrument-serif-400-normal', 400), font('instrument-serif-400-italic', 400, 'italic')],
                    preload: [{ weight: 400, style: 'normal' }],
                    optimizedFallbacks: false,
                }),
                // Index labels and small metadata: never worth holding up a page for.
                local('JetBrains Mono', {
                    variants: [font('jetbrains-mono-400-normal', 400), font('jetbrains-mono-500-normal', 500)],
                    preload: false,
                    optimizedFallbacks: false,
                }),
            ],
        }),
        tailwindcss(),
    ],
    server: {
        watch: {
            ignored: ['**/storage/framework/views/**'],
        },
    },
});
