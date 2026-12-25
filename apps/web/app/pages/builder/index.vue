<script setup lang="ts">
import { NAME, pagePath } from '@sbcms/content-schema';

definePageMeta({ layout: 'builder', permission: 'pages.edit' });

const b = useBuilder();
const { data: pages, refresh } = await useAsyncData('builder:pages', () => b.pages().catch(() => []));
const { data: templates } = await useAsyncData('builder:templates', () => b.templates().catch(() => []));

const grouped = computed(() => {
    const groups: Record<string, typeof pages.value> = {};
    for (const p of pages.value ?? []) (groups[p.template] ??= []).push(p);
    return groups;
});

const dialog = ref(false);
const form = reactive({ template: 'inner', name: '', title: '' });
const nameRules = [(v: string) => NAME.test(v) || 'Use letters, digits, "-" or "_" only.'];

async function create() {
    const page = await b.createPage(form.template, form.name, form.title);
    if (page) {
        dialog.value = false;
        await navigateTo(`/builder/pages/${page.template}/${page.name}`);
    }
}
</script>

<template>
    <div>
        <div class="d-flex align-center mb-6">
            <h1 class="text-h4">Pages</h1>
            <v-spacer />
            <v-btn color="primary" prepend-icon="mdi-plus" @click="dialog = true">New page</v-btn>
        </div>

        <v-card v-for="(list, template) in grouped" :key="template" class="mb-6">
            <v-card-title>{{ templates?.find((t) => t.id === template)?.name || template }}</v-card-title>
            <v-list lines="two">
                <v-list-item
                    v-for="page in list"
                    :key="page.name"
                    :to="`/builder/pages/${page.template}/${page.name}`"
                    :title="page.title"
                    :subtitle="pagePath(page.template, page.name) || ''"
                >
                    <template #append>
                        <v-chip v-if="page.status === 'draft'" size="small" color="warning" class="mr-2">Draft</v-chip>
                        <v-chip v-else-if="page.status === 'changed'" size="small" color="info" class="mr-2">Changes not published</v-chip>
                        <v-btn :href="pagePath(page.template, page.name) || '/'" target="_blank" icon="mdi-open-in-new" variant="text" size="small" @click.stop />
                    </template>
                </v-list-item>
            </v-list>
        </v-card>

        <AdminEmpty v-if="!Object.keys(grouped ?? {}).length" icon="mdi-file-document-outline" text="No pages yet. Press New page to make the first one." />

        <v-dialog v-model="dialog" max-width="520">
            <v-card title="New page">
                <v-card-text>
                    <p class="mb-4">A new page starts with its template's sections, so similar pages follow the same pattern.</p>
                    <v-select v-model="form.template" :items="templates ?? []" item-title="name" item-value="id" label="Template" variant="outlined" />
                    <v-text-field v-model="form.name" label="Page name (used in the address)" :rules="nameRules" variant="outlined" />
                    <v-text-field v-model="form.title" label="Title" variant="outlined" />
                </v-card-text>
                <v-card-actions>
                    <v-spacer />
                    <v-btn @click="dialog = false">Cancel</v-btn>
                    <v-btn color="primary" variant="flat" :disabled="!NAME.test(form.name)" @click="create">Create</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </div>
</template>
