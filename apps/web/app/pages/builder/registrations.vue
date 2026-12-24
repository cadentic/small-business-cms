<script setup lang="ts">
definePageMeta({ layout: 'builder', permission: 'registrations.view' });

type Status = 'pending' | 'approved' | 'declined';
interface Registration {
    id: number; kind: 'business' | 'employee'; name: string; email: string; mobile?: string; date?: string; status: Status;
    businessName?: string; street?: string; city?: string; country?: string; pin?: string;
    decline_reason?: string; decided_at?: string; decided_by?: string;
    acceptance?: { version: string; accepted_at: string; ip: string };
}

const api = useLaravel();
const { can } = await useMe();
const { message } = useBuilder();
const { data, refresh } = await useAsyncData('builder:registrations', () => api<{ employee: Registration[]; business: Registration[] }>('/api/builder/registrations').catch(() => ({ employee: [], business: [] })));

const tab = ref<'business' | 'employee'>('business');
const filter = ref<Status | 'all'>('pending');
const filters = [
    { title: 'Waiting', value: 'pending' }, { title: 'Approved', value: 'approved' }, { title: 'Declined', value: 'declined' }, { title: 'All', value: 'all' },
];
const rows = computed(() => (data.value?.[tab.value] ?? []).filter(r => filter.value === 'all' || r.status === filter.value));
const headers = [
    { title: 'Name', key: 'name' },
    { title: 'Email', key: 'email' },
    { title: 'Signed up', key: 'date' },
    { title: 'Status', key: 'status' },
    { title: '', key: 'actions', sortable: false, align: 'end' as const },
];
const statusLabel: Record<Status, string> = { pending: 'Waiting', approved: 'Approved', declined: 'Declined' };
const statusColor: Record<Status, string> = { pending: 'warning', approved: 'success', declined: 'error' };

// One sign-up opened in a side panel, with its project and what they accepted.
const open = ref<{ account: Registration; project: { name?: string; description?: string } | null } | null>(null);
const reason = ref('');
const busy = ref(false);

async function view(row: Registration) {
    reason.value = '';
    try {
        open.value = await api(`/api/builder/registrations/${row.kind}/${row.id}`);
    } catch {
        message.value = { text: 'That sign-up could not be opened.', color: 'error' };
    }
}

async function decide(action: 'approve' | 'decline') {
    if (!open.value) return;
    const { kind, id, name } = open.value.account;
    busy.value = true;
    try {
        await api(`/api/builder/registrations/${kind}/${id}/${action}`, { method: 'POST', body: action === 'decline' ? { reason: reason.value } : {} });
        message.value = action === 'approve'
            ? { text: `${name} is approved and has been emailed.`, color: 'success' }
            : { text: `${name} was told the sign-up was declined.`, color: 'success' };
        open.value = null;
        await refresh();
    } catch (e: any) {
        message.value = { text: errorText(e, 'That could not be saved.'), color: 'error' };
    } finally {
        busy.value = false;
    }
}

const when = (iso?: string) => (iso ? new Date(iso).toLocaleString() : '');
</script>

<template>
    <div>
        <h1 class="text-h4 mb-6">Registrations</h1>
        <v-tabs v-model="tab" class="mb-4">
            <v-tab value="business">Businesses</v-tab>
            <v-tab value="employee">Employees</v-tab>
        </v-tabs>
        <v-chip-group v-model="filter" mandatory selected-class="text-primary" class="mb-2">
            <v-chip v-for="f in filters" :key="f.value" :value="f.value" variant="outlined">{{ f.title }}</v-chip>
        </v-chip-group>

        <v-data-table :headers="headers" :items="rows" item-value="id" no-data-text="Nothing here.">
            <template #item.status="{ item }">
                <v-chip :color="statusColor[item.status]" size="small">{{ statusLabel[item.status] }}</v-chip>
            </template>
            <template #item.actions="{ item }">
                <v-btn size="small" variant="tonal" @click="view({ ...item, kind: tab })">Open</v-btn>
            </template>
        </v-data-table>

        <v-dialog :model-value="!!open" max-width="640" @update:model-value="v => { if (!v) open = null }">
            <v-card v-if="open">
                <v-card-title>{{ open.account.businessName || open.account.name }}</v-card-title>
                <v-card-text>
                    <v-list density="compact" class="mb-2">
                        <v-list-item title="Name" :subtitle="open.account.name" />
                        <v-list-item title="Email" :subtitle="open.account.email" />
                        <v-list-item v-if="open.account.mobile" title="Mobile" :subtitle="open.account.mobile" />
                        <v-list-item title="Address" :subtitle="[open.account.street, open.account.city, open.account.country, open.account.pin].filter(Boolean).join(', ') || 'Not given'" />
                        <v-list-item title="Agreement accepted" :subtitle="open.account.acceptance ? `${when(open.account.acceptance.accepted_at)} from ${open.account.acceptance.ip} (version ${open.account.acceptance.version})` : 'Not recorded (signed up before this was tracked)'" />
                        <v-list-item v-if="open.project" title="Project" :subtitle="[open.project.name, open.project.description].filter(Boolean).join(': ')" />
                        <v-list-item v-if="open.account.status !== 'pending'" :title="statusLabel[open.account.status]" :subtitle="[when(open.account.decided_at), open.account.decided_by, open.account.decline_reason].filter(Boolean).join(' · ')" />
                    </v-list>
                    <v-textarea v-if="can('registrations.approve') && open.account.status !== 'declined'" v-model="reason" label="Reason, if you decline (sent to them)" rows="2" auto-grow variant="outlined" />
                </v-card-text>
                <v-card-actions>
                    <v-btn variant="text" @click="open = null">Close</v-btn>
                    <v-spacer />
                    <template v-if="can('registrations.approve')">
                        <v-btn v-if="open.account.status !== 'declined'" color="error" variant="text" :disabled="!reason.trim() || busy" @click="decide('decline')">Decline</v-btn>
                        <v-btn v-if="open.account.status !== 'approved'" color="primary" variant="flat" :loading="busy" @click="decide('approve')">Approve</v-btn>
                    </template>
                </v-card-actions>
            </v-card>
        </v-dialog>
        <BuilderMessage />
    </div>
</template>
