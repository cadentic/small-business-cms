<script setup lang="ts">
/**
 * The invoice form for staff with "invoices.manage". The totals shown here are a preview;
 * Laravel works them out again when the draft is saved, and those are the ones kept.
 */
const props = defineProps<{ invoice?: Invoice | null }>();
const emit = defineEmits<{ saved: [invoice: Invoice] }>();

const api = useLaravel();
const { data: seller } = await useAsyncData('billing:seller', () => api<Record<string, string>>('/api/billing').catch(() => ({}) as Record<string, string>));
const { data: products } = await useAsyncData('billing:products', () => api<any[]>('/api/products').catch(() => []));
const { data: customers } = await useAsyncData('billing:customers', () => api<any[]>('/api/invoice-customers').catch(() => []));

const blankLine = (): InvoiceLine => ({ description: '', hsn_sac: '', quantity: 1, unit: '', unit_price: 0, gst_rate: 18 });
const form = reactive({
    customer: { ref: '', name: '', email: '', gstin: '', address: '', state: '', state_code: '', ...(props.invoice?.customer ?? {}) } as InvoiceCustomer,
    place_of_supply: props.invoice?.place_of_supply ?? '',
    issue_date: props.invoice?.issue_date ?? '',
    due_date: props.invoice?.due_date ?? '',
    items: (props.invoice?.items?.length ? props.invoice.items.map((i) => ({ ...i })) : [blankLine()]) as InvoiceLine[],
    notes: props.invoice?.notes ?? '',
    terms: props.invoice?.terms ?? seller.value?.terms ?? '',
});
const error = ref('');
const busy = ref(false);

const customerItems = computed(() => (customers.value ?? []).map((c) => ({ value: c.ref, title: `${c.businessName || c.name} (${c.email})` })));
function pickCustomer(ref: string | null) {
    const c = (customers.value ?? []).find((x) => x.ref === ref);
    form.customer.ref = ref ?? '';
    if (c) {
        form.customer.name = c.businessName || c.name;
        form.customer.email = c.email;
        form.customer.gstin = (c.taxNumber || '').toUpperCase();
        form.customer.address = [c.street, c.city, c.country].filter(Boolean).join(', ') + (c.pin ? ` - ${c.pin}` : '');
        if (/^\d{2}/.test(form.customer.gstin)) form.customer.state_code = form.customer.gstin.slice(0, 2);
    }
}
watch(() => form.customer.state_code, (code) => {
    form.customer.state = gstStateName(code) || form.customer.state;
    if (!form.place_of_supply) form.place_of_supply = code;
});

function pickProduct(line: InvoiceLine, name: string | null) {
    const p = (products.value ?? []).find((x) => x.name === name);
    line.description = name ?? '';
    if (p) Object.assign(line, { hsn_sac: p.hsn_sac, unit_price: p.unit_price, gst_rate: p.gst_rate, unit: p.unit });
}

const intraState = computed(() => !!seller.value?.state_code && (form.place_of_supply || form.customer.state_code) === seller.value.state_code);
const preview = computed(() => {
    let taxable = 0, tax = 0;
    for (const l of form.items) {
        const t = Math.round((Number(l.quantity) || 0) * (Number(l.unit_price) || 0) * 100) / 100;
        taxable += t;
        tax += Math.round(t * (Number(l.gst_rate) || 0)) / 100;
    }
    return { taxable, tax, total: taxable + tax };
});

