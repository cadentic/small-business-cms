<script setup lang="ts">
import type { Menu, SharedSection, Site } from '@sbcms/content-schema';

const api = useLaravel();
const { data } = await useAsyncData('site:chrome', async () => {
    const [site, menu, library] = await Promise.all([
        api<Site>('/api/builder/site').catch(() => null),
        api<Menu>('/api/builder/menus/toolbar').catch(() => null),
        api<SharedSection[]>('/api/builder/sections').catch(() => []),
    ]);

    return { site, menu, footer: library.find((s) => s.id === 'footer')?.props as any };
});

useHead({
    titleTemplate: (title) => (title ? `${title} | ${data.value?.site?.name ?? ''}` : data.value?.site?.name ?? ''),
    link: [{ rel: 'stylesheet', href: 'https://cdn.jsdelivr.net/npm/font-awesome@4.7.0/css/font-awesome.min.css' }],
});
</script>

<template>
    <v-app>
        <SiteMenu v-if="data?.menu" :menu="data.menu" />
        <v-main>
            <slot />
        </v-main>
        <footer>
            <p class="cms-copyright" :style="{ background: data?.footer?.bg_color || '#4d41b3' }">{{ data?.footer?.text || data?.site?.name }}</p>
        </footer>
    </v-app>
</template>
