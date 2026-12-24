<script setup lang="ts">
import { VueDraggable } from 'vue-draggable-plus';
import type { PageSection, Template } from '@sbcms/content-schema';

definePageMeta({ layout: 'builder', permission: 'pages.edit' });

const b = useBuilder();
const { data: templates } = await useAsyncData('builder:templates', () => b.templates());
const { data: library } = await useAsyncData('builder:library', () => b.library());

const current = ref<Template | null>(null);
const sections = ref<PageSection[]>([]);

async function open(id: string) {
    current.value = await b.template(id);
    sections.value = [...current.value.sections];
}

const label = (s: PageSection) => ('ref' in s ? `${library.value?.find((l) => l.id === s.ref)?.name ?? s.ref} (shared)` : (s as any).key || (s as any).type);

async function save() {
    if (current.value) await b.saveTemplate(current.value.id, { name: current.value.name, sections: sections.value });
}
</script>

<template>
    <div>
        <h1 class="text-h4 mb-2">Templates</h1>
        <p class="mb-6 text-medium-emphasis">A template is the starting list of sections for a kind of page. New pages copy it, so similar pages follow the same pattern. Pages made earlier keep their own sections.</p>
        <v-row>
            <v-col cols="12" md="4">
                <v-list border rounded>
                    <v-list-item v-for="t in templates ?? []" :key="t.id" :title="t.name" :subtitle="`${t.sections} sections`" :active="current?.id === t.id" @click="open(t.id)" />
                </v-list>
            </v-col>
            <v-col v-if="current" cols="12" md="8">
                <v-card class="pa-4">
                    <v-text-field v-model="current.name" label="Name" variant="outlined" />
                    <VueDraggable v-model="sections" handle=".drag-handle" :animation="150">
                        <v-sheet v-for="(s, i) in sections" :key="s.uid" border rounded class="d-flex align-center pa-2 mb-2">
                            <v-icon class="drag-handle mr-2" icon="mdi-drag" style="cursor: grab" />
                            <span>{{ i + 1 }}. {{ label(s) }}</span>
                            <v-spacer />
                            <v-btn icon="mdi-delete-outline" variant="text" size="small" aria-label="Remove" @click="sections.splice(i, 1)" />
                        </v-sheet>
                    </VueDraggable>
                    <v-select
                        :items="library ?? []"
                        item-title="name"
                        item-value="id"
                        label="Add a shared section"
                        variant="outlined"
                        class="mt-4"
                        :model-value="null"
                        @update:model-value="(id: string) => id && sections.push({ uid: `s_${Math.random().toString(36).slice(2, 12)}`, ref: id })"
                    />
                    <div class="d-flex"><v-spacer /><v-btn color="primary" variant="flat" @click="save">Save template</v-btn></div>
                </v-card>
            </v-col>
        </v-row>
        <BuilderMessage />
    </div>
</template>
