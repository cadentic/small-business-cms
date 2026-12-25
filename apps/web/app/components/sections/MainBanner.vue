<script setup lang="ts">
type Link = { id?: number; text: string; url: string };
type Banner = { id?: number; bg_img: string | string[]; title?: string; content?: string; link?: Link[] };

const p = defineProps<{ props: Record<string, Banner | number> }>();

// banner1, banner2, banner3 ... in their own "id" order.
const banners = computed(() =>
    Object.entries(p.props)
        .filter(([key, value]) => /^banner\d+$/.test(key) && typeof value === 'object')
        .map(([, value]) => value as Banner)
        .sort((a, b) => (a.id ?? 0) - (b.id ?? 0)),
);

const firstImage = (banner: Banner) => assetUrl(Array.isArray(banner.bg_img) ? banner.bg_img[0] : banner.bg_img);
const sortedLinks = (links?: Link[]) => [...(links ?? [])].sort((a, b) => (a.id ?? 0) - (b.id ?? 0));
</script>

<template>
    <v-row no-gutters>
        <v-col v-for="(banner, i) in banners" :key="i" cols="12" md="4">
            <div class="cms-banner" :style="{ backgroundImage: `url(${firstImage(banner)})` }">
                <div class="cms-banner__overlay" />
                <div class="cms-banner__content">
                    <component :is="i === 0 ? 'h1' : 'h2'" class="text-h5 mb-3">{{ banner.title }}</component>
                    <p v-if="banner.content">{{ banner.content }}</p>
                    <ul class="cms-links">
                        <li v-for="(link, j) in sortedLinks(banner.link)" :key="j">
                            <a :href="safeHref(link.url)">{{ link.text }}</a>
                        </li>
                    </ul>
                </div>
            </div>
        </v-col>
    </v-row>
</template>
