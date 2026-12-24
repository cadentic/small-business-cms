<script setup lang="ts">
definePageMeta({ layout: 'site', permission: 'own.account' });
useSeoMeta({ title: 'Your account', robots: 'noindex, nofollow' });

type Account = {
    role: string | null;
    name?: string;
    email?: string;
    kind?: 'employee' | 'business';
    account?: Record<string, any>;
    project?: Record<string, any> | null;
};

const role = await useSignedIn();
const api = useLaravel();
const { data } = await useAsyncData('account', () => (role.value ? api<Account>('/api/account').catch(() => null) : Promise.resolve(null)));

if (role.value === 'admin') {
    await navigateTo('/admin');
}

const a = computed(() => data.value?.account ?? {});
const label = (key: string) => key.replace(/([a-z])([A-Z])/g, '$1 $2').replace(/[_-]+/g, ' ').replace(/^\w/, (c) => c.toUpperCase());
const hidden = ['id', 'role', 'validated', 'name', 'email', 'mobile', 'date', 'file', 'image'];
const details = computed(() => Object.entries(a.value).filter(([k, v]) => !hidden.includes(k) && v !== null && v !== '' && typeof v !== 'object'));
const projectDetails = computed(() => Object.entries(data.value?.project ?? {}).filter(([k, v]) => k !== 'id' && v !== null && v !== '' && typeof v !== 'object'));
const projectForm = computed(() => (data.value?.kind === 'business' ? '/businessproject' : '/employeeproject'));
</script>

<template>
    <SignInNeeded v-if="!role" />
    <v-container v-else class="py-8" style="max-width: 960px">
        <h1 class="text-h4 mb-1">Hello{{ a.name ? `, ${a.name}` : '' }}</h1>
        <p class="text-medium-emphasis mb-6">{{ data?.kind === 'business' ? 'Business account' : 'Employee account' }}</p>

        <v-alert v-if="data?.account && a.validated !== true" type="info" variant="tonal" class="mb-6">
            Your registration is waiting for approval.
        </v-alert>

        <v-row>
            <v-col cols="12" md="6">
                <v-card variant="outlined" class="pa-2">
                    <v-card-title>Your details</v-card-title>
                    <v-list density="compact">
                        <v-list-item title="Email" :subtitle="a.email || data?.email" />
                        <v-list-item v-if="a.mobile" title="Mobile" :subtitle="a.mobile" />
                        <v-list-item v-if="a.date" title="Registered" :subtitle="a.date" />
                        <v-list-item v-for="[k, v] in details" :key="k" :title="label(k)" :subtitle="String(v)" />
                    </v-list>
                </v-card>
            </v-col>
            <v-col cols="12" md="6">
                <v-card variant="outlined" class="pa-2 mb-4">
                    <v-card-title>Project</v-card-title>
                    <v-list v-if="projectDetails.length" density="compact">
                        <v-list-item v-for="[k, v] in projectDetails" :key="k" :title="label(k)" :subtitle="String(v)" />
                    </v-list>
                    <v-card-text v-else>No project details yet.</v-card-text>
                    <v-card-actions><v-btn :to="projectForm" variant="tonal">{{ projectDetails.length ? 'Update project' : 'Add project details' }}</v-btn></v-card-actions>
                </v-card>
                <v-card variant="outlined" class="pa-2">
                    <v-card-title>Invoices and support</v-card-title>
                    <v-list density="compact">
                        <v-list-item to="/allinvoices" prepend-icon="mdi-receipt-text-outline" title="Your invoices" />
                        <v-list-item to="/createinvoice" prepend-icon="mdi-plus" title="New invoice" />
                        <v-list-item to="/contact" prepend-icon="mdi-lifebuoy" title="Support tickets" />
                        <v-list-item href="/logout" prepend-icon="mdi-logout" title="Sign out" />
                    </v-list>
                </v-card>
            </v-col>
        </v-row>
    </v-container>
</template>
