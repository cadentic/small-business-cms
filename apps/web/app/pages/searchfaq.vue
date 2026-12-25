<script setup lang="ts">
definePageMeta({ layout: 'site' });

const { data: content } = await useContent<{ title?: string }>('searchfaq.json', {});
const { data: answers } = await useContent<{ title?: string; items?: { title: string; content: string; link: string }[] }>('popular_answers.json', {});
useSeoMeta({ title: 'Search answers', description: plain(content.value.title) || 'Search our help answers' });

const route = useRoute();
const q = ref(String(route.query.q ?? ''));
const results = computed(() => {
    const items = answers.value.items ?? [];
    const term = q.value.trim().toLowerCase();
    return term ? items.filter((i) => `${i.title} ${i.content}`.toLowerCase().includes(term)) : items;
});
</script>

<template>
    <v-container class="py-12" style="max-width: 900px">
        <h1 class="text-h4 mb-6">{{ plain(content.title) || 'How can we help you?' }}</h1>
        <v-text-field v-model="q" label="Search" prepend-inner-icon="mdi-magnify" variant="outlined" clearable />
        <h2 class="text-h6 my-4">{{ q ? 'Results' : answers.title || 'Popular questions' }}</h2>
        <v-list lines="two">
            <v-list-item v-for="(item, i) in results" :key="i" :href="safeHref(item.link)" target="_blank" rel="noopener" :title="item.content" :subtitle="item.title" />
            <v-list-item v-if="!results.length" title="Nothing matches yet. Try other words, or raise a ticket." to="/contact-us" />
        </v-list>
    </v-container>
</template>
