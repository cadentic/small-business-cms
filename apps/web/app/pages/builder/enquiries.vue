<script setup lang="ts">
definePageMeta({ layout: 'builder', permission: 'enquiries.view' });

type Enquiry = { id: string; name: string; email: string; message: string; topic?: string | null; date: string; status: string; replies: { id: string; author: string; body: string; at: string }[] };

const api = useLaravel();
const { can } = await useMe();
const { message } = useBuilder();
const { data, refresh } = await useAsyncData('builder:enquiries', () => api<Enquiry[]>('/api/builder/enquiries').catch(() => []));
const filter = ref('new');
const shown = computed(() => (data.value ?? []).filter((e) => filter.value === 'all' || e.status === filter.value));
const open = ref<Enquiry | null>(null);
const reply = ref('');
const busy = ref(false);
const colors: Record<string, string> = { new: 'warning', replied: 'success', closed: 'grey' };

async function send() {
    if (!open.value) return;
    busy.value = true;
    await ensureCsrfCookie();
    try {
        open.value = await api<Enquiry>(`/api/builder/enquiries/${open.value.id}/reply`, { method: 'POST', body: { message: reply.value } });
        reply.value = '';
        message.value = { text: 'Answer sent by email.', color: 'success' };
        await refresh();
    } catch {
        message.value = { text: 'The answer could not be sent.', color: 'error' };
    } finally {
        busy.value = false;
    }
}

async function setStatus(status: string) {
    if (!open.value) return;
    await ensureCsrfCookie();
    open.value = await api<Enquiry>(`/api/builder/enquiries/${open.value.id}/status`, { method: 'PUT', body: { status } }).catch(() => open.value);
    await refresh();
}
</script>

<template>
    <div>
        <div class="d-flex align-center mb-6">
            <h1 class="text-h4">Enquiries</h1>
            <v-spacer />
            <v-btn-toggle v-model="filter" mandatory density="compact" variant="outlined">
                <v-btn value="new">New</v-btn>
                <v-btn value="replied">Answered</v-btn>
                <v-btn value="closed">Closed</v-btn>
                <v-btn value="all">All</v-btn>
            </v-btn-toggle>
        </div>
        <v-row>
            <v-col cols="12" md="5">
                <v-list border rounded lines="two">
                    <v-list-item v-for="e in shown" :key="e.id" :title="e.name" :subtitle="`${e.topic ? e.topic + ' · ' : ''}${e.date}`" :active="open?.id === e.id" @click="open = e">
                        <template #append><v-chip :color="colors[e.status]" size="x-small">{{ e.status }}</v-chip></template>
                    </v-list-item>
                    <v-list-item v-if="!shown.length" title="Nothing here." />
                </v-list>
            </v-col>
            <v-col v-if="open" cols="12" md="7">
                <v-card class="pa-4">
                    <div class="d-flex align-center mb-2">
                        <h2 class="text-h6">{{ open.name }}</h2>
                        <v-spacer />
                        <v-select v-if="can('enquiries.reply')" :model-value="open.status" :items="['new', 'replied', 'closed']" density="compact" variant="outlined" hide-details style="max-width: 160px" @update:model-value="setStatus" />
                    </div>
                    <p class="text-caption mb-4"><a :href="`mailto:${open.email}`">{{ open.email }}</a> · {{ open.date }}</p>
                    <v-sheet border rounded class="pa-3 mb-2" style="white-space: pre-line">{{ open.message }}</v-sheet>
                    <v-sheet v-for="r in open.replies" :key="r.id" border rounded class="pa-3 mb-2" color="blue-lighten-5">
                        <div class="text-caption mb-1">{{ r.author }} · {{ when(r.at) }}</div>
                        <div style="white-space: pre-line">{{ r.body }}</div>
                    </v-sheet>
                    <template v-if="can('enquiries.reply')">
                        <v-textarea v-model="reply" label="Answer (sent by email)" rows="4" auto-grow variant="outlined" class="mt-4" />
                        <div class="d-flex"><v-spacer /><v-btn color="primary" variant="flat" :loading="busy" :disabled="!reply.trim()" @click="send">Send answer</v-btn></div>
                    </template>
                </v-card>
            </v-col>
        </v-row>
        <BuilderMessage />
    </div>
</template>
