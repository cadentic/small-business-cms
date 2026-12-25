<script setup lang="ts">
import { useDisplay } from 'vuetify';

const { me, can } = await useMe();
const route = useRoute();
const { mdAndUp } = useDisplay();

useHead({ meta: [{ name: 'robots', content: 'noindex, nofollow' }] });

type Item = { to: string; title: string; icon: string; permission: string };
const groups: { title: string; items: Item[] }[] = [
    { title: '', items: [{ to: '/admin', title: 'Dashboard', icon: 'mdi-view-dashboard-variant-outline', permission: 'dashboard.view' }] },
    {
        title: 'Website',
        items: [
            { to: '/builder', title: 'Pages', icon: 'mdi-file-document-multiple-outline', permission: 'pages.edit' },
            { to: '/builder/sections', title: 'Shared sections', icon: 'mdi-puzzle-outline', permission: 'pages.edit' },
            { to: '/builder/templates', title: 'Templates', icon: 'mdi-view-dashboard-outline', permission: 'pages.edit' },
            { to: '/builder/menus', title: 'Menus', icon: 'mdi-menu', permission: 'menus.edit' },
            { to: '/builder/media', title: 'Images and videos', icon: 'mdi-image-multiple-outline', permission: 'media.upload' },
            { to: '/builder/site', title: 'Site and SEO', icon: 'mdi-earth', permission: 'site.edit' },
            { to: '/builder/legal', title: 'Legal pages', icon: 'mdi-scale-balance', permission: 'legal.edit' },
        ],
    },
    {
        title: 'Customers',
        items: [
            { to: '/builder/tickets', title: 'Support tickets', icon: 'mdi-lifebuoy', permission: 'tickets.view' },
            { to: '/builder/enquiries', title: 'Enquiries', icon: 'mdi-email-outline', permission: 'enquiries.view' },
            { to: '/builder/registrations', title: 'Registrations', icon: 'mdi-account-check-outline', permission: 'registrations.view' },
            { to: '/builder/whatsapp', title: 'WhatsApp choices', icon: 'mdi-whatsapp', permission: 'enquiries.view' },
        ],
    },
    {
        title: 'Billing',
        items: [
            { to: '/invoices', title: 'Invoices', icon: 'mdi-receipt-text-outline', permission: 'invoices.view' },
            { to: '/builder/products', title: 'Products', icon: 'mdi-package-variant', permission: 'invoices.manage' },
            { to: '/builder/billing', title: 'Billing details', icon: 'mdi-domain', permission: 'invoices.manage' },
        ],
    },
    {
        title: 'Settings',
        items: [
            { to: '/builder/users', title: 'People and roles', icon: 'mdi-account-key-outline', permission: 'users.manage' },
            { to: '/builder/api-keys', title: 'API keys and MCP', icon: 'mdi-key-chain-variant', permission: 'api_keys.manage' },
        ],
    },
];

// Only the groups and screens this person may open.
const shown = computed(() => groups.map((g) => ({ ...g, items: g.items.filter((i) => can(i.permission)) })).filter((g) => g.items.length));
// The screen open now: the menu item whose address is the longest start of the current one.
const active = computed(() => shown.value.flatMap((g) => g.items)
    .filter((i) => route.path === i.to || route.path.startsWith(`${i.to}/`))
    .sort((a, b) => b.to.length - a.to.length)[0]);

const drawer = ref(true);
// On a phone the menu slides in from the left and closes after a choice.
watch(() => route.fullPath, () => { if (!mdAndUp.value) drawer.value = false; });
watch(mdAndUp, (wide) => (drawer.value = wide), { immediate: true });

useHead({ title: computed(() => (active.value ? `${active.value.title} · Admin` : 'Admin')) });
</script>

