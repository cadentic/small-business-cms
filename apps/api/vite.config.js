import { defineConfig } from 'vite';
import laravel from 'laravel-vite-plugin';
import vue from '@vitejs/plugin-vue2';
import react from '@vitejs/plugin-react';
import { fileURLToPath, URL } from 'node:url';

export default defineConfig({
    plugins: [
        laravel({
            input: ['resources/js/app.js'],
            refresh: true,
        }),
        // Plain paths such as "assets/images/x.jpg" stay as URLs to files in public/, as with Laravel Mix.
        vue({ template: { transformAssetUrlsOptions: { includeAbsolute: false } } }),
        // The React registration forms use JSX inside plain .js files.
        react({ include: /resources\/js\/.*\.(js|jsx)$/ }),
    ],
    esbuild: {
        loader: 'jsx',
        include: /resources\/js\/.*\.jsx?$/,
        exclude: [],
    },
    optimizeDeps: {
        esbuildOptions: {
            loader: { '.js': 'jsx' },
        },
    },
    resolve: {
        // Laravel Mix let imports leave out the .vue extension.
        extensions: ['.mjs', '.js', '.jsx', '.json', '.vue'],
        alias: {
            vue: 'vue/dist/vue.esm.js',
            // Admin theme files import their own folder as "@".
            '@': fileURLToPath(new URL('./resources/js/components/admin/themes/v1', import.meta.url)),
        },
    },
    css: {
        preprocessorOptions: {
            scss: { api: 'modern-compiler', quietDeps: true, silenceDeprecations: ['import', 'global-builtin', 'legacy-js-api'] },
        },
    },
    build: {
        chunkSizeWarningLimit: 4000,
    },
});