async function save() {
    busy.value = true;
    error.value = '';
    try {
        await ensureCsrfCookie();
        const saved = props.invoice
            ? await api<Invoice>(`/api/invoices/${props.invoice.id}`, { method: 'PUT', body: form })
            : await api<Invoice>('/api/invoices', { method: 'POST', body: form });
        emit('saved', saved);
    } catch (e: any) {
        const errors = e?.data?.errors ? Object.values(e.data.errors).flat().join(' ') : null;
        error.value = errors || e?.data?.message || 'The invoice could not be saved.';
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <div>
        <v-alert v-if="!seller?.business_name" type="warning" variant="tonal" class="mb-4">
            Add your business name, GSTIN and address on <NuxtLink to="/builder/billing">Billing details</NuxtLink> before you issue invoices.
        </v-alert>
        <v-row>
            <v-col cols="12" md="7">
                <v-card class="pa-4 mb-4" variant="outlined">
                    <h2 class="text-h6 mb-3">Customer</h2>
                    <v-autocomplete :model-value="form.customer.ref || null" :items="customerItems" label="Customer account (optional)" clearable variant="outlined" density="compact" @update:model-value="pickCustomer" />
                    <v-row dense>
                        <v-col cols="12" sm="6"><v-text-field v-model="form.customer.name" label="Name" variant="outlined" density="compact" /></v-col>
                        <v-col cols="12" sm="6"><v-text-field v-model="form.customer.email" label="Email" type="email" variant="outlined" density="compact" /></v-col>
                        <v-col cols="12" sm="6"><v-text-field v-model="form.customer.gstin" label="GSTIN (if registered)" variant="outlined" density="compact" @update:model-value="(v: string) => /^\d{2}/.test(v) && (form.customer.state_code = v.slice(0, 2))" /></v-col>
                        <v-col cols="12" sm="6"><v-select v-model="form.customer.state_code" :items="gstStateItems" label="Customer's state" variant="outlined" density="compact" /></v-col>
                        <v-col cols="12"><v-textarea v-model="form.customer.address" label="Billing address" rows="2" auto-grow variant="outlined" density="compact" /></v-col>
                    </v-row>
                </v-card>
            </v-col>
            <v-col cols="12" md="5">
                <v-card class="pa-4 mb-4" variant="outlined">
                    <h2 class="text-h6 mb-3">Dates and supply</h2>
                    <v-text-field v-model="form.issue_date" type="date" label="Invoice date (today if empty)" variant="outlined" density="compact" />
                    <v-text-field v-model="form.due_date" type="date" label="Due date" variant="outlined" density="compact" />
                    <v-select v-model="form.place_of_supply" :items="gstStateItems" label="Place of supply" variant="outlined" density="compact" />
                    <p class="text-caption">{{ intraState ? 'Same state as you: CGST and SGST.' : 'Another state: IGST.' }}</p>
                </v-card>
            </v-col>
        </v-row>

        <v-card class="pa-4 mb-4" variant="outlined">
            <h2 class="text-h6 mb-3">Items</h2>
            <v-row v-for="(line, i) in form.items" :key="i" dense align="center">
                <v-col cols="12" md="4">
                    <v-combobox :model-value="line.description" :items="(products ?? []).map((p) => p.name)" label="Description" variant="outlined" density="compact" hide-details @update:model-value="(v: string) => pickProduct(line, v)" />
                </v-col>
                <v-col cols="6" md="2"><v-text-field v-model="line.hsn_sac" label="HSN/SAC" variant="outlined" density="compact" hide-details /></v-col>
                <v-col cols="6" md="1"><v-text-field v-model.number="line.quantity" type="number" min="0" label="Qty" variant="outlined" density="compact" hide-details /></v-col>
                <v-col cols="6" md="2"><v-text-field v-model.number="line.unit_price" type="number" min="0" label="Rate" prefix="₹" variant="outlined" density="compact" hide-details /></v-col>
                <v-col cols="4" md="2"><v-select v-model="line.gst_rate" :items="[0, 0.25, 3, 5, 12, 18, 28]" label="GST %" variant="outlined" density="compact" hide-details /></v-col>
                <v-col cols="2" md="1"><v-btn icon="mdi-delete-outline" variant="text" size="small" aria-label="Remove item" @click="form.items.splice(i, 1)" /></v-col>
            </v-row>
            <v-btn class="mt-3" prepend-icon="mdi-plus" variant="tonal" @click="form.items.push(blankLine())">Add item</v-btn>
            <div class="text-right mt-4">
                <div>Taxable value: {{ rupees(preview.taxable) }}</div>
                <div>GST: {{ rupees(preview.tax) }}</div>
                <div class="text-h6">Total: {{ rupees(preview.total) }}</div>
            </div>
        </v-card>

        <v-row>
            <v-col cols="12" md="6"><v-textarea v-model="form.notes" label="Notes for the customer" rows="2" auto-grow variant="outlined" /></v-col>
            <v-col cols="12" md="6"><v-textarea v-model="form.terms" label="Terms" rows="2" auto-grow variant="outlined" /></v-col>
        </v-row>
        <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-4">{{ error }}</v-alert>
        <v-btn color="primary" size="large" prepend-icon="mdi-content-save" :loading="busy" @click="save">Save draft</v-btn>
    </div>
</template>
