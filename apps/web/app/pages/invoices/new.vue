<script setup lang="ts">
import InvoiceEditor from '~/components/invoices/InvoiceEditor.vue';

definePageMeta({ layout: 'site', permission: 'invoices.manage' });
useSeoMeta({ title: 'New invoice', robots: 'noindex, nofollow' });
</script>

<template>
    <v-container class="py-8">
        <NuxtLink to="/invoices">Back to invoices</NuxtLink>
        <h1 class="text-h4 my-4">New invoice</h1>
        <InvoiceEditor @saved="(i) => navigateTo(`/invoices/${i.id}`)" />
    </v-container>
</template>
