<script setup lang="ts">
definePageMeta({ layout: 'site' });

type Ticket = { ticket_number: string | number; subject: string; status: string; created_date: string; closed_date: string };
const { data: content } = await useContent<{ title?: string; listTitle?: string; tickets?: Ticket[] }>('contact-us-history.json', {});
useSeoMeta({ title: content.value.title || 'My tickets', robots: 'noindex' });

const search = ref('');
const headers = [
    { title: 'Ticket', key: 'ticket_number' },
    { title: 'Subject', key: 'subject' },
    { title: 'Status', key: 'status' },
    { title: 'Created', key: 'created_date' },
    { title: 'Closed', key: 'closed_date' },
];
</script>

<template>
    <v-container class="py-12">
        <div class="d-flex align-center mb-6">
            <h1 class="text-h4">{{ content.title || 'My tickets' }}</h1>
            <v-spacer />
            <v-btn to="/contact-us" color="primary" prepend-icon="mdi-plus">New ticket</v-btn>
        </div>
        <v-card>
            <v-card-title class="d-flex align-center">
                {{ content.listTitle || 'List of tickets' }}
                <v-spacer />
                <v-text-field v-model="search" label="Search" prepend-inner-icon="mdi-magnify" density="compact" hide-details variant="outlined" style="max-width: 280px" />
            </v-card-title>
            <v-data-table :headers="headers" :items="content.tickets ?? []" :search="search" item-value="ticket_number">
                <template #item.ticket_number="{ item }">
                    <NuxtLink :to="`/contact/${item.ticket_number}`">{{ item.ticket_number }}</NuxtLink>
                </template>
            </v-data-table>
        </v-card>
    </v-container>
</template>
