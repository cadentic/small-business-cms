<script setup lang="ts">
import type { Menu } from '@sbcms/content-schema';

const p = defineProps<{ props: { img?: string; search_box?: string; bg_color?: string }; menu?: Menu | null }>();
const search = ref('');
</script>

<template>
    <header class="cms-header" :style="{ background: p.props.bg_color || '#fff' }">
        <NuxtLink to="/" aria-label="Home">
            <img :src="assetUrl(p.props.img || '/assets/images/logo.png')" alt="Home" />
        </NuxtLink>
        <nav v-if="p.menu" aria-label="Main menu">
            <MenuItems :items="p.menu.items" class="cms-menu" />
        </nav>
        <form role="search" action="/searchfaq" method="get">
            <v-text-field
                v-model="search"
                name="q"
                density="compact"
                hide-details
                variant="outlined"
                prepend-inner-icon="mdi-magnify"
                :label="p.props.search_box || 'Search'"
                style="min-width: 240px"
            />
        </form>
    </header>
</template>
