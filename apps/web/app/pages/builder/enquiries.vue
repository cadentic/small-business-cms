<script setup lang="ts">
definePageMeta({ layout: 'builder' });

const api = useLaravel();
const { data } = await useAsyncData('builder:enquiries', () => api<any[]>('/api/builder/enquiries').catch(() => []));
const headers = [
    { title: 'Date', key: 'date' },
    { title: 'Name', key: 'name' },
    { title: 'Email', key: 'email' },
    { title: 'Message', key: 'message', sortable: false },
];
</script>

<template>
    <div>
        <h1 class="text-h4 mb-6">Enquiries</h1>
        <v-data-table :headers="headers" :items="data ?? []" density="comfortable">
            <template #item.email="{ item }"><a :href="`mailto:${item.email}`">{{ item.email }}</a></template>
            <template #item.message="{ item }"><div class="py-2" style="white-space: pre-line">{{ item.message }}</div></template>
        </v-data-table>
    </div>
</template>
