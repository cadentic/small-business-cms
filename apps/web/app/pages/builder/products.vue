<script setup lang="ts">
definePageMeta({ layout: 'builder', permission: 'invoices.manage' });

type Product = { id?: string; name: string; hsn_sac: string; unit_price: number; gst_rate: number; unit: string };

const api = useLaravel();
const { message } = useBuilder();
const { data: products, refresh } = await useAsyncData('builder:products', () => api<Product[]>('/api/products').catch(() => []));
const editing = ref<Product | null>(null);

async function save() {
    if (!editing.value) return;
    await ensureCsrfCookie();
    try {
        const p = editing.value;
        await api(p.id ? `/api/products/${p.id}` : '/api/products', { method: p.id ? 'PUT' : 'POST', body: p });
        editing.value = null;
        message.value = { text: 'Product saved.', color: 'success' };
        await refresh();
    } catch (e: any) {
        const errors = e?.data?.errors ? Object.values(e.data.errors).flat().join(' ') : null;
        message.value = { text: errors || 'The product could not be saved.', color: 'error' };
    }
}

async function remove(p: Product) {
    if (!p.id || !window.confirm(`Delete ${p.name}?`)) return;
    await ensureCsrfCookie();
    await api(`/api/products/${p.id}`, { method: 'DELETE' });
    await refresh();
}
</script>

<template>
    <div>
        <div class="d-flex align-center mb-2">
            <h1 class="text-h4">Products and services</h1>
            <v-spacer />
            <v-btn color="primary" prepend-icon="mdi-plus" @click="editing = { name: '', hsn_sac: '', unit_price: 0, gst_rate: 18, unit: '' }">Add</v-btn>
        </div>
        <p class="mb-6 text-medium-emphasis">Picking one on an invoice fills in its price, GST rate and HSN or SAC code.</p>
        <v-table>
            <thead><tr><th>Name</th><th>HSN/SAC</th><th class="text-right">Price</th><th class="text-right">GST</th><th /></tr></thead>
            <tbody>
                <tr v-for="p in products ?? []" :key="p.id">
                    <td>{{ p.name }}</td><td>{{ p.hsn_sac }}</td><td class="text-right">{{ rupees(p.unit_price) }}<span v-if="p.unit"> / {{ p.unit }}</span></td><td class="text-right">{{ p.gst_rate }}%</td>
                    <td class="text-right"><v-btn icon="mdi-pencil" size="small" variant="text" aria-label="Edit" @click="editing = { ...p }" /><v-btn icon="mdi-delete-outline" size="small" variant="text" aria-label="Delete" @click="remove(p)" /></td>
                </tr>
                <tr v-if="!products?.length"><td colspan="5">No products yet.</td></tr>
            </tbody>
        </v-table>
        <v-dialog :model-value="!!editing" max-width="520" @update:model-value="(v: boolean) => !v && (editing = null)">
            <v-card v-if="editing" :title="editing.id ? 'Edit product' : 'New product'">
                <v-card-text>
                    <v-text-field v-model="editing.name" label="Name" variant="outlined" />
                    <v-text-field v-model="editing.hsn_sac" label="HSN or SAC code" variant="outlined" />
                    <v-row dense>
                        <v-col cols="6"><v-text-field v-model.number="editing.unit_price" type="number" min="0" label="Price before GST" prefix="₹" variant="outlined" /></v-col>
                        <v-col cols="3"><v-select v-model="editing.gst_rate" :items="[0, 0.25, 3, 5, 12, 18, 28]" label="GST %" variant="outlined" /></v-col>
                        <v-col cols="3"><v-text-field v-model="editing.unit" label="Unit" placeholder="hr, nos" variant="outlined" /></v-col>
                    </v-row>
                </v-card-text>
                <v-card-actions><v-spacer /><v-btn @click="editing = null">Cancel</v-btn><v-btn color="primary" variant="flat" @click="save">Save</v-btn></v-card-actions>
            </v-card>
        </v-dialog>
        <BuilderMessage />
    </div>
</template>
