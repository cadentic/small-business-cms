<script setup lang="ts">
const { me, can } = await useMe();

useHead({ title: 'Admin', meta: [{ name: 'robots', content: 'noindex, nofollow' }] });

const nav = [
    { to: '/admin', title: 'Dashboard', icon: 'mdi-view-dashboard-variant-outline', permission: 'dashboard.view' },
    { to: '/builder', title: 'Pages', icon: 'mdi-file-document-multiple-outline', permission: 'pages.edit' },
    { to: '/builder/sections', title: 'Shared sections', icon: 'mdi-puzzle-outline', permission: 'pages.edit' },
    { to: '/builder/templates', title: 'Templates', icon: 'mdi-view-dashboard-outline', permission: 'pages.edit' },
    { to: '/builder/menus', title: 'Menus', icon: 'mdi-menu', permission: 'menus.edit' },
    { to: '/builder/media', title: 'Images and videos', icon: 'mdi-image-multiple-outline', permission: 'media.upload' },
    { to: '/builder/site', title: 'Site and SEO', icon: 'mdi-earth', permission: 'site.edit' },
    { to: '/builder/legal', title: 'Legal pages', icon: 'mdi-scale-balance', permission: 'legal.edit' },
    { to: '/builder/tickets', title: 'Support tickets', icon: 'mdi-lifebuoy', permission: 'tickets.view' },
    { to: '/builder/enquiries', title: 'Enquiries', icon: 'mdi-email-outline', permission: 'enquiries.view' },
    { to: '/builder/whatsapp', title: 'WhatsApp choices', icon: 'mdi-whatsapp', permission: 'enquiries.view' },
    { to: '/builder/registrations', title: 'Registrations', icon: 'mdi-account-check-outline', permission: 'registrations.view' },
    { to: '/invoices', title: 'Invoices', icon: 'mdi-receipt-text-outline', permission: 'invoices.view' },
    { to: '/builder/products', title: 'Products', icon: 'mdi-package-variant', permission: 'invoices.manage' },
    { to: '/builder/billing', title: 'Billing details', icon: 'mdi-domain', permission: 'invoices.manage' },
    { to: '/builder/users', title: 'People and roles', icon: 'mdi-account-key-outline', permission: 'users.manage' },
    { to: '/builder/api-keys', title: 'API keys and MCP', icon: 'mdi-key-chain-variant', permission: 'api_keys.manage' },
];
const items = computed(() => nav.filter((n) => can(n.permission)));
</script>

<template>
    <v-app>
        <template v-if="me?.staff">
            <v-navigation-drawer permanent width="240">
                <v-list-item class="py-4" title="Admin" :subtitle="me.name || me.email || 'Signed in'" />
                <v-divider />
                <v-list nav density="comfortable">
                    <v-list-item v-for="item in items" :key="item.to" :to="item.to" :prepend-icon="item.icon" :title="item.title" exact />
                </v-list>
                <template #append>
                    <v-list nav density="comfortable">
                        <v-list-item href="/" prepend-icon="mdi-open-in-new" title="View site" />
                        <v-list-item prepend-icon="mdi-logout" title="Sign out" @click="signOut" />
                    </v-list>
                </template>
            </v-navigation-drawer>
            <v-main>
                <v-container fluid class="pa-6">
                    <slot />
                </v-container>
            </v-main>
        </template>
        <v-main v-else>
            <v-container class="py-16" style="max-width: 520px">
                <v-card class="pa-6">
                    <v-card-title>Admins only</v-card-title>
                    <v-card-text>Sign in with a staff account to open the admin screens.</v-card-text>
                    <v-card-actions><v-btn color="primary" variant="flat" href="/login">Sign in</v-btn></v-card-actions>
                </v-card>
            </v-container>
        </v-main>
    </v-app>
</template>
