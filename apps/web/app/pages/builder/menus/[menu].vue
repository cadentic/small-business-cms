<script setup lang="ts">
import { checkMenu } from '@sbcms/content-schema';
import type { Menu } from '@sbcms/content-schema';

definePageMeta({ layout: 'builder', permission: 'menus.edit' });

const id = String(useRoute().params.menu);
const b = useBuilder();
const { data: menu } = await useAsyncData(`builder:menu:${id}`, () => b.menu(id));
const { data: pages } = await useAsyncData('builder:pages', () => b.pages().catch(() => []));

if (!menu.value) throw createError({ statusCode: 404, statusMessage: 'Menu not found' });

const problems = computed(() => (menu.value ? checkMenu(menu.value) : []));

function addItem() {
    menu.value?.items.push({ uid: `m_${Math.random().toString(36).slice(2, 10)}`, label: 'New item', link: { type: 'url', url: '#' }, children: [] });
}

async function save() {
    if (!menu.value || problems.value.length) return;
    const saved = await b.saveMenu(id, menu.value as Menu);
    if (saved) menu.value = saved;
}
</script>

<template>
    <div v-if="menu">
        <div class="d-flex align-center mb-2">
            <v-btn to="/builder/menus" icon="mdi-arrow-left" variant="text" class="mr-2" aria-label="Back to menus" />
            <h1 class="text-h4">{{ menu.name }}</h1>
            <v-spacer />
            <v-btn color="primary" variant="flat" :disabled="problems.length > 0" @click="save">Save menu</v-btn>
        </div>
        <p class="mb-6 text-medium-emphasis">Drag items by the handle to reorder them, or drop one under another item to nest it. Links to builder pages keep working if the page's title changes.</p>
        <v-alert v-for="p in problems" :key="p" type="warning" variant="tonal" density="compact" class="mb-2">{{ p }}</v-alert>
        <v-text-field v-model="menu.name" label="Menu name" variant="outlined" style="max-width: 420px" />
        <div style="max-width: 820px">
            <MenuTree v-model="menu.items" :pages="pages ?? []" />
        </div>
        <v-btn prepend-icon="mdi-plus" variant="tonal" class="mt-2" @click="addItem">Add item</v-btn>
        <BuilderMessage />
    </div>
</template>
