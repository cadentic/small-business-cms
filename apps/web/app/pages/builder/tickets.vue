<script setup lang="ts">
definePageMeta({ layout: 'builder' });

const api = useLaravel();
const { message } = useBuilder();
const { data: history } = await useAsyncData('builder:tickets', () => api<{ tickets?: any[] }>('/json/contact-us-history.json').catch(() => ({ tickets: [] })));

const tickets = computed(() => [...(history.value?.tickets ?? [])].reverse());
const openId = ref<string | number | null>(null);
const thread = ref<any[]>([]);
const reply = ref('');

async function open(id: string | number) {
    openId.value = id;
    thread.value = await api<any[]>(`/json/tickets/${id}.json`, { query: { t: Date.now() } }).catch(() => []);
}

const entries = computed(() => thread.value.map((e: any) => (Array.isArray(e) ? e[0] : e)).filter(Boolean));

// Saved the same way the old admin panel saved replies: the whole thread with the reply added.
async function send() {
    if (!openId.value || !reply.value.trim()) return;
    await ensureCsrfCookie();
    const next = [...thread.value, { reply: reply.value.trim(), replier: 'admin' }];
    try {
        await api('/save-to-json', { method: 'POST', body: { to: `/json/tickets/${openId.value}.json`, ticket: next } });
        thread.value = next;
        reply.value = '';
        message.value = { text: 'Reply saved.', color: 'success' };
    } catch {
        message.value = { text: 'The reply could not be saved.', color: 'error' };
    }
}
</script>

<template>
    <div>
        <h1 class="text-h4 mb-6">Support tickets</h1>
        <v-row>
            <v-col cols="12" md="5">
                <v-list border rounded lines="two">
                    <v-list-item
                        v-for="t in tickets"
                        :key="t.ticket_number"
                        :title="`#${t.ticket_number} ${t.subject}`"
                        :subtitle="`${t.status} · ${t.created_date}`"
                        :active="openId === t.ticket_number"
                        @click="open(t.ticket_number)"
                    />
                </v-list>
            </v-col>
            <v-col v-if="openId" cols="12" md="7">
                <v-card class="pa-4">
                    <h2 class="text-h6 mb-4">Ticket {{ openId }}</h2>
                    <v-sheet v-for="(e, i) in entries" :key="i" border rounded class="pa-3 mb-2" :color="e.replier === 'admin' ? 'blue-lighten-5' : undefined">
                        <div class="text-caption mb-1">{{ e.replier === 'admin' ? 'Support' : e.name || 'Customer' }}<span v-if="e.email"> · {{ e.email }}</span></div>
                        <div>{{ plain(e.reply || e.content || e.details || e.informations || e.subject) }}</div>
                    </v-sheet>
                    <v-textarea v-model="reply" label="Reply" rows="3" auto-grow variant="outlined" class="mt-4" />
                    <div class="d-flex"><v-spacer /><v-btn color="primary" variant="flat" :disabled="!reply.trim()" @click="send">Send reply</v-btn></div>
                </v-card>
            </v-col>
        </v-row>
        <BuilderMessage />
    </div>
</template>
