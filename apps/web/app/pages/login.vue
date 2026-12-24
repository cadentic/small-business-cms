<script setup lang="ts">
definePageMeta({ layout: 'site' });
useSeoMeta({ title: 'Sign in', robots: 'noindex, nofollow' });

const api = useLaravel();
const route = useRoute();
const form = reactive({ email: '', password: '' });
const error = ref('');
const busy = ref(false);

onMounted(ensureCsrfCookie);

// Where each kind of account goes after signing in.
const next: Record<string, string> = { admin: '/admin', employee: '/account', business: '/account', client: '/account' };

/** Laravel's "message" from an error answer read as text. */
function laravelMessage(data: unknown): string {
    if (data && typeof data === 'object') return String((data as { message?: string }).message ?? '');
    try {
        return String(JSON.parse(String(data))?.message ?? '');
    } catch {
        return '';
    }
}

async function submit() {
    error.value = '';
    busy.value = true;
    try {
        await ensureCsrfCookie();
        const answer = await api<string>('/login', { method: 'POST', body: form, responseType: 'text' });
        if (next[answer]) {
            // Back to the screen that asked for a sign-in, if it's one of ours.
            const back = typeof route.query.next === 'string' && /^\/(?!\/)/.test(route.query.next) ? route.query.next : null;
            window.location.href = back ?? next[answer];
        } else {
            error.value = 'Invalid email or password, or your account has not been approved yet.';
        }
    } catch (e: any) {
        error.value = e?.status === 429 ? 'Too many tries. Please wait a minute.' : laravelMessage(e?.data) || 'Invalid email or password.';
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <v-container class="py-12" style="max-width: 460px">
        <v-card class="pa-4">
            <v-card-title><h1 class="text-h5">Cadentic account sign in</h1></v-card-title>
            <v-card-text>
                <v-form @submit.prevent="submit">
                    <v-text-field v-model="form.email" label="Email" type="email" autocomplete="username" variant="outlined" required />
                    <v-text-field v-model="form.password" label="Password" type="password" autocomplete="current-password" variant="outlined" required />
                    <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-4">{{ error }}</v-alert>
                    <v-btn type="submit" color="primary" variant="flat" block :loading="busy">Sign in</v-btn>
                </v-form>
            </v-card-text>
            <v-card-actions>
                <NuxtLink to="/forgot-password">Need help?</NuxtLink>
                <v-spacer />
                <a href="/businessregistration">Create an account</a>
            </v-card-actions>
        </v-card>
    </v-container>
</template>
