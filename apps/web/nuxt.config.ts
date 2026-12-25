import vuetify, { transformAssetUrls } from 'vite-plugin-vuetify';

export default defineNuxtConfig({
    compatibilityDate: '2026-12-01',
    ssr: true,
    devtools: { enabled: false },

    runtimeConfig: {
        // Address of the Laravel app (apps/api). Set NUXT_LARAVEL_URL in production.
        laravelUrl: 'http://127.0.0.1:8000',
        public: {
            // Public address of the site, for canonical links, Open Graph, sitemap and llms.txt.
            // Set NUXT_PUBLIC_SITE_URL in production; site.json's url is used when this is empty.
            siteUrl: '',
            // Cloudflare Turnstile site key for the public forms (NUXT_PUBLIC_TURNSTILE_SITE_KEY).
            // Leave empty to use only the email code and the other spam checks.
            turnstileSiteKey: '',
        },
        // Set NUXT_TRUST_PROXY=true only when a load balancer in front of Nuxt sets X-Forwarded-For.
        trustProxy: false,
    },

    css: ['@mdi/font/css/materialdesignicons.css', 'vuetify/styles', '~/assets/site.css'],

    build: {
        transpile: ['vuetify'],
    },

    app: {
        head: {
            htmlAttrs: { lang: 'en' },
            meta: [{ name: 'viewport', content: 'width=device-width, initial-scale=1' }],
            link: [{ rel: 'icon', href: '/favicon.ico' }],
        },
    },

    modules: [
        (_options, nuxt) => {
            nuxt.hooks.hook('vite:extendConfig', (config) => {
                config.plugins ??= [];
                config.plugins.push(vuetify({ autoImport: true }));
            });
        },
    ],

    vite: {
        vue: {
            // Paths such as /assets/images/logo.png are files served by Laravel, not files to bundle.
            template: { transformAssetUrls: { includeAbsolute: false, tags: transformAssetUrls } },
        },
    },

    nitro: {
        // The front end never serves its own copy of the robots, sitemap or llms files.
        routeRules: {
            '/builder/**': { ssr: true, headers: { 'X-Robots-Tag': 'noindex' } },
            '/admin/**': { ssr: true, headers: { 'X-Robots-Tag': 'noindex' } },
            '/account': { ssr: true, headers: { 'X-Robots-Tag': 'noindex' } },
        },
    },
});
