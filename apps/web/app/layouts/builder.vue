<script setup lang="ts">
const api = useLaravel();
const { data: me } = await useAsyncData('builder:me', () => api<{ role: string | null; name: string | null }>('/api/builder/me'));

useHead({ title: 'Page builder', meta: [{ name: 'robots', content: 'noindex, nofollow' }] });

const nav = [
    { to: '/builder', title: 'Pages', icon: 'mdi-file-document-multiple-outline' },
    { to: '/builder/sections', title: 'Shared sections', icon: 'mdi-puzzle-outline' },
    { to: '/builder/templates', title: 'Templates', icon: 'mdi-view-dashboard-outline' },
    { to: '/builder/menus', title: 'Menus', icon: 'mdi-menu' },
    { to: '/builder/site', title: 'Site and SEO', icon: 'mdi-earth' },
    { to: '/builder/tickets', title: 'Support tickets', icon: 'mdi-lifebuoy' },
    { to: '/builder/registrations', title: 'Registrations', icon: 'mdi-account-check-outline' },
    { to: '/builder/products', title: 'Products', icon: 'mdi-package-variant' },
];
</script>

<template>
    <v-app>
        <template v-if="me?.role === 'admin'">
            <v-navigation-drawer permanent width="240">
                <v-list-item class="py-4" title="Page builder" :subtitle="me.name || 'Admin'" />
                <v-divider />
                <v-list nav density="comfortable">
                    <v-list-item v-for="item in nav" :key="item.to" :to="item.to" :prepend-icon="item.icon" :title="item.title" exact />
                </v-list>
                <template #append>
                    <v-list nav density="comfortable">
                        <v-list-item href="/" prepend-icon="mdi-open-in-new" title="View site" />
                        <v-list-item href="/logout" prepend-icon="mdi-logout" title="Sign out" />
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
                    <v-card-text>Sign in with an admin account to use the page builder.</v-card-text>
                    <v-card-actions><v-btn color="primary" variant="flat" href="/login">Sign in</v-btn></v-card-actions>
                </v-card>
            </v-container>
        </v-main>
    </v-app>
</template>
