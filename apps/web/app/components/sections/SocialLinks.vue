<script setup lang="ts">
type Social = { id?: number; bg_color?: string; icon_name?: string; url?: string };

const p = defineProps<{ props: { bg_color?: string; link?: Social[] } }>();
const links = computed(() => [...(p.props.link ?? [])].sort((a, b) => (a.id ?? 0) - (b.id ?? 0)));
const label = (icon?: string) => (icon ?? '').replace(/^fa\s+fa-/, '') || 'Social link';
</script>

<template>
    <div class="cms-social" :style="{ background: p.props.bg_color }">
        <a v-for="(item, i) in links" :key="i" :href="safeHref(item.url) ?? '#'" :style="{ background: item.bg_color }" :aria-label="label(item.icon_name)">
            <i :class="item.icon_name" aria-hidden="true" />
        </a>
    </div>
</template>
