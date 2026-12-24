<script setup lang="ts">
definePageMeta({ layout: 'builder', permission: 'invoices.manage' });

const api = useLaravel();
const { message } = useBuilder();
const { data } = await useAsyncData('builder:billing', () => api<Record<string, string>>('/api/billing'));
const form = reactive<Record<string, string>>({ ...(data.value ?? {}) });

async function save() {
    await ensureCsrfCookie();
    try {
        Object.assign(form, await api('/api/billing', { method: 'PUT', body: form }));
        message.value = { text: 'Billing details saved.', color: 'success' };
    } catch (e: any) {
        const errors = e?.data?.errors ? Object.values(e.data.errors).flat().join(' ') : null;
        message.value = { text: errors || 'The details could not be saved.', color: 'error' };
    }
}
</script>

<template>
    <div style="max-width: 900px">
        <h1 class="text-h4 mb-2">Billing details</h1>
        <p class="text-medium-emphasis mb-6">These go on every invoice you issue. Issued invoices keep the details they were issued with.</p>
        <v-row dense>
            <v-col cols="12" md="8"><v-text-field v-model="form.business_name" label="Business name (as registered)" variant="outlined" /></v-col>
            <v-col cols="12" md="4"><v-text-field v-model="form.invoice_prefix" label="Invoice number prefix" hint="Numbers look like PREFIX/2026-27/0001" persistent-hint variant="outlined" /></v-col>
            <v-col cols="12" md="6"><v-text-field v-model="form.gstin" label="GSTIN" variant="outlined" @update:model-value="(v: string) => /^\d{2}/.test(v) && (form.state_code = v.slice(0, 2))" /></v-col>
            <v-col cols="12" md="6"><v-text-field v-model="form.pan" label="PAN" variant="outlined" /></v-col>
            <v-col cols="12" md="6"><v-select v-model="form.state_code" :items="gstStateItems" label="State" variant="outlined" @update:model-value="(c: string) => (form.state = gstStateName(c))" /></v-col>
            <v-col cols="12" md="6"><v-text-field v-model="form.logo" label="Logo address (optional)" variant="outlined"><template #append-inner><MediaPicker @pick="(u: string) => (form.logo = u)" /></template></v-text-field></v-col>
            <v-col cols="12"><v-textarea v-model="form.address" label="Address" rows="3" auto-grow variant="outlined" /></v-col>
            <v-col cols="12" md="6"><v-text-field v-model="form.email" label="Billing email" variant="outlined" /></v-col>
            <v-col cols="12" md="6"><v-text-field v-model="form.phone" label="Phone" variant="outlined" /></v-col>
        </v-row>
        <h2 class="text-h6 mt-4 mb-2">Payment details</h2>
        <v-row dense>
            <v-col cols="12" md="6"><v-text-field v-model="form.account_name" label="Account name" variant="outlined" /></v-col>
            <v-col cols="12" md="6"><v-text-field v-model="form.bank_name" label="Bank" variant="outlined" /></v-col>
            <v-col cols="12" md="4"><v-text-field v-model="form.account_number" label="Account number" variant="outlined" /></v-col>
            <v-col cols="12" md="4"><v-text-field v-model="form.ifsc" label="IFSC" variant="outlined" /></v-col>
            <v-col cols="12" md="4"><v-text-field v-model="form.upi" label="UPI ID" variant="outlined" /></v-col>
            <v-col cols="12"><v-textarea v-model="form.terms" label="Default terms" rows="3" auto-grow variant="outlined" /></v-col>
        </v-row>
        <v-btn color="primary" size="large" @click="save">Save billing details</v-btn>
        <BuilderMessage />
    </div>
</template>
