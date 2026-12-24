<script setup lang="ts">
import type { Menu, Page, ResolvedSection, Site } from '@sbcms/content-schema';

const props = defineProps<{ template: string; name: string }>();
const api = useLaravel();
const route = useRoute();
// Editors can look at unpublished changes with ?preview=1; everyone else always gets the published page.
const preview = route.query.preview === '1';

const { data, error } = await useAsyncData(`page:${props.template}/${props.name}${preview ? ':preview' : ''}`, async () => {
    const [page, site, menu] = await Promise.all([
        api<Page<ResolvedSection>>(`/api/builder/pages/${props.template}/${props.name}${preview ? '?preview=1' : ''}`),
        api<Site>('/api/builder/site'),
        api<Menu>('/api/builder/menus/toolbar').catch(() => null),
    ]);

    return { page, site, menu };
});

if (error.value || !data.value) {
    throw createError({ statusCode: 404, statusMessage: 'Page not found', fatal: true });
}

usePageSeo(data.value.page, data.value.site);
if (preview) useHead({ meta: [{ name: 'robots', content: 'noindex, nofollow' }] });

useHead({
    link: [
        { rel: 'stylesheet', href: 'https://cdn.jsdelivr.net/npm/font-awesome@4.7.0/css/font-awesome.min.css' },
        { rel: 'stylesheet', href: '/assets/css/animate.css' },
        { rel: 'stylesheet', href: '/assets/css/main.css' },
        { rel: 'stylesheet', href: '/assets/css/style.css' },
        { rel: 'stylesheet', href: '/assets/css/responsive.css' },
    ],
});
</script>

<template>
    <div v-if="data" class="cms-page" :data-template="data.page.template">
        <SiteMenu v-if="data.menu && data.page.template !== 'main'" :menu="data.menu" />
        <SectionRenderer
            v-for="section in data.page.sections"
            :key="section.uid"
            :template="data.page.template"
            :section="section"
            :menu="data.menu"
        />
    </div>
</template>
