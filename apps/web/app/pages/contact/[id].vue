<script setup lang="ts">
definePageMeta({ layout: 'site', validate: (route) => /^[0-9]{1,12}$/.test(String(route.params.id)) });

const id = String(useRoute().params.id);
const api = useLaravel();
const { data: thread, refresh } = await useAsyncData(`ticket:${id}`, () => api<any[]>(`/json/tickets/${id}.json`).catch(() => null));
if (!thread.value) throw createError({ statusCode: 404, statusMessage: 'Ticket not found' });

useSeoMeta({ title: `Ticket ${id}`, robots: 'noindex' });

// Each entry is either a message object or, for customer updates, a list holding one.
const entries = computed(() => (thread.value ?? []).map((e: any) => (Array.isArray(e) ? e[0] : e)).filter(Boolean));
const subject = computed(() => entries.value[0]?.subject ?? '');

const form = reactive({ assistance: '', informations: '', contacts: '' });
const saved = ref(false);
const error = ref('');
onMounted(ensureCsrfCookie);

async function submit() {
    error.value = '';
    try {
        await ensureCsrfCookie();
        await api(`/contact/${id}`, { method: 'POST', body: form, responseType: 'text' });
        saved.value = true;
        Object.assign(form, { assistance: '', informations: '', contacts: '' });
        await refresh();
    } catch {
        error.value = 'Your update could not be saved.';
    }
}
</script>

<template>
    <v-container class="py-12" style="max-width: 900px">
        <NuxtLink to="/contact">Back to my tickets</NuxtLink>
        <h1 class="text-h4 my-4">Ticket {{ id }}<span v-if="subject">: {{ subject }}</span></h1>

        <v-card v-for="(entry, i) in entries" :key="i" class="mb-3" :color="entry.replier === 'admin' ? 'blue-lighten-5' : undefined" variant="flat" border>
            <v-card-subtitle class="pt-3">{{ entry.replier === 'admin' ? 'Support replied' : entry.name || 'You' }}</v-card-subtitle>
            <v-card-text>
                <p v-if="entry.reply || entry.content">{{ plain(entry.reply || entry.content) }}</p>
                <p v-if="entry.details">{{ entry.details }}</p>
                <p v-if="entry.informations">{{ entry.informations }}</p>
                <p v-if="entry.assistance" class="text-caption">Assistance: {{ entry.assistance }}</p>
            </v-card-text>
        </v-card>

        <v-card class="pa-4 mt-6">
            <h2 class="text-h6 mb-4">Update this ticket</h2>
            <v-alert v-if="saved" type="success" variant="tonal" density="compact" class="mb-4">Your update was added.</v-alert>
            <v-form @submit.prevent="submit">
                <v-select v-model="form.assistance" :items="['Need more help', 'Issue solved', 'Close the ticket']" label="What do you need?" variant="outlined" />
                <v-textarea v-model="form.informations" label="Add information to your ticket" variant="outlined" rows="3" required />
                <v-text-field v-model="form.contacts" label="Additional contacts (emails)" variant="outlined" />
                <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-4">{{ error }}</v-alert>
                <v-btn type="submit" color="success" variant="flat">Update</v-btn>
            </v-form>
        </v-card>
    </v-container>
</template>
