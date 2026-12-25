<script setup lang="ts">
definePageMeta({ layout: 'builder', permission: 'tickets.view' });

const api = useLaravel();
const { can } = await useMe();
const { message } = useBuilder();
const route = useRoute();
const { data: tickets, refresh } = await useAsyncData('builder:tickets', () => api<TicketSummary[]>('/api/tickets').catch(() => []));

const filter = ref<string>('not closed');
const shown = computed(() => (tickets.value ?? []).filter((t) => (filter.value === 'all' ? true : filter.value === 'not closed' ? t.status !== 'closed' : t.status === filter.value)));
const open = ref<Ticket | null>(null);
const reply = ref('');
const files = ref<File[]>([]);
const nextStatus = ref('answered');
const busy = ref(false);

async function show(number: string) {
    open.value = await api<Ticket>(`/api/tickets/${number}`).catch(() => null);
    nextStatus.value = 'answered';
}

async function send() {
    if (!open.value || !reply.value.trim()) return;
    busy.value = true;
    await ensureCsrfCookie();
    try {
        open.value = await api<Ticket>(`/api/tickets/${open.value.number}/reply`, { method: 'POST', body: withFiles({ message: reply.value.trim(), status: nextStatus.value }, files.value) });
        reply.value = '';
        files.value = [];
        message.value = { text: 'Reply sent. The customer has been emailed.', color: 'success' };
        await refresh();
    } catch (e: any) {
        message.value = { text: errorText(e, 'The reply could not be sent.'), color: 'error' };
    } finally {
        busy.value = false;
    }
}

async function setStatus(status: string) {
    if (!open.value) return;
    await ensureCsrfCookie();
    open.value = await api<Ticket>(`/api/tickets/${open.value.number}/status`, { method: 'PUT', body: { status } }).catch(() => open.value);
    await refresh();
}

onMounted(() => {
    if (typeof route.query.open === 'string') show(route.query.open);
});
</script>

<template>
    <div>
        <div class="d-flex align-center mb-6">
            <h1 class="text-h4">Support tickets</h1>
            <v-spacer />
            <v-btn-toggle v-model="filter" mandatory density="compact" variant="outlined">
                <v-btn value="not closed">Open</v-btn>
                <v-btn value="customer replied">Waiting on us</v-btn>
                <v-btn value="closed">Closed</v-btn>
                <v-btn value="all">All</v-btn>
            </v-btn-toggle>
        </div>
        <v-row>
            <v-col cols="12" md="5">
                <v-list border rounded lines="two">
                    <v-list-item
                        v-for="t in shown"
                        :key="t.number"
                        :title="`#${t.number} ${t.subject}`"
                        :subtitle="`${t.name || t.email} · ${when(t.updated_at)}`"
                        :active="open?.number === t.number"
                        @click="show(t.number)"
                    >
                        <template #append>
                            <v-icon v-if="t.source === 'email'" icon="mdi-email-arrow-left-outline" size="small" class="me-2" aria-label="From email" title="From email" />
                            <v-chip :color="statusColor(t.status)" size="x-small">{{ t.status }}</v-chip>
                        </template>
                    </v-list-item>
                    <v-list-item v-if="!shown.length" title="No tickets here." />
                </v-list>
            </v-col>
            <v-col v-if="open" cols="12" md="7">
                <v-card class="pa-4">
                    <div class="d-flex align-center flex-wrap ga-2 mb-1">
                        <h2 class="text-h6">#{{ open.number }} {{ open.subject }}</h2>
                        <v-spacer />
                        <v-select
                            v-if="can('tickets.reply')"
                            :model-value="open.status"
                            :items="TICKET_STATUSES"
                            density="compact"
                            variant="outlined"
                            hide-details
                            style="max-width: 200px"
                            @update:model-value="setStatus"
                        />
                    </div>
                    <p class="text-caption mb-4">{{ open.name }} · <a :href="`mailto:${open.email}`">{{ open.email }}</a><span v-if="open.company"> · {{ open.company }}</span></p>
                    <v-sheet v-for="m in open.messages" :key="m.id" border rounded class="pa-3 mb-2" :color="m.from === 'staff' ? 'blue-lighten-5' : undefined">
                        <div class="text-caption mb-1">{{ m.from === 'staff' ? m.author || 'Support' : m.author || 'Customer' }} <span v-if="m.at">· {{ when(m.at) }}</span><span v-if="m.via === 'email'"> · by email</span></div>
                        <div style="white-space: pre-line">{{ m.body }}</div>
                        <div v-if="m.files?.length" class="mt-2 d-flex flex-wrap ga-2">
                            <v-chip v-for="f in m.files" :key="f.url" :href="f.url" prepend-icon="mdi-paperclip" size="small">{{ f.name }}</v-chip>
                        </div>
                    </v-sheet>
                    <template v-if="can('tickets.reply')">
                        <v-textarea v-model="reply" label="Reply to the customer" rows="3" auto-grow variant="outlined" class="mt-4" />
                        <v-file-input v-model="files" label="Attach files (optional)" :accept="TICKET_FILE_ACCEPT" :rules="TICKET_FILE_RULES" multiple chips show-size density="compact" variant="outlined" prepend-icon="mdi-paperclip" class="mb-2" />
                        <div class="d-flex align-center ga-2">
                            <v-select v-model="nextStatus" :items="TICKET_STATUSES" label="Then set the ticket to" density="compact" variant="outlined" hide-details style="max-width: 240px" />
                            <v-spacer />
                            <v-btn color="primary" variant="flat" :loading="busy" :disabled="!reply.trim()" @click="send">Send reply</v-btn>
                        </div>
                    </template>
                </v-card>
            </v-col>
        </v-row>
    </div>
</template>
