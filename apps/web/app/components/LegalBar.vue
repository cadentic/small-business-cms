<script setup lang="ts">
/** Links to the published legal pages and to the cookie settings, under every public page. */
const { open } = useConsent();
const route = useRoute();
const { data: legal } = await useAsyncData('legal:list', () => useLaravel()<{ slug: string; title: string }[]>('/api/legal').catch(() => []), { default: () => [] });
const staffScreen = computed(() => /^\/(builder|admin)(\/|$)/.test(route.path));
</script>

<template>
    <nav v-if="!staffScreen" class="cms-legalbar" aria-label="Legal">
        <NuxtLink v-for="d in legal" :key="d.slug" :to="`/legal/${d.slug}`">{{ d.title }}</NuxtLink>
        <button type="button" @click="open = true">Cookie settings</button>
    </nav>
</template>

<style scoped>
.cms-legalbar { display: flex; flex-wrap: wrap; justify-content: center; gap: 6px 20px; padding: 12px; font: 14px/1.4 system-ui, sans-serif; background: #f5f5f7; }
.cms-legalbar a, .cms-legalbar button { color: #444; background: none; border: 0; padding: 0; cursor: pointer; text-decoration: underline; font: inherit; }
</style>
