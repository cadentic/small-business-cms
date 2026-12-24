<script setup lang="ts">
import type { Menu } from '@sbcms/content-schema';

defineProps<{ menu: Menu }>();
</script>

<template>
    <nav class="cms-header" aria-label="Main menu">
        <NuxtLink to="/" aria-label="Home"><img src="/assets/images/logo.png" alt="Home" /></NuxtLink>
        <MenuItems :items="menu.items" class="cms-menu" />
    </nav>
</template>
