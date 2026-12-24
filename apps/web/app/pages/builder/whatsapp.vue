<script setup lang="ts">
definePageMeta({ layout: 'builder', permission: 'enquiries.view' });

interface Choice { phone: string; opted_in: boolean; updated_at: string; source: string; account?: string | null; changes: number }

const api = useLaravel();
const { data } = await useAsyncData('builder:whatsapp', () => api<Choice[]>('/api/builder/whatsapp').catch(() => []));
const filter = ref<'in' | 'out' | 'all'>('in');
const rows = computed(() => (data.value ?? []).filter((c) => filter.value === 'all' || c.opted_in === (filter.value === 'in')));
const headers = [
    { title: 'Number', key: 'phone' },
    { title: 'Choice', key: 'opted_in' },
    { title: 'Last changed', key: 'updated_at' },
    { title: 'How', key: 'source' },
    { title: 'Account', key: 'account' },
];
</script>

<template>
    <div>
        <h1 class="text-h4 mb-2">WhatsApp choices</h1>
        <p class="mb-4 text-medium-emphasis">Who agreed to WhatsApp messages and who said no. Each number was confirmed with a texted code, a signed-in account or a message from it. Only message the numbers that opted in.</p>
        <v-chip-group v-model="filter" mandatory selected-class="text-primary" class="mb-2">
            <v-chip value="in" variant="outlined">Opted in</v-chip>
            <v-chip value="out" variant="outlined">Opted out</v-chip>
            <v-chip value="all" variant="outlined">All</v-chip>
        </v-chip-group>
        <v-data-table :headers="headers" :items="rows" item-value="phone" no-data-text="No choices yet.">
            <template #item.phone="{ item }">+{{ item.phone }}</template>
            <template #item.opted_in="{ item }">
                <v-chip :color="item.opted_in ? 'success' : 'default'" size="small">{{ item.opted_in ? 'Opted in' : 'Opted out' }}</v-chip>
            </template>
            <template #item.updated_at="{ item }">{{ new Date(item.updated_at).toLocaleString() }}</template>
        </v-data-table>
    </div>
</template>
