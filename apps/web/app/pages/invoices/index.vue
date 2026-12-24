<script setup lang="ts">
definePageMeta({ layout: 'site', permission: ['invoices.view', 'own.invoices'] });
useSeoMeta({ title: 'Invoices', robots: 'noindex, nofollow' });

const api = useLaravel();
const { can } = await useMe();
const { data: invoices } = await useAsyncData('invoices', () => api<Invoice[]>('/api/invoices').catch(() => []));
const filter = ref('all');
const shown = computed(() => (invoices.value ?? []).filter((i) => filter.value === 'all' || i.status === filter.value));
const headers = [
    { title: 'Number', key: 'number' },
    { title: 'Customer', key: 'customer.name' },
    { title: 'Date', key: 'issue_date' },
    { title: 'Due', key: 'due_date' },
    { title: 'Status', key: 'status' },
    { title: 'Total', key: 'totals.total', align: 'end' as const },
];
</script>

<template>
    <v-container class="py-8">
        <div class="d-flex align-center flex-wrap ga-2 mb-6">
            <h1 class="text-h4">Invoices</h1>
            <v-spacer />
            <v-btn-toggle v-if="can('invoices.view')" v-model="filter" mandatory density="compact" variant="outlined">
                <v-btn value="all">All</v-btn>
                <v-btn value="draft">Drafts</v-btn>
                <v-btn value="issued">Unpaid</v-btn>
                <v-btn value="paid">Paid</v-btn>
                <v-btn value="void">Void</v-btn>
            </v-btn-toggle>
            <v-btn v-if="can('invoices.manage')" to="/invoices/new" color="primary" prepend-icon="mdi-plus">New invoice</v-btn>
        </div>
        <v-data-table :headers="headers" :items="shown" item-value="id" no-data-text="No invoices yet." hover @click:row="(_: any, { item }: any) => navigateTo(`/invoices/${item.id}`)">
            <template #item.number="{ item }"><NuxtLink :to="`/invoices/${item.id}`">{{ item.number || 'Draft' }}</NuxtLink></template>
            <template #item.status="{ item }"><v-chip :color="invoiceStatusColor(item.status)" size="small">{{ item.status === 'issued' ? 'unpaid' : item.status }}</v-chip></template>
            <template #item.totals.total="{ item }">{{ rupees(item.totals?.total) }}</template>
        </v-data-table>
    </v-container>
</template>
