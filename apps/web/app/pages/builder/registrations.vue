<script setup lang="ts">
definePageMeta({ layout: 'builder', permission: 'registrations.view' });

const api = useLaravel();
const { message } = useBuilder();
const { data, refresh } = await useAsyncData('builder:registrations', () => api<{ employee: any[]; business: any[] }>('/api/builder/registrations').catch(() => ({ employee: [], business: [] })));
const tab = ref<'business' | 'employee'>('business');
const headers = [
    { title: 'Name', key: 'name' },
    { title: 'Email', key: 'email' },
    { title: 'Mobile', key: 'mobile' },
    { title: 'Registered', key: 'date' },
    { title: 'Approved', key: 'validated' },
    { title: '', key: 'actions', sortable: false },
];

async function approve(kind: 'business' | 'employee', id: number) {
    try {
        await api(`/${kind}registration/validate/${id}`, { responseType: 'text' });
        message.value = { text: 'Approved. They can sign in now.', color: 'success' };
        await refresh();
    } catch {
        message.value = { text: 'The approval could not be saved.', color: 'error' };
    }
}
</script>

<template>
    <div>
        <h1 class="text-h4 mb-6">Registrations</h1>
        <v-tabs v-model="tab" class="mb-4">
            <v-tab value="business">Businesses</v-tab>
            <v-tab value="employee">Employees</v-tab>
        </v-tabs>
        <v-data-table :headers="headers" :items="data?.[tab] ?? []" item-value="id">
            <template #item.validated="{ item }">
                <v-chip :color="item.validated ? 'success' : 'warning'" size="small">{{ item.validated ? 'Approved' : 'Waiting' }}</v-chip>
            </template>
            <template #item.actions="{ item }">
                <v-btn v-if="!item.validated" size="small" color="primary" variant="tonal" @click="approve(tab, item.id)">Approve</v-btn>
            </template>
        </v-data-table>
        <BuilderMessage />
    </div>
</template>
