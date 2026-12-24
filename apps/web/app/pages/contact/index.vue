<script setup lang="ts">
definePageMeta({ layout: 'site' });

const { data: content } = await useContent<{ title?: string; listTitle?: string }>('contact-us-history.json', {});
useSeoMeta({ title: content.value.title || 'My tickets', robots: 'noindex' });

const { me, can } = await useMe();
const api = useLaravel();
const { data: tickets } = await useAsyncData('my-tickets', () => (can(['own.tickets', 'tickets.view']) ? api<TicketSummary[]>('/api/tickets').catch(() => []) : Promise.resolve([])));

const search = ref('');
const headers = [
    { title: 'Ticket', key: 'number' },
    { title: 'Subject', key: 'subject' },
    { title: 'Status', key: 'status' },
    { title: 'Opened', key: 'created_at' },
    { title: 'Last change', key: 'updated_at' },
];
</script>

<template>
    <v-container class="py-12">
        <div class="d-flex align-center mb-6">
            <h1 class="text-h4">{{ content.title || 'My tickets' }}</h1>
            <v-spacer />
            <v-btn to="/contact-us" color="primary" prepend-icon="mdi-plus">New ticket</v-btn>
        </div>
        <v-alert v-if="!me?.role" type="info" variant="tonal" class="mb-6">
            <NuxtLink to="/login?next=/contact">Sign in</NuxtLink> to see your tickets. If you opened a ticket without an account, use the link in the email we sent you.
        </v-alert>
        <v-card v-else>
            <v-card-title class="d-flex align-center">
                {{ content.listTitle || 'List of tickets' }}
                <v-spacer />
                <v-text-field v-model="search" label="Search" prepend-inner-icon="mdi-magnify" density="compact" hide-details variant="outlined" style="max-width: 280px" />
            </v-card-title>
            <v-data-table :headers="headers" :items="tickets ?? []" :search="search" item-value="number" no-data-text="No tickets yet.">
                <template #item.number="{ item }"><NuxtLink :to="`/contact/${item.number}`">{{ item.number }}</NuxtLink></template>
                <template #item.status="{ item }"><v-chip :color="statusColor(item.status)" size="small">{{ item.status }}</v-chip></template>
                <template #item.created_at="{ item }">{{ when(item.created_at) }}</template>
                <template #item.updated_at="{ item }">{{ when(item.updated_at) }}</template>
            </v-data-table>
        </v-card>
    </v-container>
</template>
