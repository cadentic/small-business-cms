<script setup lang="ts">
definePageMeta({ layout: 'site', permission: ['invoices.view', 'own.invoices'] });
useSeoMeta({ title: 'Invoices', robots: 'noindex' });

const role = await useSignedIn();
const api = useLaravel();
const { data: invoices } = await useAsyncData('invoices', () => (role.value ? api<any[]>('/invoices/all').then((l) => [...l].reverse()).catch(() => []) : Promise.resolve([])));
const open = ref<any | null>(null);
</script>

<template>
    <SignInNeeded v-if="!role" />
    <v-container v-else class="py-8">
        <div class="d-flex align-center mb-6">
            <h1 class="text-h4">Invoices</h1>
            <v-spacer />
            <v-btn to="/createinvoice" color="primary" prepend-icon="mdi-plus">New invoice</v-btn>
        </div>
        <v-row>
            <v-col cols="12" md="5">
                <v-list border rounded>
                    <v-list-item
                        v-for="(inv, i) in invoices ?? []"
                        :key="i"
                        :title="`Invoice ${inv.invoice_detail?.invoice_no ?? ''}`"
                        :subtitle="`${inv.invoice_detail?.billing_detail?.customer ?? ''} · ${inv.invoice_detail?.billing_detail?.issued_date ?? ''}`"
                        :active="open === inv"
                        @click="open = inv"
                    />
                    <v-list-item v-if="!invoices?.length" title="No invoices yet." />
                </v-list>
            </v-col>
            <v-col v-if="open" cols="12" md="7">
                <v-card class="pa-4">
                    <h2 class="text-h6 mb-2">Invoice {{ open.invoice_detail?.invoice_no }}</h2>
                    <p>{{ open.invoice_detail?.description }}</p>
                    <p>Billing to: {{ open.invoice_detail?.billing_detail?.customer }}</p>
                    <p>Issued: {{ open.invoice_detail?.billing_detail?.issued_date }} · Expires: {{ open.invoice_detail?.billing_detail?.expiry_date }}</p>
                    <p>Billing address: {{ open.invoice_detail?.billing_detail?.billing_address }}</p>
                    <p>Shipping address: {{ open.invoice_detail?.billing_detail?.shipping_address }}</p>
                    <p>Place of supply: {{ open.invoice_detail?.billing_detail?.place_of_supply }}</p>
                    <v-table class="my-4">
                        <thead><tr><th>Description</th><th>Rate</th><th>Quantity</th><th>Total</th></tr></thead>
                        <tbody>
                            <tr v-for="(a, j) in open.items ?? []" :key="j"><td>{{ a.description }}</td><td>{{ a.rate }}</td><td>{{ a.quantity }}</td><td>{{ a.total }}</td></tr>
                        </tbody>
                    </v-table>
                    <p class="text-h6">Total amount: {{ open.total_amount }}</p>
                    <p>Customer notes: {{ open.invoice_detail?.customer_notes }}</p>
                    <p>Terms and conditions: {{ open.invoice_detail?.terms_and_conditions }}</p>
                </v-card>
            </v-col>
        </v-row>
    </v-container>
</template>
