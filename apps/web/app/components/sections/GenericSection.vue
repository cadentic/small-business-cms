<script setup lang="ts">
/**
 * Draws any section from its JSON: headings, text, images, videos and lists of links,
 * found by their usual key names, with nested groups drawn as cards.
 */
const p = defineProps<{ props: any; type?: string; depth?: number }>();
const depth = computed(() => p.depth ?? 0);

const text = (value: any): string | null => {
    if (value == null) return null;
    if (typeof value === 'string') return value.trim() || null;
    if (typeof value === 'object' && !Array.isArray(value)) {
        const parts = ['text', 'text1', 'text2', 'text3'].map((k) => value[k]).filter((v) => typeof v === 'string' && v.trim());
        return parts.length ? parts.join(' ') : null;
    }
    return null;
};

const isMedia = (key: string, value: unknown) => typeof value === 'string' && /(image|img|bg_img|background|src|video)/i.test(key) && /\.(jpe?g|png|gif|webp|svg|mp4|webm)(\)|$)/i.test(value);
const isLinkList = (value: unknown) => Array.isArray(value) && value.length > 0 && value.every((v) => v && typeof v === 'object' && 'text' in v && ('link' in v || 'url' in v));
const isTextList = (value: unknown) => Array.isArray(value) && value.length > 0 && value.every((v) => typeof v === 'string');
const skip = /^(id|class|style|bgcolor|bg_color|color|font_|data-|order|image_wrap)/i;

const title = computed(() => text(p.props?.title) ?? text(p.props?.main_title) ?? text(p.props?.heading));
const subtitle = computed(() => text(p.props?.sub_title) ?? text(p.props?.title_sub) ?? text(p.props?.subtitle));
const description = computed(() => {
    const d = p.props?.description ?? p.props?.content ?? p.props?.description1;
    if (Array.isArray(d?.text)) return null;
    return text(d);
});
const bullets = computed(() => {
    const d = p.props?.description;
    return Array.isArray(d?.text) ? d.text.filter((t: unknown) => typeof t === 'string') : [];
});

const entries = computed(() => (p.props && typeof p.props === 'object' && !Array.isArray(p.props) ? Object.entries(p.props) : []));
const used = new Set(['title', 'main_title', 'heading', 'sub_title', 'title_sub', 'subtitle', 'description', 'content', 'description1']);

const media = computed(() => {
    const seen = new Set<string>();
    return entries.value
        .filter(([k, v]) => isMedia(k, v))
        .map(([k, v]) => ({ key: k, url: assetUrl(v), video: /\.(mp4|webm)$/i.test(String(v)) }))
        .filter((m) => (seen.has(m.url) ? false : (seen.add(m.url), true)));
});
const linkLists = computed(() => entries.value.filter(([k, v]) => !skip.test(k) && isLinkList(v)).map(([k, v]) => ({ key: k, links: v as any[] })));
const textLists = computed(() => entries.value.filter(([k, v]) => !skip.test(k) && !used.has(k) && isTextList(v)).map(([, v]) => v as string[]));
const extraText = computed(() =>
    entries.value.filter(([k, v]) => !skip.test(k) && !used.has(k) && typeof v === 'string' && !isMedia(k, v) && /\s/.test(v) && !/^(#|url\(|\.\.?\/)/.test(v)).map(([, v]) => v as string),
);
const children = computed(() =>
    entries.value
        .filter(([k, v]) => !skip.test(k) && !used.has(k) && v && typeof v === 'object' && !isLinkList(v) && !isTextList(v) && (Array.isArray(v) ? v.length : Object.keys(v).length))
        .flatMap(([k, v]) => (Array.isArray(v) ? v.filter((x) => x && typeof x === 'object').map((x, i) => ({ key: `${k}-${i}`, value: x })) : [{ key: k, value: v }])),
);
const background = computed(() => p.props?.bgcolor || p.props?.bg_color || p.props?.style?.bgcolor || p.props?.background_color || undefined);
const anchor = computed(() => (typeof p.props?.id === 'string' ? p.props.id : undefined));
</script>

<template>
    <div :id="anchor" :class="depth === 0 ? 'cms-generic' : 'pa-2'" :style="{ background: depth === 0 ? background : undefined }">
        <component :is="depth === 0 ? 'v-container' : 'div'">
            <component :is="depth === 0 ? 'h2' : 'h3'" v-if="title" :class="depth === 0 ? '' : 'text-h6 mb-2'">{{ title }}</component>
            <p v-if="subtitle" class="text-subtitle-1 mb-2">{{ subtitle }}</p>
            <p v-if="description" class="mb-4">{{ description }}</p>
            <ul v-if="bullets.length" class="mb-4">
                <li v-for="(b, i) in bullets" :key="i">{{ b }}</li>
            </ul>
            <p v-for="(t, i) in extraText" :key="`t${i}`" class="mb-2">{{ t }}</p>

            <v-row v-if="media.length" class="mb-4">
                <v-col v-for="m in media" :key="m.url" cols="12" :md="media.length > 1 ? 6 : 12">
                    <video v-if="m.video" controls preload="metadata" style="width: 100%"><source :src="m.url" /></video>
                    <img v-else :src="m.url" :alt="title || ''" loading="lazy" />
                </v-col>
            </v-row>

            <ul v-for="(list, i) in textLists" :key="`l${i}`" class="mb-4">
                <li v-for="(t, j) in list" :key="j">{{ t }}</li>
            </ul>

            <ul v-for="list in linkLists" :key="list.key" class="cms-links mb-4">
                <li v-for="(link, j) in list.links" :key="j">
                    <a :href="safeHref(link.link || link.url) ?? '#'">{{ link.text }}</a>
                </li>
            </ul>

            <v-row v-if="children.length && depth < 3">
                <v-col v-for="child in children" :key="child.key" cols="12" :md="children.length > 1 ? 6 : 12" :lg="children.length > 2 ? 4 : undefined">
                    <v-card variant="flat" class="h-100" color="transparent">
                        <GenericSection :props="child.value" :depth="depth + 1" />
                    </v-card>
                </v-col>
            </v-row>
        </component>
    </div>
</template>
