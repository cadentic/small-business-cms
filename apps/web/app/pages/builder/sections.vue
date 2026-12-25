<script setup lang="ts">
import type { SharedSection } from '@sbcms/content-schema';

definePageMeta({ layout: 'builder', permission: 'pages.edit' });

const b = useBuilder();
const { can } = await useMe();
const { data: library, refresh } = await useAsyncData('builder:library', () => b.library());

const selected = ref<SharedSection | null>(null);
const draft = ref<any>({});
const draftName = ref('');
const usage = ref<{ template: string; name: string }[]>([]);
const mode = ref<'fields' | 'json'>('fields');

async function open(s: SharedSection) {
    selected.value = s;
    draft.value = structuredClone(s.props);
    draftName.value = s.name;
    waiting.value = [];
    usage.value = await b.usage(s.id).catch(() => []);
}

// Pages that show this section on the site but don't have the latest version of it yet.
const waiting = ref<{ template: string; name: string }[]>([]);

async function save() {
    if (!selected.value) return;
    const saved = await b.saveShared(selected.value.id, { name: draftName.value, props: draft.value });
    if (saved) {
        waiting.value = (saved.pages ?? []).filter((p) => p.status === 'changed');
        await refresh();
    }
}

async function publishPages() {
    if (selected.value && (await b.publishUsing(selected.value.id))) waiting.value = [];
}

async function remove() {
    if (selected.value && confirm(`Delete "${selected.value.name}"?`) && (await b.deleteShared(selected.value.id))) {
        selected.value = null;
        await refresh();
    }
}

const creating = ref(false);
const form = reactive({ name: '', type: '' });
async function create() {
    const s = await b.createShared({ name: form.name, type: form.type, props: {} });
    if (s) {
        creating.value = false;
        await refresh();
        await open(s);
    }
}
</script>

<template>
    <div>
        <div class="d-flex align-center mb-6">
            <h1 class="text-h4">Shared sections</h1>
            <v-spacer />
            <v-btn color="primary" prepend-icon="mdi-plus" @click="creating = true">New shared section</v-btn>
        </div>
        <p class="mb-6 text-medium-emphasis">Sections here can be linked on many pages. Editing one changes every page that links it.</p>

        <v-row>
            <v-col cols="12" md="4">
                <v-list border rounded>
                    <v-list-item v-for="s in library ?? []" :key="s.id" :title="s.name" :subtitle="s.type" :active="selected?.id === s.id" @click="open(s)" />
                    <v-list-item v-if="!(library ?? []).length" title="No shared sections yet" subtitle="Save a section as shared from a page to reuse it." />
                </v-list>
            </v-col>
            <v-col v-if="selected" cols="12" md="8">
                <v-card class="pa-4">
                    <v-text-field v-model="draftName" label="Name" variant="outlined" />
                    <p class="mb-4">
                        Used on {{ usage.length }} page{{ usage.length === 1 ? '' : 's' }}<template v-if="usage.length">:</template>
                        <NuxtLink v-for="u in usage" :key="u.template + u.name" :to="`/builder/pages/${u.template}/${u.name}`" class="mx-1">{{ u.template }}/{{ u.name }}</NuxtLink>
                    </p>
                    <v-btn-toggle v-model="mode" density="compact" class="mb-4" mandatory>
                        <v-btn value="fields">Fields</v-btn>
                        <v-btn value="json">JSON</v-btn>
                    </v-btn-toggle>
                    <FieldEditor v-if="mode === 'fields'" v-model="draft" />
                    <JsonEditor v-else v-model="draft" />
                    <v-alert v-if="waiting.length" type="info" variant="tonal" density="compact" class="mb-4">
                        Saved. {{ waiting.length }} published page{{ waiting.length === 1 ? ' shows' : 's show' }} the older version until {{ waiting.length === 1 ? 'it is' : 'they are' }} published again.
                        <template #append>
                            <v-btn v-if="can('pages.publish')" size="small" variant="flat" color="primary" @click="publishPages">Publish {{ waiting.length === 1 ? 'it' : 'them' }}</v-btn>
                        </template>
                    </v-alert>
                    <div class="d-flex">
                        <v-btn color="error" variant="text" :disabled="usage.length > 0" @click="remove">Delete</v-btn>
                        <v-spacer />
                        <v-btn color="primary" variant="flat" @click="save">Save on every page</v-btn>
                    </div>
                </v-card>
            </v-col>
        </v-row>

        <v-dialog v-model="creating" max-width="480">
            <v-card title="New shared section">
                <v-card-text>
                    <v-text-field v-model="form.name" label="Name" variant="outlined" />
                    <v-text-field v-model="form.type" label="Section type (for example footer, faq)" variant="outlined" />
                </v-card-text>
                <v-card-actions>
                    <v-spacer />
                    <v-btn @click="creating = false">Cancel</v-btn>
                    <v-btn color="primary" variant="flat" :disabled="!form.name || !form.type" @click="create">Create</v-btn>
                </v-card-actions>
            </v-card>
        </v-dialog>
    </div>
</template>
