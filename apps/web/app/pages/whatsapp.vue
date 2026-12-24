<script setup lang="ts">
definePageMeta({ layout: 'site' });

const { data: content } = await useContent<{ title?: string; items?: string[]; paragraph?: string; subtitle?: string; phone?: { label?: string; placeholder?: string }; button1?: string; button2?: string; notes?: string[] }>('whatsapp.json', {});
useSeoMeta({ title: 'WhatsApp notifications', robots: 'noindex' });
const phone = ref('');
</script>

<template>
    <v-container class="py-12" style="max-width: 760px">
        <h1 class="text-h4 mb-4">{{ content.title || 'WhatsApp notifications' }}</h1>
        <ul class="mb-4">
            <li v-for="(item, i) in content.items ?? []" :key="i">{{ item }}</li>
        </ul>
        <p class="mb-2">{{ content.paragraph }}</p>
        <p class="mb-6 text-medium-emphasis">{{ content.subtitle }}</p>
        <v-text-field v-model="phone" :label="content.phone?.label || 'Phone'" :placeholder="content.phone?.placeholder" variant="outlined" type="tel" />
        <p v-for="(note, i) in content.notes ?? []" :key="i" class="text-caption">{{ note }}</p>
        <v-alert type="info" variant="tonal" class="my-4">Saving your WhatsApp choice is not connected to the server yet.</v-alert>
        <v-btn color="success" variant="flat" class="mr-2" disabled>{{ content.button1 || 'Update' }}</v-btn>
        <v-btn variant="outlined" disabled>{{ content.button2 || 'Opt out' }}</v-btn>
    </v-container>
</template>
