import { createVuetify } from 'vuetify';

export default defineNuxtPlugin((nuxtApp) => {
    nuxtApp.vueApp.use(
        createVuetify({
            ssr: true,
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
