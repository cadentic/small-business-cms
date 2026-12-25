<script setup lang="ts">
definePageMeta({ layout: 'site' });

type Doc = { slug: string; title: string; body: string; version: number; current_version: number; effective_date: string; published_at: string; versions?: { version: number; effective_date: string }[] };

const route = useRoute();
const slug = String(route.params.slug);
const version = typeof route.query.version === 'string' && /^\d+$/.test(route.query.version) ? route.query.version : null;
const api = useLaravel();
const { data: doc, error } = await useAsyncData(`legal:${slug}:${version ?? 'current'}`, () => api<Doc>(`/api/legal/${slug}${version ? `?version=${version}` : ''}`));

if (error.value || !doc.value) {
    throw createError({ statusCode: 404, statusMessage: 'Page not found', fatal: true });
}

const date = (d: string) => new Date(`${d.slice(0, 10)}T00:00:00`).toLocaleDateString('en-IN', { day: 'numeric', month: 'long', year: 'numeric' });
const old = computed(() => doc.value && doc.value.version !== doc.value.current_version);
useSeoMeta({ title: doc.value.title, description: `${doc.value.title}, version ${doc.value.version}`, robots: old.value ? 'noindex' : undefined });
</script>

<template>
    <v-container v-if="doc" class="py-12" style="max-width: 820px">
        <h1 class="text-h4 mb-2">{{ doc.title }}</h1>
        <p class="text-medium-emphasis mb-6">Version {{ doc.version }}, in effect from {{ date(doc.effective_date) }}</p>
        <v-alert v-if="old" type="info" variant="tonal" class="mb-6">
            This is an older version. <NuxtLink :to="`/legal/${doc.slug}`">Read the current version</NuxtLink>.
        </v-alert>
        <LegalText :text="doc.body" />
        <div v-if="(doc.versions?.length ?? 0) > 1" class="mt-8 text-body-2">
            Earlier versions:
            <NuxtLink v-for="v in doc.versions!.slice(1)" :key="v.version" :to="`/legal/${doc.slug}?version=${v.version}`" class="me-3">version {{ v.version }} ({{ date(v.effective_date) }})</NuxtLink>
        </div>
    </v-container>
</template>