<template>
    <v-app class="admin-shell">
        <NuxtLoadingIndicator color="#4d41b3" />
        <template v-if="me?.staff">
            <v-app-bar v-if="!mdAndUp" density="comfortable" flat border="b">
                <v-app-bar-nav-icon aria-label="Open the menu" @click="drawer = !drawer" />
                <v-app-bar-title>{{ active?.title ?? 'Admin' }}</v-app-bar-title>
            </v-app-bar>
            <v-navigation-drawer v-model="drawer" :permanent="mdAndUp" :temporary="!mdAndUp" width="256" class="admin-nav">
                <div class="admin-nav__head">
                    <div class="text-subtitle-1 font-weight-bold">Admin</div>
                    <div class="text-body-2 text-medium-emphasis text-truncate">{{ me.name || me.email || 'Signed in' }}</div>
                </div>
                <v-divider />
                <v-list nav density="compact" aria-label="Admin screens">
                    <template v-for="g in shown" :key="g.title">
                        <v-list-subheader v-if="g.title" class="admin-nav__group">{{ g.title }}</v-list-subheader>
                        <v-list-item
                            v-for="item in g.items"
                            :key="item.to"
                            :to="item.to"
                            :prepend-icon="item.icon"
                            :title="item.title"
                            :active="item.to === active?.to"
                            color="primary"
                            rounded="lg"
                        />
                    </template>
                </v-list>
                <template #append>
                    <v-divider />
                    <v-list nav density="compact">
                        <v-list-item href="/" prepend-icon="mdi-open-in-new" title="View site" rounded="lg" />
                        <v-list-item prepend-icon="mdi-logout" title="Sign out" rounded="lg" @click="signOut" />
                    </v-list>
                </template>
            </v-navigation-drawer>
            <v-main class="admin-main">
                <v-container fluid class="admin-container">
                    <slot />
                </v-container>
            </v-main>
            <BuilderMessage />
        </template>
        <v-main v-else class="admin-main">
            <v-container class="py-16" style="max-width: 520px">
                <v-card class="pa-6" variant="outlined">
                    <v-card-title>Admins only</v-card-title>
                    <v-card-text>Sign in with a staff account to open the admin screens.</v-card-text>
                    <v-card-actions><v-btn color="primary" variant="flat" href="/login">Sign in</v-btn></v-card-actions>
                </v-card>
            </v-container>
        </v-main>
    </v-app>
</template>

<style>
.admin-main { background: #f6f6fa; min-height: 100vh; }
.admin-container { max-width: 1400px; padding: 16px; }
@media (min-width: 960px) { .admin-container { padding: 28px 32px; } }

.admin-nav__head { padding: 18px 16px 14px; }
.admin-nav__group { font-size: 0.72rem; letter-spacing: 0.06em; text-transform: uppercase; min-height: 32px; margin-top: 6px; }

/* One look for every screen's title, and title rows that wrap on narrow screens. */
.admin-main h1 { font-size: 1.6rem !important; line-height: 1.3; font-weight: 600 !important; letter-spacing: 0 !important; }
.admin-main h2.text-h6 { font-weight: 600; }
@media (max-width: 599px) { .admin-main h1 { font-size: 1.35rem !important; } }
.admin-main .d-flex:has(> h1) { flex-wrap: wrap; gap: 8px 12px; }

/* Cards and tables on a white surface with a light border. */
.admin-main .v-card { border-radius: 10px; }
.admin-main .v-card--variant-outlined, .admin-main .v-card--variant-elevated, .admin-main .v-card--variant-flat { background: #fff; }
.admin-main .v-table { background: #fff; border: 1px solid rgba(0, 0, 0, 0.08); border-radius: 10px; }
.admin-main .v-table th { font-weight: 600 !important; white-space: nowrap; }
.admin-main .v-table td { vertical-align: middle; }

/* A visible outline for keyboard users. */
.admin-shell :focus-visible { outline: 2px solid #4d41b3 !important; outline-offset: 2px; }
.admin-main .text-medium-emphasis { color: rgba(0, 0, 0, 0.68) !important; }
</style>
