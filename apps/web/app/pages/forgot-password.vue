<script setup lang="ts">
definePageMeta({ layout: 'site' });

const { data: content } = await useContent<{ heading_title?: string; explanation_text?: string; footer_links?: { title: string; url: string }[] }>('forgot-password.json', {});
useSeoMeta({ title: 'Forgot your password?', robots: 'noindex' });
</script>

<template>
    <v-container class="py-12" style="max-width: 640px">
        <h1 class="text-h4 mb-4">{{ content.heading_title || 'Forgot your password?' }}</h1>
        <p class="mb-6">{{ content.explanation_text }}</p>
        <v-alert type="info" variant="tonal" class="mb-6">To reset your password, please raise a ticket and our team will help you.</v-alert>
        <v-btn to="/contact-us" color="primary" variant="flat" class="mb-6">Raise a ticket</v-btn>
        <ul>
            <li v-for="(link, i) in content.footer_links ?? []" :key="i"><a :href="safeHref(link.url)">{{ link.title }}</a></li>
        </ul>
    </v-container>
</template>
