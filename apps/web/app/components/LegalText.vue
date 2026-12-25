<script setup lang="ts">
/**
 * Shows a legal page's text: "## " and "### " lines are headings, "- " lines are list
 * items, **words** are bold and blank lines separate paragraphs. Everything else is plain
 * text, so nothing typed into a legal page can add HTML or scripts.
 */
const props = defineProps<{ text: string }>();

type Inline = { bold: boolean; text: string };
type Block = { kind: 'h2' | 'h3' | 'p'; parts: Inline[] } | { kind: 'ul'; items: Inline[][] };

const inline = (line: string): Inline[] =>
    line.split(/(\*\*[^*]+\*\*)/).filter(Boolean).map((part) => (/^\*\*[^*]+\*\*$/.test(part) ? { bold: true, text: part.slice(2, -2) } : { bold: false, text: part }));

const blocks = computed<Block[]>(() => {
    const out: Block[] = [];
    let para: string[] = [];
    const flush = () => {
        if (para.length) out.push({ kind: 'p', parts: inline(para.join(' ')) });
        para = [];
    };

    for (const raw of props.text.replace(/\r/g, '').split('\n')) {
        const line = raw.trim();
        if (line === '') flush();
        else if (line.startsWith('### ')) { flush(); out.push({ kind: 'h3', parts: inline(line.slice(4)) }); }
        else if (line.startsWith('## ')) { flush(); out.push({ kind: 'h2', parts: inline(line.slice(3)) }); }
        else if (/^[-*] /.test(line)) {
            flush();
            const last = out[out.length - 1];
            if (last?.kind === 'ul') last.items.push(inline(line.slice(2)));
            else out.push({ kind: 'ul', items: [inline(line.slice(2))] });
        } else para.push(line);
    }
    flush();

    return out;
});
</script>

<template>
    <div class="cms-legal">
        <template v-for="(b, i) in blocks" :key="i">
            <ul v-if="b.kind === 'ul'">
                <li v-for="(item, j) in b.items" :key="j"><template v-for="(part, k) in item" :key="k"><strong v-if="part.bold">{{ part.text }}</strong><template v-else>{{ part.text }}</template></template></li>
            </ul>
            <component :is="b.kind" v-else><template v-for="(part, k) in b.parts" :key="k"><strong v-if="part.bold">{{ part.text }}</strong><template v-else>{{ part.text }}</template></template></component>
        </template>
    </div>
</template>

<style scoped>
.cms-legal :deep(h2) { font-size: 1.35rem; margin: 1.6rem 0 0.6rem; }
.cms-legal :deep(h3) { font-size: 1.1rem; margin: 1.2rem 0 0.5rem; }
.cms-legal :deep(p), .cms-legal :deep(ul) { margin: 0 0 0.9rem; line-height: 1.65; }
.cms-legal :deep(ul) { padding-left: 1.4rem; }
</style>
