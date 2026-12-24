<script setup lang="ts">
import { VueDraggable } from 'vue-draggable-plus';
import type { MenuItem, PageSummary } from '@sbcms/content-schema';

/** One level of the menu; items can be dragged within it or into another level to nest them. */
const items = defineModel<MenuItem[]>({ required: true });
const props = defineProps<{ pages: PageSummary[]; depth?: number }>();
const depth = computed(() => props.depth ?? 1);

const pageOptions = computed(() => props.pages.map((p) => ({ title: `${p.title} (${p.template}/${p.name})`, value: `${p.template}/${p.name}` })));
const open = ref<string | null>(null);

function setLinkType(item: MenuItem, type: 'page' | 'url') {
    item.link = type === 'page'
        ? { type: 'page', template: props.pages[0]?.template ?? 'main', name: props.pages[0]?.name ?? 'client_main_content' }
        : { type: 'url', url: '#' };
}

function setPage(item: MenuItem, value: string) {
    const [template, name] = value.split('/');
    item.link = { type: 'page', template, name };
}

function addChild(item: MenuItem) {
    item.children.push({ uid: `m_${Math.random().toString(36).slice(2, 10)}`, label: 'New item', link: { type: 'url', url: '#' }, children: [] });
}
</script>

<template>
    <VueDraggable v-model="items" group="menu" handle=".drag-handle" :animation="150" class="menu-level" :style="{ minHeight: '12px', paddingLeft: depth > 1 ? '28px' : '0' }">
        <div v-for="(item, i) in items" :key="item.uid" :data-uid="item.uid">
            <v-sheet border rounded class="d-flex align-center pa-2 mb-2">
                <v-icon class="drag-handle mr-2" icon="mdi-drag" style="cursor: grab" aria-label="Drag to move" />
                <v-icon v-if="item.icon" :icon="item.icon" class="mr-2" size="small" />
                <span>{{ item.label }}</span>
                <span class="text-caption text-medium-emphasis ml-2">
                    {{ item.link.type === 'page' ? `page ${item.link.template}/${item.link.name}` : item.link.url }}
                </span>
                <v-spacer />
                <v-btn icon="mdi-pencil" variant="text" size="small" aria-label="Edit" @click="open = open === item.uid ? null : item.uid" />
                <v-btn v-if="depth < 4" icon="mdi-subdirectory-arrow-right" variant="text" size="small" title="Add a sub-item" @click="addChild(item)" />
                <v-btn icon="mdi-delete-outline" variant="text" size="small" aria-label="Remove" @click="items.splice(i, 1)" />
            </v-sheet>
            <v-sheet v-if="open === item.uid" class="pa-3 mb-3" border rounded>
                <v-text-field v-model="item.label" label="Label" variant="outlined" density="compact" />
                <v-text-field v-model="item.icon" label="Icon (for example mdi-home)" variant="outlined" density="compact" />
                <v-btn-toggle :model-value="item.link.type" density="compact" mandatory class="mb-3" @update:model-value="(t: 'page' | 'url') => setLinkType(item, t)">
                    <v-btn value="page">Builder page</v-btn>
                    <v-btn value="url">Address</v-btn>
                </v-btn-toggle>
                <v-select
                    v-if="item.link.type === 'page'"
                    :model-value="`${item.link.template}/${item.link.name}`"
                    :items="pageOptions"
                    label="Page"
                    variant="outlined"
                    density="compact"
                    @update:model-value="(v: string) => setPage(item, v)"
                />
                <v-text-field v-else v-model="(item.link as any).url" label="Address (/path, #anchor or https://...)" variant="outlined" density="compact" />
            </v-sheet>
            <MenuTree v-if="depth < 4" v-model="item.children" :pages="pages" :depth="depth + 1" />
        </div>
    </VueDraggable>
</template>
