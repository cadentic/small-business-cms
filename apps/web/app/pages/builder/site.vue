<script setup lang="ts">
definePageMeta({ layout: 'builder', permission: 'site.edit' });

const b = useBuilder();
const { data: site } = await useAsyncData('builder:site', () => b.site());
const sameAs = ref((site.value?.organization?.same_as ?? []).join('\n'));

async function save() {
    if (!site.value) return;
    site.value.organization.same_as = sameAs.value.split('\n').map((s) => s.trim()).filter(Boolean);
    const saved = await b.saveSite(site.value);
    if (saved) site.value = saved;
}
</script>

<template>
    <div v-if="site">
        <h1 class="text-h4 mb-2">Site and SEO</h1>
        <p class="mb-6 text-medium-emphasis">Defaults for every page's search and sharing tags, the organisation details for structured data, and the summary at the top of llms.txt.</p>
        <v-card class="pa-4" max-width="760">
            <v-text-field v-model="site.name" label="Site name" variant="outlined" />
            <v-text-field v-model="site.url" label="Site address (https://...)" variant="outlined" />
            <v-textarea v-model="site.description" label="Default description" counter="300" rows="2" auto-grow variant="outlined" />
            <v-text-field v-model="site.image" label="Default share image" variant="outlined" />
            <v-text-field v-model="site.locale" label="Locale (for example en_IN)" variant="outlined" />
            <v-text-field v-model="site.twitter" label="X / Twitter handle" variant="outlined" />
            <h2 class="text-h6 mb-2">Organisation</h2>
            <v-text-field v-model="site.organization.name" label="Organisation name" variant="outlined" />
            <v-text-field v-model="site.organization.logo" label="Logo address" variant="outlined" />
            <v-textarea v-model="sameAs" label="Profiles (one address per line, for example LinkedIn)" rows="3" auto-grow variant="outlined" />
            <h2 class="text-h6 mb-2">llms.txt</h2>
            <v-textarea v-model="site.llms.summary" label="Summary for AI assistants" counter="2000" rows="3" auto-grow variant="outlined" />
            <div class="d-flex"><v-spacer /><v-btn color="primary" variant="flat" @click="save">Save</v-btn></div>
        </v-card>
        <BuilderMessage />
    </div>
</template>
