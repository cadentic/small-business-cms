<script setup lang="ts">
definePageMeta({ layout: 'site', permission: 'invoices.manage' });
useSeoMeta({ title: 'New invoice', robots: 'noindex' });

const role = await useSignedIn();
const api = useLaravel();
const { data: products } = await useAsyncData('products', () => (role.value ? api<string[]>('/products/all').catch(() => []) : Promise.resolve([])));

type Item = { description: string; rate: number; quantity: number; total: number };
const blank = () => ({
    tax: 0,
    invoice_no: '',
    description: '',
    billing_detail: { customer: '', issued_date: '', expiry_date: '', billing_address: '', shipping_address: '', place_of_supply: '' },
    customer_notes: '',
    terms_and_conditions: '',
});
const detail = reactive(blank());
const items = ref<Item[]>([]);
const saved = ref(false);
const error = ref('');
const required = [(v: string) => !!v || 'This field is required', (v: string) => !v || v.length <= 100 || 'Use 100 characters or fewer'];

const lineTotal = (i: Item) => (Number(i.rate) || 0) * (Number(i.quantity) || 0);
const total = computed(() => {
    const sum = items.value.reduce((s, i) => s + lineTotal(i), 0);
    return Math.round((sum + (sum * (Number(detail.tax) || 0)) / 100) * 100) / 100;
});

function addItem() {
    items.value.push({ description: '', rate: 0, quantity: 1, total: 0 });
}

function clear() {
    Object.assign(detail, blank());
    items.value = [];
}

onMounted(ensureCsrfCookie);

async function save() {
    error.value = '';
    saved.value = false;
    try {
        await ensureCsrfCookie();
        const lines = items.value.map((i) => ({ ...i, total: lineTotal(i) }));
        await api('/invoice/create', { method: 'POST', body: { data: { invoice_detail: detail, items: lines, total_amount: total.value } } });
        saved.value = true;
    } catch {
        error.value = 'The invoice could not be saved.';
    }
}
</script>

<template>
    <SignInNeeded v-if="!role" />
    <v-container v-else class="py-8">
        <v-alert v-if="saved" type="success" variant="tonal" class="mb-4">Invoice saved. <NuxtLink to="/allinvoices">See all invoices</NuxtLink></v-alert>
        <v-row>
            <v-col cols="12" md="8">
                <v-card class="pa-5">
                    <h1 class="text-h5 mb-4">New invoice</h1>
                    <v-text-field v-model="detail.invoice_no" :rules="required" label="Invoice number" variant="outlined" />
                    <v-textarea v-model="detail.description" label="Brief description or summary" rows="2" auto-grow variant="outlined" />
                    <v-row>
                        <v-col cols="12" sm="6">
                            <v-text-field v-model="detail.billing_detail.customer" :rules="required" label="Customer" variant="outlined" />
                            <v-text-field v-model="detail.billing_detail.issued_date" type="date" label="Issued date" variant="outlined" />
                            <v-text-field v-model="detail.billing_detail.expiry_date" type="date" label="Expiry date" variant="outlined" />
                        </v-col>
                        <v-col cols="12" sm="6">
                            <v-text-field v-model="detail.billing_detail.billing_address" :rules="required" label="Billing address" variant="outlined" />
                            <v-text-field v-model="detail.billing_detail.shipping_address" :rules="required" label="Shipping address" variant="outlined" />
                            <v-text-field v-model="detail.billing_detail.place_of_supply" :rules="required" label="Place of supply" variant="outlined" />
                            <v-text-field v-model.number="detail.tax" type="number" label="Tax in %" variant="outlined" />
                        </v-col>
                    </v-row>
                    <v-table>
                        <thead><tr><th>Description</th><th>Rate per item</th><th>Quantity</th><th>Total</th><th /></tr></thead>
                        <tbody>
                            <tr v-for="(item, i) in items" :key="i">
                                <td><v-combobox v-model="item.description" :items="products ?? []" density="compact" hide-details variant="underlined" /></td>
                                <td><v-text-field v-model.number="item.rate" type="number" density="compact" hide-details variant="underlined" /></td>
                                <td><v-text-field v-model.number="item.quantity" type="number" density="compact" hide-details variant="underlined" /></td>
                                <td>{{ lineTotal(item) }}</td>
                                <td><v-btn icon="mdi-delete" variant="text" color="error" size="small" aria-label="Remove item" @click="items.splice(i, 1)" /></td>
                            </tr>
                        </tbody>
                    </v-table>
                    <v-btn variant="text" color="primary" prepend-icon="mdi-plus" @click="addItem">Add item</v-btn>
                    <h2 class="text-h6 text-right my-4">Total amount: {{ total }}</h2>
                    <v-textarea v-model="detail.customer_notes" label="Customer notes" rows="2" auto-grow variant="outlined" />
                    <v-textarea v-model="detail.terms_and_conditions" label="Terms and conditions" rows="2" auto-grow variant="outlined" />
                </v-card>
            </v-col>
            <v-col cols="12" md="4">
                <v-alert v-if="error" type="error" variant="tonal" class="mb-4">{{ error }}</v-alert>
                <v-btn block size="large" color="primary" prepend-icon="mdi-content-save" class="mb-2" @click="save">Save invoice</v-btn>
                <v-btn block size="large" prepend-icon="mdi-close" @click="clear">Clear the form</v-btn>
            </v-col>
        </v-row>
    </v-container>
</template>
