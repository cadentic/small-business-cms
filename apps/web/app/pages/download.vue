<script setup lang="ts">
definePageMeta({ layout: 'site' });

const { data: content } = await useContent<{ title?: string; description?: string; listTitle?: string; list?: { title: string; link: string; type: string }[] }>('download_resources.json', {});
useSeoMeta({ title: content.value.title || 'Download resources', description: content.value.description });
</script>

<template>
    <v-container class="py-12" style="max-width: 900px">
        <h1 class="text-h4 mb-2">{{ content.title || 'Download resources' }}</h1>
        <p class="mb-6">{{ content.description }}</p>
        <v-card>
            <v-card-title>{{ content.listTitle || 'Resources' }}</v-card-title>
            <v-list>
                <v-list-item v-for="(item, i) in content.list ?? []" :key="i" :href="safeHref(item.link)" target="_blank" rel="noopener" :title="item.title" prepend-icon="mdi-download">
                    <template #append><v-chip size="small">{{ item.type }}</v-chip></template>
                </v-list-item>
            </v-list>
        </v-card>
    </v-container>
</template>
