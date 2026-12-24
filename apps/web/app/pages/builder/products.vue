<script setup lang="ts">
definePageMeta({ layout: 'builder', permission: 'invoices.manage' });

const api = useLaravel();
const { message } = useBuilder();
const { data: products, refresh } = await useAsyncData('builder:products', () => api<string[]>('/products/all').catch(() => []));
const name = ref('');

async function add() {
    await ensureCsrfCookie();
    try {
        await api('/product/add', { method: 'POST', body: { name: name.value } });
        name.value = '';
        await refresh();
        message.value = { text: 'Product added.', color: 'success' };
    } catch {
        message.value = { text: 'The product could not be added.', color: 'error' };
    }
}
</script>

<template>
    <div>
        <h1 class="text-h4 mb-2">Products</h1>
        <p class="mb-6 text-medium-emphasis">These are offered as items on new invoices.</p>
        <v-card class="pa-4" max-width="560">
            <div class="d-flex ga-2">
                <v-text-field v-model="name" label="New product" variant="outlined" density="compact" @keyup.enter="name && add()" />
                <v-btn color="primary" variant="flat" :disabled="!name" @click="add">Add</v-btn>
            </div>
            <v-list>
                <v-list-item v-for="(p, i) in products ?? []" :key="i" :title="p" prepend-icon="mdi-package-variant" />
            </v-list>
        </v-card>
        <BuilderMessage />
    </div>
</template>
