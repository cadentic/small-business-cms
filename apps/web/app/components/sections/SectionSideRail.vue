<script setup lang="ts">
/** The row of quick links that sat on the side of the old pages, as a floating rail. */
const p = defineProps<{ props: any }>();

const links = computed(() =>
    (Array.isArray(p.props) ? p.props : [])
        .map((l: any) => ({ text: sText(l.text), href: safeHref(l.link), icon: typeof l.icon_class === 'string' ? l.icon_class : '' }))
        .filter((l: any) => l.text),
);
const mdi = (icon: string) => (icon.startsWith('mdi') ? icon.replace(/^mdi\s+/, '') : '');
</script>

<template>
    <nav v-if="links.length" class="cms-rail" aria-label="Quick links">
        <a v-for="(l, i) in links" :key="i" :href="l.href" :title="l.text" class="cms-rail__link">
            <v-icon v-if="mdi(l.icon)" :icon="mdi(l.icon)" size="20" />
            <i v-else-if="l.icon" :class="l.icon" aria-hidden="true" />
            <span>{{ l.text }}</span>
        </a>
    </nav>
</template>
