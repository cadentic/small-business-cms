import { createVuetify } from 'vuetify';

export default defineNuxtPlugin((nuxtApp) => {
    nuxtApp.vueApp.use(
        createVuetify({
            // Pages are rendered for a desktop width; phones switch to their layout as they load.
            ssr: { clientWidth: 1280, clientHeight: 800 },
            defaults: {
                // Tables stack each row as a card on phones, and say so when they are empty.
                VDataTable: { mobileBreakpoint: 'sm', hover: true, noDataText: 'Nothing here yet.' },
            },
            theme: {
                defaultTheme: 'cadentic',
                themes: {
                    cadentic: {
                        dark: false,
                        colors: { primary: '#4d41b3', secondary: '#26a6d1' },
                    },
                },
            },
        }),
    );
});
