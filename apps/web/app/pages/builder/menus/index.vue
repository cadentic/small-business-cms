<script setup lang="ts">
definePageMeta({ layout: 'builder', permission: 'menus.edit' });

const b = useBuilder();
const { data: menus } = await useAsyncData('builder:menus', () => b.menus());
</script>

<template>
    <div>
        <h1 class="text-h4 mb-6">Menus</h1>
        <v-list border rounded max-width="640">
            <v-list-item v-for="m in menus ?? []" :key="m.id" :to="`/builder/menus/${m.id}`" :title="m.name" :subtitle="`${m.items} top-level items`" />
        </v-list>
    </div>
</template>
