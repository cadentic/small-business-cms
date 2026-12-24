<script setup lang="ts">
definePageMeta({ layout: 'site', validate: (route) => /^[0-9]{6,12}$/.test(String(route.params.id)) });

const route = useRoute();
const id = String(route.params.id);
// Guests open their ticket with the secret link from our email.
const token = typeof route.query.token === 'string' ? route.query.token : undefined;
const api = useLaravel();
const { data: ticket, refresh } = await useAsyncData(`ticket:${id}`, () => api<Ticket>(`/api/tickets/${id}`, { query: token ? { token } : {} }).catch(() => null));
if (!ticket.value) throw createError({ statusCode: 404, statusMessage: 'Ticket not found' });

useSeoMeta({ title: `Ticket ${id}`, robots: 'noindex, nofollow' });

const message = ref('');
const files = ref<File[]>([]);
const saved = ref(false);
const error = ref('');
const busy = ref(false);
onMounted(ensureCsrfCookie);

async function submit() {
    error.value = '';
    busy.value = true;
    try {
        await ensureCsrfCookie();
        ticket.value = await api<Ticket>(`/contact/${id}`, { method: 'POST', body: withFiles({ message: message.value }, files.value), query: token ? { token } : {} });
        saved.value = true;
        message.value = '';
        files.value = [];
    } catch (e: any) {
        error.value = errorText(e, 'Your message could not be added.');
    } finally {
        busy.value = false;
    }
}
</script>

<template>
    <v-container v-if="ticket" class="py-12" style="max-width: 900px">
        <NuxtLink to="/contact">Back to my tickets</NuxtLink>
        <div class="d-flex align-center flex-wrap ga-2 my-4">
            <h1 class="text-h4">Ticket {{ id }}: {{ ticket.subject }}</h1>
            <v-chip :color="statusColor(ticket.status)">{{ ticket.status }}</v-chip>
        </div>

        <v-card v-for="m in ticket.messages" :key="m.id" class="mb-3" :color="m.from === 'staff' ? 'blue-lighten-5' : undefined" variant="flat" border>
            <v-card-subtitle class="pt-3">{{ m.from === 'staff' ? `${m.author || 'Support'} (support)` : m.author || 'You' }} <span v-if="m.at">· {{ when(m.at) }}</span></v-card-subtitle>
            <v-card-text style="white-space: pre-line">
                {{ m.body }}
                <p v-if="m.additional" class="mt-2 text-medium-emphasis">{{ m.additional }}</p>
                <div v-if="m.files?.length" class="mt-2 d-flex flex-wrap ga-2">
                    <v-chip v-for="f in m.files" :key="f.url" :href="token ? `${f.url}?token=${encodeURIComponent(token)}` : f.url" prepend-icon="mdi-paperclip" size="small">{{ f.name }}</v-chip>
                </div>
            </v-card-text>
        </v-card>

        <v-card v-if="ticket.status !== 'closed'" class="pa-4 mt-6">
            <h2 class="text-h6 mb-4">Add to this ticket</h2>
            <v-alert v-if="saved" type="success" variant="tonal" density="compact" class="mb-4">Your message was added. We'll email you when support answers.</v-alert>
            <v-form @submit.prevent="submit">
                <v-textarea v-model="message" label="Your message" variant="outlined" rows="4" auto-grow />
                <v-file-input v-model="files" label="Attach files (optional)" :accept="TICKET_FILE_ACCEPT" :rules="TICKET_FILE_RULES" multiple chips show-size variant="outlined" prepend-icon="mdi-paperclip" class="mb-2" />
                <v-alert v-if="error" type="error" variant="tonal" density="compact" class="mb-4">{{ error }}</v-alert>
                <v-btn type="submit" color="primary" variant="flat" :loading="busy" :disabled="!message.trim() && !files.length">Send</v-btn>
            </v-form>
        </v-card>
        <v-alert v-else type="info" variant="tonal" class="mt-6">This ticket is closed. <NuxtLink to="/contact-us">Open a new ticket</NuxtLink> if you need more help.</v-alert>
    </v-container>
</template>
