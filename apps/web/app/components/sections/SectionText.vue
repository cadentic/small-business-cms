<script setup lang="ts">
import SectionNav from './SectionNav.vue';
/**
 * A block of writing: a heading, a strap line, paragraphs and bullet lists. Also reads the
 * blank page type's own keys (h3_1, ul, h4_1, ul_2 and rows of title / option lists).
 */
const p = defineProps<{ props: Record<string, any> }>();

type Block = { title: string; subtitle: string; text: string[]; list: string[] };

const block = (v: any): Block => ({
    title: sText(v?.title),
    subtitle: sText(v?.sub_title ?? v?.title_sub),
    text: paragraphs(Array.isArray(v?.description?.text) ? null : v?.description, typeof v?.p === 'string' ? v.p : null, v?.text && typeof v.text === 'string' ? v.text : null),
    list: [
        ...(Array.isArray(v?.description?.text) ? v.description.text : []),
        ...(Array.isArray(v?.contents) && v.contents.every((c: unknown) => typeof c === 'string') ? v.contents : []),
        ...(Array.isArray(v?.option) ? v.option : []),
    ].map(sText).filter(Boolean),
});

const blocks = computed<Block[]>(() => {
    const props = p.props ?? {};
    const rows = Object.keys(props).filter((k) => /^row\d+$/.test(k)).map((k) => block(props[k]));
    if (rows.length) return rows;

    const own = block(props);
    // The blank page type: h3_1 / h3_2 headings with ul, and h4_1 / h4_2 with ul_2.
    const blank: Block[] = [];
    if (props.h3_1 || props.ul) blank.push({ title: sText(props.h3_1), subtitle: sText(props.h3_2), text: paragraphs(props.p), list: (props.ul ?? []).map(sText).filter(Boolean) });
    if (props.h4_1 || props.ul_2) blank.push({ title: sText(props.h4_1), subtitle: sText(props.h4_2), text: [], list: (props.ul_2 ?? []).map(sText).filter(Boolean) });

    return [own, ...blank].filter((b) => b.title || b.subtitle || b.text.length || b.list.length);
});
</script>

<template>
    <div :id="anchor(props)" class="cms-text" :style="{ background: background(props) }">
        <SectionNav v-if="props.nav" :props="props" />
        <v-container class="py-12">
            <div v-for="(b, i) in blocks" :key="i" class="cms-text__block">
                <h2 v-if="b.title" class="cms-heading">{{ b.title }}</h2>
                <p v-if="b.subtitle" class="cms-strap">{{ b.subtitle }}</p>
                <p v-for="(t, j) in b.text" :key="j" class="cms-paragraph">{{ t }}</p>
                <ul v-if="b.list.length" class="cms-checklist">
                    <li v-for="(t, j) in b.list" :key="j"><v-icon icon="mdi-check-circle" color="primary" size="18" />{{ t }}</li>
                </ul>
            </div>
        </v-container>
    </div>
</template>
