<script setup lang="ts">
definePageMeta({ layout: 'builder', permission: 'dashboard.view' });

type Dashboard = {
    counts: Record<string, number>;
    invoice_total: number;
    recent: { pages: any[]; tickets: any[]; waiting: any[]; enquiries: any[] };
};

const api = useLaravel();
const { can } = await useMe();
const { data } = await useAsyncData('admin:dashboard', () => api<Dashboard>('/api/builder/dashboard').catch(() => null));
const { data: transactions } = await useAsyncData('admin:transactions', () => (can('transactions.view') ? api<any[]>('/api/builder/transactions').catch(() => []) : Promise.resolve([])));

const c = computed(() => data.value?.counts ?? {});
const cards = computed(() =>
    [
        { title: 'Pages', value: c.value.pages, note: c.value.drafts ? `${c.value.drafts} drafts` : 'All published', icon: 'mdi-file-document-multiple-outline', to: '/builder', permission: 'pages.edit' },
        { title: 'Shared sections', value: c.value.sections, note: `${c.value.menus ?? 0} menus`, icon: 'mdi-puzzle-outline', to: '/builder/sections', permission: 'pages.edit' },
        { title: 'Support tickets', value: c.value.tickets, note: `${c.value.open_tickets ?? 0} open`, icon: 'mdi-lifebuoy', to: '/builder/tickets', permission: 'tickets.view' },
        { title: 'Registrations', value: c.value.registrations, note: `${c.value.waiting ?? 0} waiting for approval`, icon: 'mdi-account-check-outline', to: '/builder/registrations', permission: 'registrations.view' },
        { title: 'Invoices', value: c.value.invoices, note: `Total ${(data.value?.invoice_total ?? 0).toLocaleString()}`, icon: 'mdi-receipt-text-outline', to: '/allinvoices', permission: 'invoices.view' },
        { title: 'Enquiries', value: c.value.enquiries, note: `${c.value.new_enquiries ?? 0} new`, icon: 'mdi-email-outline', to: '/builder/enquiries', permission: 'enquiries.view' },
    ].filter((card) => can(card.permission)),
);

const txHeaders = [
    { title: 'Date', key: 'date' },
    { title: 'Type', key: 'type' },
    { title: 'User', key: 'user' },
    { title: 'Project', key: 'project' },
    { title: 'Amount', key: 'amount', align: 'end' as const },
];
</script>

<template>
    <div>
        <h1 class="text-h4 mb-6">Dashboard</h1>
        <v-alert v-if="!data" type="warning" variant="tonal" class="mb-6">The dashboard could not be loaded.</v-alert>
        <v-row>
            <v-col v-for="card in cards" :key="card.title" cols="12" sm="6" lg="4">
                <v-card :to="card.to" class="pa-2" variant="outlined">
                    <v-card-item :prepend-icon="card.icon" :title="card.title" :subtitle="card.note">
                        <template #append><span class="text-h4">{{ card.value ?? 0 }}</span></template>
                    </v-card-item>
                </v-card>
            </v-col>
        </v-row>

        <v-row class="mt-2">
            <v-col v-if="can('registrations.view')" cols="12" md="6">
                <v-card variant="outlined">
                    <v-card-title>Waiting for approval</v-card-title>
                    <v-list density="compact">
                        <v-list-item v-for="u in data?.recent.waiting ?? []" :key="u.email" :title="u.name" :subtitle="u.email" to="/builder/registrations" />
                        <v-list-item v-if="!data?.recent.waiting?.length" title="Nobody is waiting." />
                    </v-list>
                </v-card>
            </v-col>
            <v-col v-if="can('tickets.view')" cols="12" md="6">
                <v-card variant="outlined">
                    <v-card-title>Latest support tickets</v-card-title>
                    <v-list density="compact">
                        <v-list-item v-for="t in data?.recent.tickets ?? []" :key="t.number" :title="t.subject || `Ticket ${t.number}`" :subtitle="t.status" :to="`/builder/tickets?open=${t.number}`" />
                        <v-list-item v-if="!data?.recent.tickets?.length" title="No tickets yet." />
                    </v-list>
                </v-card>
            </v-col>
            <v-col v-if="can('enquiries.view')" cols="12" md="6">
                <v-card variant="outlined">
                    <v-card-title>Latest enquiries</v-card-title>
                    <v-list density="compact">
                        <v-list-item v-for="(e, i) in data?.recent.enquiries ?? []" :key="i" :title="e.name" :subtitle="`${e.email} · ${e.date}`" to="/builder/enquiries" />
                        <v-list-item v-if="!data?.recent.enquiries?.length" title="No enquiries yet." />
                    </v-list>
                </v-card>
            </v-col>
            <v-col v-if="can('pages.edit')" cols="12" md="6">
                <v-card variant="outlined">
                    <v-card-title>Recently edited pages</v-card-title>
                    <v-list density="compact">
                        <v-list-item
                            v-for="p in data?.recent.pages ?? []"
                            :key="`${p.template}/${p.name}`"
                            :title="p.title"
                            :subtitle="`${p.template} · ${p.status}`"
                            :to="`/builder/pages/${p.template}/${p.name}`"
                        />
                    </v-list>
                </v-card>
            </v-col>
        </v-row>

        <template v-if="can('transactions.view')">
        <h2 class="text-h5 mt-8 mb-4">Transaction history</h2>
        <v-data-table :headers="txHeaders" :items="transactions ?? []" density="compact">
            <template #item.amount="{ item }">{{ item.currency }} {{ Number(item.amount).toLocaleString() }}</template>
        </v-data-table>
        </template>
    </div>
</template>
